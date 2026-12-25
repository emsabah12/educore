<?php

namespace Modules\Inventory\Application\Stocktake;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Transfer\MoveAssets;
use Modules\Inventory\Application\Writeoff\ManageWriteoffs;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stocktake\Stocktake;
use Modules\Inventory\Domain\Stocktake\StocktakeResult;
use Modules\Inventory\Domain\Stocktake\StocktakeStatus;
use Modules\Inventory\Domain\Writeoff\Writeoff;

/**
 * Sesi stok opname aset tetap (PRD-013 §12.2, IV-8a). Hak akses dicek controller: buka/tutup/batal
 * `inventory.items.manage` di lembaga sesi; isi lembar petugas atau PIC ruangan itu.
 *
 * Barang tidak dikunci selama sesi (§12.2 butir 5). Saat ditutup, barang yang keadaannya berubah sejak snapshot
 * (sidik jari berbeda) dilewati; sisanya diterapkan: kondisi, mutasi ke ruangan tempat ditemukan, dan satu pengajuan
 * penghapusan beralasan Hilang untuk yang tidak ditemukan / kurang jumlahnya (lewat persetujuan IV-7).
 *
 * @phpstan-type CloseSummary array{matched: int, condition: int, moved: int, missing: int, pending: int, changed: int, surplus: int, writeoff: string|null, warnings: list<string>}
 */
final class ManageStocktakes
{
    public function __construct(
        private readonly OrganizationTree $tree,
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
        private readonly MoveAssets $moves,
        private readonly ManageWriteoffs $writeoffs,
    ) {}

    /**
     * @param  list<string>|null  $roomIds  null = semua ruangan yang berisi barang lembaga itu
     *
     * @throws InventoryException
     */
    public function start(string $tenantId, string $organizationId, mixed $title, ?array $roomIds, string $actorId): Stocktake
    {
        $name = self::text($title);

        if (mb_strlen($name) < 5 || mb_strlen($name) > 100) {
            throw InventoryException::make('title', 'Tulis nama sesi 5–100 karakter.');
        }

        $organizations = $this->tree->descendantIds($tenantId, $organizationId);

        try {
            return DB::transaction(function () use ($tenantId, $organizationId, $organizations, $name, $roomIds, $actorId): Stocktake {
                $query = Asset::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                    ->whereIn('organization_id', $organizations)
                    ->whereIn('status', [AssetStatus::Active->value, AssetStatus::PendingWriteoff->value, AssetStatus::PendingTransfer->value]);

                if ($roomIds !== null) {
                    $query->whereIn('location_id', $roomIds);
                }

                $assets = $query->orderBy('id')->lockForUpdate()->get();

                if ($assets->isEmpty()) {
                    throw InventoryException::make('rooms', 'Tidak ada barang aktif di ruangan yang dipilih.');
                }

                $busy = DB::table('inv_stocktake_items as i')->join('inv_stocktakes as s', 's.id', '=', 'i.stocktake_id')
                    ->where('s.status', StocktakeStatus::Running->value)->whereIn('i.asset_id', $assets->modelKeys())->value('s.number');

                if (is_string($busy)) {
                    throw InventoryException::make('organization_id', "Sebagian barang sudah masuk sesi {$busy} yang masih berjalan. Tutup atau batalkan sesi itu dulu.");
                }

                $stocktake = new Stocktake;
                $stocktake->forceFill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'number' => $this->nextNumber($tenantId),
                    'title' => $name,
                    'status' => StocktakeStatus::Running,
                    'started_on' => BusinessClock::todayString(),
                    'created_by' => $actorId,
                ])->save();

                $rooms = array_values(array_unique(array_map(fn (Asset $asset): string => $asset->location_id, $assets->all())));

                foreach ($rooms as $roomId) {
                    DB::table('inv_stocktake_rooms')->insert(['id' => (string) Str::uuid7(), 'stocktake_id' => $stocktake->id, 'location_id' => $roomId]);
                }

                foreach (array_chunk($assets->all(), 500) as $chunk) {
                    DB::table('inv_stocktake_items')->insert(array_map(fn (Asset $asset): array => [
                        'id' => (string) Str::uuid7(),
                        'stocktake_id' => $stocktake->id,
                        'asset_id' => $asset->id,
                        'room_id' => $asset->location_id,
                        'expected_good' => self::expected($asset)['good'],
                        'expected_minor' => self::expected($asset)['minor'],
                        'expected_major' => self::expected($asset)['major'],
                        'fingerprint' => self::fingerprint($asset),
                    ], $chunk));
                }

                $this->audit->record(InventoryAuditAction::STOCKTAKE_STARTED, InventoryAuditAction::SUBJECT_STOCKTAKE, $stocktake->id, [
                    'nomor' => $stocktake->number, 'ruangan' => count($rooms), 'barang' => $assets->count(),
                ], organizationId: $organizationId, tenantId: $tenantId);

                return $stocktake;
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'inv_stocktakes_running_unique')) {
                throw InventoryException::make('organization_id', 'Masih ada sesi opname yang berjalan untuk lembaga ini.');
            }

