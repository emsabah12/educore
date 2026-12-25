<?php

namespace Modules\Inventory\Application\Dormitory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Report\AssetReports;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Writeoff\Writeoff;

/**
 * Simpan lembar cek kamar asrama (PRD-013 IV-10b §14.4, OD-IV-48). Hak akses dicek controller (wali kamar aktif kamar
 * tertaut, atau `inventory.items.manage` di lembaga pemilik ruangan).
 *
 * - Setiap aset dimiliki di ruangan yang bisa dicek wajib diisi: Baik / Rusak ringan / Rusak berat / Tidak ada, dengan
 *   total sama dengan jumlah yang bisa dicek (yang dipinjam, dirawat, atau diajukan dihapus tidak ikut).
 * - Perubahan kondisi langsung diterapkan + riwayat "Dicek kamar". "Tidak ada" tidak mengurangi aset: unitnya tetap
 *   tercatat menurut kondisi sebelumnya (diambil berurutan Baik → Rusak ringan → Rusak berat) dan pemegang izin kelola
 *   bisa menindaklanjutinya dengan pengajuan penghapusan Hilang.
 * - Aset yang berubah sejak lembar dibuka → seluruh lembar ditolak (muat ulang).
 */
final class ManageRoomChecks
{
    public const NOTE_MAX = 200;

    private const CONDITIONS = ['good' => 'Baik', 'minor' => 'Rusak ringan', 'major' => 'Rusak berat'];

    public function __construct(
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<array-key, mixed>  $rows  id aset → {good, minor, major, missing, token}
     *
     * @throws InventoryException
     */
    public function save(Location $location, ?string $dormitoryRoomId, array $rows, ?string $note, string $actorId): string
    {
        $note = trim((string) $note);

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw InventoryException::make('note', 'Catatan paling panjang '.self::NOTE_MAX.' karakter.');
        }

        return DB::transaction(function () use ($location, $dormitoryRoomId, $rows, $note, $actorId): string {
            $assets = Asset::query()->withoutGlobalScope('tenant')
                ->where('tenant_id', $location->tenant_id)->where('location_id', $location->id)
                ->whereIn('status', array_map(fn (AssetStatus $status): string => $status->value, AssetReports::OWNED))
                ->orderBy('code')->lockForUpdate()->get();
            $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
            $checkId = (string) Str::uuid7();
            $items = [];
            $problemUnits = 0;
            $missingUnits = 0;

            foreach ($assets as $asset) {
                $before = RoomCheckDirectory::checkable($asset);
                $row = $rows[$asset->id] ?? null;

                if (array_sum($before) === 0) {
                    $problemUnits += $asset->qty_minor + $asset->qty_major;

                    continue;
                }

                if (! is_array($row) || ($row['token'] ?? null) !== RoomCheckDirectory::token($before)) {
                    throw InventoryException::make('form', "Barang {$asset->code} berubah sejak lembar dibuka (mis. dipinjam atau dipindah). Muat ulang halaman lalu isi lagi.");
                }

                $entered = [];

                foreach (['good', 'minor', 'major', 'missing'] as $key) {
                    $value = $row[$key] ?? '0';

                    if (! is_numeric($value) || (int) $value < 0 || (string) (int) $value !== trim((string) $value)) {
                        throw InventoryException::make("items.{$asset->id}", "Jumlah untuk {$asset->code} harus bilangan bulat ≥ 0.");
                    }

                    $entered[$key] = (int) $value;
                }

                if (array_sum($entered) !== array_sum($before)) {
                    throw InventoryException::make("items.{$asset->id}", sprintf('Jumlah %s harus tetap %d (Baik + Rusak ringan + Rusak berat + Tidak ada).', $asset->code, array_sum($before)));
                }

                // "Tidak ada" dicatat menurut kondisi sebelumnya, berurutan Baik → Rusak ringan → Rusak berat.
                $missing = ['good' => 0, 'minor' => 0, 'major' => 0];
                $left = $entered['missing'];

                foreach (array_keys($missing) as $key) {
                    $take = min($left, $before[$key]);
                    $missing[$key] = $take;
                    $left -= $take;
                }

                $after = ['good' => $entered['good'], 'minor' => $entered['minor'], 'major' => $entered['major']];
                $changed = $before['good'] !== $after['good'] + $missing['good']
                    || $before['minor'] !== $after['minor'] + $missing['minor']
                    || $before['major'] !== $after['major'] + $missing['major'];

                if ($changed) {
                    $asset->qty_good = $asset->qty_good - $before['good'] + $after['good'] + $missing['good'];
                    $asset->qty_minor = $asset->qty_minor - $before['minor'] + $after['minor'] + $missing['minor'];
                    $asset->qty_major = $asset->qty_major - $before['major'] + $after['major'] + $missing['major'];
                    $asset->save();
                }

                if ($changed || $entered['missing'] > 0) {
                    $this->history->record($location->tenant_id, $asset->id, AssetEventType::RoomChecked, $today, array_filter([
                        'ruangan' => $location->name,
                        'sebelum' => self::describe($before, $asset->tracking),
                        'sesudah' => self::describe($after, $asset->tracking),
                        'tidak_ditemukan' => $entered['missing'] > 0 ? $entered['missing'] : null,
                    ], fn (mixed $value): bool => $value !== null), $actorId);
                }

                $problemUnits += $asset->qty_minor + $asset->qty_major;
                $missingUnits += $entered['missing'];
                $items[] = [
                    'id' => (string) Str::uuid7(), 'tenant_id' => $location->tenant_id, 'check_id' => $checkId, 'asset_id' => $asset->id,
                    'before_good' => $before['good'], 'before_minor' => $before['minor'], 'before_major' => $before['major'],
                    'after_good' => $after['good'], 'after_minor' => $after['minor'], 'after_major' => $after['major'],
                    'missing_good' => $missing['good'], 'missing_minor' => $missing['minor'], 'missing_major' => $missing['major'],
                ];
            }

            $unknown = array_diff(array_map('strval', array_keys($rows)), $assets->pluck('id')->all());

            if ($unknown !== []) {
                throw InventoryException::make('form', 'Daftar barang ruangan ini berubah sejak lembar dibuka. Muat ulang halaman.');
            }

            DB::table('inv_room_checks')->insert([
                'id' => $checkId,
                'tenant_id' => $location->tenant_id,
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'dormitory_room_id' => $dormitoryRoomId,
                'checked_on' => $today->toDateString(),
                'checked_by' => $actorId,
                'item_count' => count($items),
                'problem_units' => $problemUnits,
                'missing_units' => $missingUnits,
                'note' => $note === '' ? null : $note,
                'writeoff_id' => null,
            ]);

            if ($items !== []) {
                DB::table('inv_room_check_items')->insert($items);
            }

            $this->audit->record(InventoryAuditAction::ROOM_CHECKED, InventoryAuditAction::SUBJECT_LOCATION, $location->id, [
                'ruangan' => $location->code, 'barang' => count($items), 'bermasalah' => $problemUnits, 'tidak_ditemukan' => $missingUnits,
            ], organizationId: $location->organization_id, tenantId: $location->tenant_id);

            return $checkId;
        });
    }