            throw $exception;
        }
    }

    /**
     * Catat hasil cek satu barang dari lembar ruangan `$sheetRoomId`.
     *
     * - `ADA` untuk barang ruangan lain → `DI_RUANG_LAIN` (ditemukan di ruangan lembar ini).
     * - `TIDAK_ADA` hanya dari lembar ruangan seharusnya.
     * - `BELUM` mengosongkan isian (dari ruangan seharusnya atau ruangan tempat ditemukan).
     *
     * @param  array<string, mixed>  $input  result, condition (per unit), qty_good/qty_minor/qty_major (kolektif), note
     * @return array<string, mixed> baris hasil terbaru
     *
     * @throws InventoryException
     */
    public function record(Stocktake $stocktake, string $itemId, string $sheetRoomId, array $input, string $actorId, bool $byQr = false): array
    {
        $result = StocktakeResult::tryFrom(self::text($input['result'] ?? null));
        $note = self::text($input['note'] ?? null);

        if ($result === null || $result === StocktakeResult::Elsewhere) {
            throw InventoryException::make('result', 'Pilih Ada, Tidak ada, atau kosongkan.');
        }

        if (mb_strlen($note) > 200) {
            throw InventoryException::make('note', 'Catatan maksimal 200 karakter.');
        }

        return DB::transaction(function () use ($stocktake, $itemId, $sheetRoomId, $result, $input, $note, $actorId, $byQr): array {
            $this->lockRunning($stocktake);
            $item = DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->where('id', $itemId)->lockForUpdate()->first();

            if ($item === null) {
                throw InventoryException::make('item', 'Barang ini bukan bagian dari sesi opname ini.');
            }

            $ownRoom = (string) $item->room_id === $sheetRoomId;
            $foundHere = (string) ($item->found_room_id ?? '') === $sheetRoomId;
            $tracking = (string) DB::table('inv_assets')->where('id', $item->asset_id)->value('tracking');
            $values = ['note' => $note === '' ? null : $note, 'counted_by' => $actorId, 'counted_at' => now(), 'by_qr' => $byQr];

            if ($result === StocktakeResult::Pending) {
                if (! $ownRoom && ! $foundHere) {
                    throw InventoryException::make('result', 'Isian barang ini dibuat dari lembar ruangan lain.');
                }

                $values += ['result' => StocktakeResult::Pending->value, 'found_room_id' => null, 'counted_good' => null, 'counted_minor' => null, 'counted_major' => null, 'counted_by' => null, 'counted_at' => null, 'note' => null, 'by_qr' => false];
            } elseif ($result === StocktakeResult::Missing) {
                if (! $ownRoom) {
                    throw InventoryException::make('result', 'Tandai Tidak ada dari lembar ruangan tempat barang seharusnya berada.');
                }

                $values += ['result' => StocktakeResult::Missing->value, 'found_room_id' => null, 'counted_good' => null, 'counted_minor' => null, 'counted_major' => null];
            } else {
                $counted = $tracking === AssetTracking::Unit->value
                    ? self::unitCount($input['condition'] ?? null, $item)
                    : self::collectiveCount($input);
                $values += $ownRoom
                    ? ['result' => StocktakeResult::Present->value, 'found_room_id' => null]
                    : ['result' => StocktakeResult::Elsewhere->value, 'found_room_id' => $sheetRoomId];
                $values += ['counted_good' => $counted['good'], 'counted_minor' => $counted['minor'], 'counted_major' => $counted['major']];
            }

            DB::table('inv_stocktake_items')->where('id', $item->id)->update($values);

            return (array) DB::table('inv_stocktake_items')->where('id', $item->id)->first();
        });
    }

    /**
     * Kode aset dari isi QR label (PRD-013 §6.5, OD-IV-15): tautan `…/cek/aset/{kode}` atau kode 32 heksadesimal saja.
     * Selain itu null (QR lain, mis. kuitansi atau situs web).
     */
    public static function scanToken(string $text): ?string
    {
        $text = trim(mb_substr($text, 0, 500));

        if (preg_match('~^[0-9a-f]{32}$~i', $text) === 1) {
            return strtolower($text);
        }

        if (preg_match('~/cek/aset/([0-9a-f]{32})/?(?:[?#].*)?$~i', $text, $match) === 1) {
            return strtolower($match[1]);
        }

        return null;
    }

    /**
     * @throws InventoryException
     */
    public function setRoomDone(Stocktake $stocktake, string $roomId, bool $done, string $actorId): void
    {
        DB::transaction(function () use ($stocktake, $roomId, $done, $actorId): void {
            $this->lockRunning($stocktake);
            $updated = DB::table('inv_stocktake_rooms')->where('stocktake_id', $stocktake->id)->where('location_id', $roomId)
                ->update($done ? ['done_by' => $actorId, 'done_at' => now()] : ['done_by' => null, 'done_at' => null]);

            if ($updated === 0) {
                throw InventoryException::make('room', 'Ruangan ini bukan bagian dari sesi opname.');
            }
        });
    }

    /**
     * @throws InventoryException
     */
    public function cancel(Stocktake $stocktake, mixed $reason, string $actorId): Stocktake
    {
        $text = self::text($reason);

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan pembatalan, 5–300 karakter.');
        }

        return DB::transaction(function () use ($stocktake, $text, $actorId): Stocktake {
            $target = $this->lockRunning($stocktake);
            $target->forceFill(['status' => StocktakeStatus::Cancelled, 'cancel_reason' => $text, 'closed_by' => $actorId, 'closed_at' => now()])->save();
            $this->audit->record(InventoryAuditAction::STOCKTAKE_CANCELLED, InventoryAuditAction::SUBJECT_STOCKTAKE, $target->id, ['nomor' => $target->number], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * Tutup sesi & terapkan temuan (§12.2 butir 6). Mengembalikan ringkasan (juga disimpan di `summary`).
     *
     * @return CloseSummary
     *
     * @throws InventoryException
     */
    public function close(Stocktake $stocktake, string $actorId): array
    {
        return DB::transaction(function () use ($stocktake, $actorId): array {
            $target = $this->lockRunning($stocktake);
            $today = self::today();
            $reason = "Opname {$target->number}";
            $summary = ['matched' => 0, 'condition' => 0, 'moved' => 0, 'missing' => 0, 'pending' => 0, 'changed' => 0, 'surplus' => 0, 'writeoff' => null, 'warnings' => []];
            $lostLines = [];
            $moves = [];

            $items = DB::table('inv_stocktake_items')->where('stocktake_id', $target->id)->orderBy('asset_id')->get();
            $assets = Asset::query()->withoutGlobalScope('tenant')->whereKey($items->pluck('asset_id')->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($items as $item) {
                $asset = $assets->get((string) $item->asset_id);
                $result = StocktakeResult::from((string) $item->result);

                if (! $asset instanceof Asset || $result === StocktakeResult::Pending) {
                    $summary['pending']++;
                    $this->outcome($item->id, 'BELUM_DICEK');

                    continue;
                }

                if (self::fingerprint($asset) !== (string) $item->fingerprint) {
                    $summary['changed']++;
                    $this->outcome($item->id, 'BERUBAH');
                    $summary['warnings'][] = "{$asset->code}: berubah selama opname, temuannya tidak diterapkan.";

                    continue;
                }

                $expected = ['good' => (int) $item->expected_good, 'minor' => (int) $item->expected_minor, 'major' => (int) $item->expected_major];
                $counted = $result === StocktakeResult::Missing
                    ? ['good' => 0, 'minor' => 0, 'major' => 0]
                    : ['good' => (int) $item->counted_good, 'minor' => (int) $item->counted_minor, 'major' => (int) $item->counted_major];
                $outcome = $this->applyCount($asset, $expected, $counted, $summary, $lostLines);

                if ($result === StocktakeResult::Elsewhere) {
                    // Ditemukan di ruang lain tetap temuan walau kondisinya sama (bukan "Sesuai").
                    if ($outcome === 'SESUAI') {
                        $summary['matched']--;
                        $outcome = 'DI_RUANG_LAIN';
                    }

                    if ($asset->tracking === AssetTracking::Unit || array_sum($counted) === $asset->quantity()) {
                        $moves[] = [$asset, (string) $item->found_room_id];
                    } else {
                        $summary['warnings'][] = "{$asset->code}: hanya sebagian ditemukan di ruang lain; tidak dipindah otomatis.";
                    }
                }

                $this->outcome($item->id, $outcome);
                $this->history->record($asset->tenant_id, $asset->id, AssetEventType::Stocktake, $today, [
                    'nomor' => $target->number,
                    'hasil' => self::outcomeLabel($outcome, $result),
                    'dihitung' => $counted,
                    'sesi' => $target->id,
                ], $actorId);
            }

            foreach ($moves as [$asset, $roomId]) {
                try {
                    DB::transaction(fn () => $this->moves->moveWhole($target->tenant_id, [$asset->id], $roomId, $today->toDateString(), $reason, $actorId));
                    $summary['moved']++;
                } catch (InventoryException $exception) {
                    $summary['warnings'][] = "{$asset->code}: tidak dipindah otomatis ({$exception->getMessage()}).";
                }
            }

            if ($lostLines !== []) {
                $summary['writeoff'] = $this->submitLost($target, $lostLines, $actorId, $summary['warnings']);
            }

            $target->forceFill(['status' => StocktakeStatus::Closed, 'closed_by' => $actorId, 'closed_at' => now(), 'summary' => $summary, 'writeoff_id' => $summary['writeoff']])->save();
            $this->audit->record(InventoryAuditAction::STOCKTAKE_CLOSED, InventoryAuditAction::SUBJECT_STOCKTAKE, $target->id, [
                'nomor' => $target->number, 'sesuai' => $summary['matched'], 'kondisi' => $summary['condition'], 'pindah' => $summary['moved'],
                'hilang' => $summary['missing'], 'belum' => $summary['pending'], 'berubah' => $summary['changed'],
            ], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $summary;
        });
    }

    /**
     * Terapkan hitungan ke jumlah per kondisi aset (yang dipinjam/dirawat tidak tersentuh). Kekurangan dicatat untuk
     * pengajuan Hilang (dialokasikan dari kondisi harapan yang berkurang: Baik → Rusak ringan → Rusak berat).
     *
     * @param  array{good: int, minor: int, major: int}  $expected
     * @param  array{good: int, minor: int, major: int}  $counted
     * @param  CloseSummary  $summary
     * @param  list<array{asset_id: string, qty_good: int, qty_minor: int, qty_major: int}>  $lostLines
     */
    private function applyCount(Asset $asset, array $expected, array $counted, array &$summary, array &$lostLines): string
    {
        $expectedTotal = array_sum($expected);
        $countedTotal = array_sum($counted);

        if ($countedTotal > $expectedTotal) {
            $summary['surplus']++;
            $summary['warnings'][] = "{$asset->code}: terhitung {$countedTotal}, tercatat {$expectedTotal}. Kelebihan tidak ditambahkan (catat lewat penerimaan/impor).";

            return 'LEBIH';
        }

        $shortage = $expectedTotal - $countedTotal;
        $lost = ['good' => 0, 'minor' => 0, 'major' => 0];

        foreach (['good', 'minor', 'major'] as $key) {
            $take = min($shortage, max(0, $expected[$key] - $counted[$key]));
            $lost[$key] = $take;
            $shortage -= $take;
        }

        // Jumlah akhir per kondisi = hitungan + yang hilang (tetap tercatat sampai penghapusan disetujui) + yang dipinjam/dirawat.
        $final = [
            'good' => $counted['good'] + $lost['good'] + $asset->qty_loaned + $asset->qty_repair_good,
            'minor' => $counted['minor'] + $lost['minor'] + $asset->qty_repair_minor,
            'major' => $counted['major'] + $lost['major'] + $asset->qty_repair_major,
        ];
        $conditionChanged = $final['good'] !== $asset->qty_good || $final['minor'] !== $asset->qty_minor || $final['major'] !== $asset->qty_major;

        if ($conditionChanged && $asset->isPendingWriteoff()) {
            $summary['warnings'][] = "{$asset->code}: sedang diajukan dihapus; perubahan kondisi tidak diterapkan.";
            $conditionChanged = false;
        } elseif ($conditionChanged && $asset->isPendingTransfer()) {
            $summary['warnings'][] = "{$asset->code}: sedang diajukan pindah kepemilikan; perubahan kondisi tidak diterapkan.";
            $conditionChanged = false;
        } elseif ($conditionChanged) {
            $asset->forceFill(['qty_good' => $final['good'], 'qty_minor' => $final['minor'], 'qty_major' => $final['major']])->save();
            $summary['condition']++;
        }

        if (array_sum($lost) > 0) {
            $summary['missing']++;
            $lostLines[] = ['asset_id' => $asset->id, 'qty_good' => $lost['good'], 'qty_minor' => $lost['minor'], 'qty_major' => $lost['major']];

            return $countedTotal === 0 ? 'TIDAK_DITEMUKAN' : 'KURANG';
        }

        if (! $conditionChanged) {
            $summary['matched']++;

            return 'SESUAI';
        }

        return 'KONDISI_BERUBAH';
    }

    /**
     * Satu pengajuan penghapusan beralasan Hilang. Baris yang tidak bisa diajukan dilewati dengan peringatan.
     *
     * @param  list<array{asset_id: string, qty_good: int, qty_minor: int, qty_major: int}>  $lines
     * @param  list<string>  $warnings
     */
    private function submitLost(Stocktake $stocktake, array $lines, string $actorId, array &$warnings): ?string
    {
        $eligible = [];

        foreach ($lines as $line) {
            $asset = Asset::query()->withoutGlobalScope('tenant')->findOrFail($line['asset_id']);
            $quantity = $line['qty_good'] + $line['qty_minor'] + $line['qty_major'];
            $remaining = $asset->quantity() - $quantity;
            $fits = $asset->status === AssetStatus::Active
                && $line['qty_good'] <= $asset->freeGood() && $line['qty_minor'] <= $asset->freeMinor() && $line['qty_major'] <= $asset->freeMajor()
                && ($asset->tracking === AssetTracking::Unit || $remaining !== 1);

            if ($fits) {
                $eligible[] = $line;
            } else {
                $warnings[] = "{$asset->code}: tidak bisa masuk pengajuan Hilang otomatis (status/jumlah); ajukan manual bila perlu.";
            }
        }

        if ($eligible === []) {
            return null;
        }

        foreach (array_chunk($eligible, ManageWriteoffs::MAX_ITEMS) as $index => $chunk) {
            if ($index > 0) {
                $warnings[] = 'Lebih dari '.ManageWriteoffs::MAX_ITEMS.' barang hilang: sisanya perlu diajukan manual.';

                break;
            }

            /** @var Writeoff $writeoff */
            $writeoff = $this->writeoffs->submit($stocktake->tenant_id, $chunk, [
                'reason' => 'HILANG',
                'explanation' => "Tidak ditemukan saat stok opname {$stocktake->number} ({$stocktake->title}).",
            ], $actorId);

            return $writeoff->id;
        }

        return null;
    }

    private function outcome(string $itemId, string $outcome): void
    {
        DB::table('inv_stocktake_items')->where('id', $itemId)->update(['outcome' => $outcome]);
    }

    public static function outcomeLabel(string $outcome, ?StocktakeResult $result = null): string
    {
        $label = match ($outcome) {
            'SESUAI' => 'Sesuai',
            'KONDISI_BERUBAH' => 'Kondisi berbeda',
            'DI_RUANG_LAIN' => 'Lokasi berbeda',
            'KURANG' => 'Jumlah kurang',
            'TIDAK_DITEMUKAN' => 'Tidak ditemukan',
            'LEBIH' => 'Jumlah lebih',
            'BERUBAH' => 'Berubah selama opname',
            'BELUM_DICEK' => 'Belum dicek',
            default => $outcome,
        };

        return $result === StocktakeResult::Elsewhere ? "Ditemukan di ruang lain · {$label}" : $label;
    }

    /**
     * Jumlah per kondisi yang seharusnya ada di ruangan: tanpa yang dipinjam atau sedang dirawat.
     *
     * @return array{good: int, minor: int, major: int}
     */
    public static function expected(Asset $asset): array
    {
        return [
            'good' => $asset->qty_good - $asset->qty_loaned - $asset->qty_repair_good,
            'minor' => $asset->qty_minor - $asset->qty_repair_minor,
            'major' => $asset->qty_major - $asset->qty_repair_major,
        ];
    }

    /** Sidik jari keadaan aset untuk mendeteksi perubahan selama opname (§12.2 butir 5). */
    public static function fingerprint(Asset $asset): string
    {
        return implode('|', [
            $asset->location_id, $asset->status->value,
            $asset->qty_good, $asset->qty_minor, $asset->qty_major, $asset->qty_loaned,
            $asset->qty_repair_good, $asset->qty_repair_minor, $asset->qty_repair_major,
            $asset->qty_writeoff_good, $asset->qty_writeoff_minor, $asset->qty_writeoff_major,
            $asset->qty_transfer_good, $asset->qty_transfer_minor, $asset->qty_transfer_major,
        ]);
    }

    /**
     * @return array{good: int, minor: int, major: int}
     *
     * @throws InventoryException
     */
    private static function unitCount(mixed $condition, \stdClass $item): array
    {
        $value = self::text($condition);
        $level = $value === '' ? null : AssetCondition::tryFrom($value);

        if ($value !== '' && $level === null) {
            throw InventoryException::make('condition', 'Pilih kondisi barang.');
        }

        if ($level === null) {
            // Bawaan: sama dengan catatan.
            return ['good' => (int) $item->expected_good, 'minor' => (int) $item->expected_minor, 'major' => (int) $item->expected_major];
        }

        return ['good' => $level === AssetCondition::Good ? 1 : 0, 'minor' => $level === AssetCondition::Minor ? 1 : 0, 'major' => $level === AssetCondition::Major ? 1 : 0];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{good: int, minor: int, major: int}
     *
     * @throws InventoryException
     */
    private static function collectiveCount(array $input): array
    {
        $result = [];

        foreach (['good' => 'qty_good', 'minor' => 'qty_minor', 'major' => 'qty_major'] as $key => $field) {
            $value = filter_var(self::text($input[$field] ?? '0') === '' ? '0' : self::text($input[$field] ?? '0'), FILTER_VALIDATE_INT);

            if ($value === false || $value < 0 || $value > 100000) {
                throw InventoryException::make($field, 'Isi jumlah dengan bilangan bulat 0 atau lebih.');
            }

            $result[$key] = $value;
        }

        if (array_sum($result) < 1) {
            throw InventoryException::make('qty_good', 'Jumlah yang ditemukan minimal 1. Bila tidak ada sama sekali, pilih Tidak ada.');
        }

        return $result;
    }

    /**
     * @throws InventoryException
     */
    private function lockRunning(Stocktake $stocktake): Stocktake
    {
        $target = Stocktake::query()->withoutGlobalScope('tenant')->whereKey($stocktake->id)->lockForUpdate()->firstOrFail();

        if ($target->status !== StocktakeStatus::Running) {
            throw InventoryException::make('stocktake', "Sesi opname sudah {$target->status->label()}.");
        }

        return $target;
    }

    /** Nomor `OP-{tahun}-{urut 4}` per yayasan per tahun (advisory lock, pola nomor penghapusan). */
    private function nextNumber(string $tenantId): string
    {
        $year = substr(BusinessClock::todayString(), 0, 4);
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["inv_stocktake:{$tenantId}:{$year}"]);
        $last = DB::table('inv_stocktakes')->where('tenant_id', $tenantId)->where('number', 'like', "OP-{$year}-%")->max('number');
        $next = is_string($last) ? ((int) substr($last, 8)) + 1 : 1;

        return sprintf('OP-%s-%04d', $year, $next);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }
}