    /**
     * Tautkan pengajuan Hilang yang dibuat dari hasil cek (tombol "Ajukan penghapusan Hilang").
     */
    public function attachWriteoff(string $tenantId, string $checkId, Writeoff $writeoff): void
    {
        $assets = DB::table('inv_writeoff_items')->where('writeoff_id', $writeoff->id)->pluck('asset_id')->all();
        $inCheck = DB::table('inv_room_check_items')->where('check_id', $checkId)->whereIn('asset_id', $assets)->count();

        // Hanya bila semua barang pengajuan memang berasal dari pemeriksaan itu.
        if ($assets !== [] && $inCheck === count($assets)) {
            DB::table('inv_room_checks')->where('tenant_id', $tenantId)->where('id', $checkId)->whereNull('writeoff_id')
                ->update(['writeoff_id' => $writeoff->id]);
        }
    }

    /**
     * @param  array{good: int, minor: int, major: int}  $counts
     */
    private static function describe(array $counts, AssetTracking $tracking): string
    {
        if ($tracking === AssetTracking::Unit) {
            foreach (self::CONDITIONS as $key => $label) {
                if ($counts[$key] > 0) {
                    return $label;
                }
            }

            return 'Tidak ada';
        }

        $parts = [];

        foreach (self::CONDITIONS as $key => $label) {
            if ($counts[$key] > 0) {
                $parts[] = "{$counts[$key]} ".mb_strtolower($label);
            }
        }

        return $parts === [] ? '0' : implode(' · ', $parts);
    }
}
