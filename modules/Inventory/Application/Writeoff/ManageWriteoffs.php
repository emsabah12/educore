<?php

namespace Modules\Inventory\Application\Writeoff;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Modules\Inventory\Domain\Writeoff\WriteoffMethod;
use Modules\Inventory\Domain\Writeoff\WriteoffReason;
use Modules\Inventory\Domain\Writeoff\WriteoffStatus;

/**
 * Pengajuan & persetujuan penghapusan aset (PRD-013 §11.2, IV-7a). Hak akses dicek controller: mengajukan/membatalkan
 * `inventory.items.manage`, memutuskan `inventory.writeoff.approve` (tahap 2: tingkat Yayasan).
 *
 * Selama terbuka, barang dikunci lewat `qty_writeoff_*` (per unit juga berstatus Diajukan dihapus). Disetujui → per
 * unit Dihapuskan/Hilang; kolektif jumlahnya berkurang (seluruhnya → kode itu Dihapuskan/Hilang). Ditolak/Dibatalkan →
 * barang kembali seperti semula.
 */
final class ManageWriteoffs
{
    public const MAX_ITEMS = 50;

    public const MAX_PROCEEDS = 1_000_000_000_000;

    public function __construct(
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
        private readonly WriteoffApprovalLimitSetting $limits,
        private readonly WriteoffFileStore $files,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * @param  list<array{asset_id?: mixed, qty_good?: mixed, qty_minor?: mixed, qty_major?: mixed}>  $lines
     * @param  array<string, mixed>  $input  reason, explanation, method, proceeds
     * @param  list<mixed>  $attachments  0–3 lampiran (IV-7b)
     *
     * @throws InventoryException
     */
    public function submit(string $tenantId, array $lines, array $input, string $actorId, array $attachments = []): Writeoff
    {
        $reason = WriteoffReason::tryFrom(self::text($input['reason'] ?? null));
        $explanation = self::text($input['explanation'] ?? null);

        if ($reason === null) {
            throw InventoryException::make('reason', 'Pilih alasan penghapusan.');
        }

        if (mb_strlen($explanation) < 10 || mb_strlen($explanation) > 500) {
            throw InventoryException::make('explanation', 'Tulis uraian 10–500 karakter.');
        }

        $method = null;
        $proceeds = null;

        if ($reason !== WriteoffReason::Lost) {
            $method = WriteoffMethod::tryFrom(self::text($input['method'] ?? null));

            if ($method === null) {
                throw InventoryException::make('method', 'Pilih cara penghapusan.');
            }

            $proceeds = $method === WriteoffMethod::Sold ? self::money($input['proceeds'] ?? null) : null;
        }

        $wanted = [];

        foreach ($lines as $index => $line) {
            $id = self::text($line['asset_id'] ?? null);

            if (! Str::isUuid($id)) {
                continue;
            }

            if (isset($wanted[$id])) {
                throw InventoryException::make("items.{$index}.asset_id", 'Barang yang sama dipilih dua kali.');
            }

            $wanted[$id] = ['index' => $index] + $line;
        }

        if ($wanted === []) {
            throw InventoryException::make('items', 'Pilih minimal satu barang.');
        }

        if (count($wanted) > self::MAX_ITEMS) {
            throw InventoryException::make('items', 'Paling banyak '.self::MAX_ITEMS.' barang per pengajuan.');
        }

        $uploads = $this->files->check($attachments);
        $stored = [];

        try {
            return $this->createSubmission($tenantId, $wanted, $reason, $explanation, $method, $proceeds, $actorId, $uploads, $stored);
        } catch (\Throwable $exception) {
            // Transaksi batal: lampiran yang sudah tertulis ke disk tidak boleh tertinggal.
            foreach ($stored as $path) {
                $this->files->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $wanted
     * @param  list<UploadedFile>  $uploads
     * @param  list<string>  $stored
     *
     * @throws InventoryException
     */
    private function createSubmission(string $tenantId, array $wanted, WriteoffReason $reason, string $explanation, ?WriteoffMethod $method, ?int $proceeds, string $actorId, array $uploads, array &$stored): Writeoff
    {
        return DB::transaction(function () use ($tenantId, $wanted, $reason, $explanation, $method, $proceeds, $actorId, $uploads, &$stored): Writeoff {
            $assets = Asset::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                ->whereKey(array_keys($wanted))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $organizationId = null;
            $rows = [];
            $total = 0;

            foreach ($wanted as $id => $line) {
                $asset = $assets->get($id);
                $field = "items.{$line['index']}";

                if (! $asset instanceof Asset) {
                    throw InventoryException::make($field.'.asset_id', 'Barang tidak ditemukan.');
                }

                $organizationId ??= $asset->organization_id;

                if ($asset->organization_id !== $organizationId) {
                    throw InventoryException::make($field.'.asset_id', 'Semua barang dalam satu pengajuan harus milik lembaga yang sama.');
                }

                [$good, $minor, $major] = self::portion($asset, $reason, $line, $field);
                $quantity = $good + $minor + $major;
                $total += ($asset->unit_value ?? 0) * $quantity;

                $asset->qty_writeoff_good += $good;
                $asset->qty_writeoff_minor += $minor;
                $asset->qty_writeoff_major += $major;

                if ($asset->tracking === AssetTracking::Unit) {
                    $asset->status = AssetStatus::PendingWriteoff;
                }

                $asset->save();
                $rows[] = ['asset' => $asset, 'good' => $good, 'minor' => $minor, 'major' => $major];
            }

            $writeoff = new Writeoff;
            $writeoff->forceFill([
                'tenant_id' => $tenantId,
                'organization_id' => (string) $organizationId,
                'number' => $this->nextNumber($tenantId),
                'reason' => $reason,
                'explanation' => $explanation,
                'method' => $method,
                'proceeds' => $proceeds,
                'total_value' => $total,
                'status' => WriteoffStatus::Submitted,
                'submitted_by' => $actorId,
            ])->save();

            foreach ($rows as $row) {
                /** @var Asset $asset */
                $asset = $row['asset'];
                DB::table('inv_writeoff_items')->insert([
                    'id' => (string) Str::uuid7(),
                    'writeoff_id' => $writeoff->id,
                    'asset_id' => $asset->id,
                    'qty_good' => $row['good'],
                    'qty_minor' => $row['minor'],
                    'qty_major' => $row['major'],
                    'unit_value' => $asset->unit_value,
                ]);
                $this->history->record($tenantId, $asset->id, AssetEventType::WriteoffSubmitted, self::today(), [
                    'nomor' => $writeoff->number,
                    'jumlah' => $row['good'] + $row['minor'] + $row['major'],
                    'alasan' => $reason->label(),
                    'penghapusan' => $writeoff->id,
                ], $actorId);
            }

            foreach ($uploads as $index => $upload) {
                $saved = $this->files->store($tenantId, $upload, 'files.'.$index);
                $stored[] = $saved['path'];
                DB::table('inv_writeoff_files')->insert([
                    'id' => (string) Str::uuid7(),
                    'writeoff_id' => $writeoff->id,
                    'path' => $saved['path'],
                    'mime' => $saved['mime'],
                    'name' => $saved['name'],
                    'size_bytes' => $saved['size'],
                    'position' => $index + 1,
                ]);
            }

            $this->audit->record(InventoryAuditAction::WRITEOFF_SUBMITTED, InventoryAuditAction::SUBJECT_WRITEOFF, $writeoff->id, [
                'nomor' => $writeoff->number, 'barang' => count($rows), 'total_nilai' => $total, 'alasan' => $reason->value, 'lampiran' => count($uploads),
            ], organizationId: $writeoff->organization_id, tenantId: $tenantId);
            $this->emails->writeoffSubmitted($writeoff->id);

            return $writeoff;
        });
    }

    /**
     * Setujui. `$foundationLevel` = penyetuju berizin setujui tingkat Yayasan (dicek controller).
     *
     * Tahap 1 di atas batas lembaga dan penyetuju bukan tingkat Yayasan → Menunggu persetujuan Yayasan. Selain itu final.
     *
     * @throws InventoryException
     */
    public function approve(Writeoff $writeoff, mixed $note, string $actorId, bool $foundationLevel): Writeoff
    {
        $text = self::note($note, false);

        return DB::transaction(function () use ($writeoff, $text, $actorId, $foundationLevel): Writeoff {
            $target = $this->lockForDecision($writeoff, $actorId, $foundationLevel);

            if ($target->status === WriteoffStatus::Submitted) {
                $limit = $this->limits->for($target->tenant_id, $target->organization_id);

                if (! $foundationLevel && $limit > 0 && $target->total_value > $limit) {
                    $target->forceFill([
                        'status' => WriteoffStatus::AwaitingFoundation,
                        'first_decided_by' => $actorId,
                        'first_decided_at' => now(),
                        'first_note' => $text,
                        'limit_applied' => $limit,
                    ])->save();
                    $this->audit->record(InventoryAuditAction::WRITEOFF_ESCALATED, InventoryAuditAction::SUBJECT_WRITEOFF, $target->id, [
                        'nomor' => $target->number, 'total_nilai' => $target->total_value, 'batas' => $limit,
                    ], organizationId: $target->organization_id, tenantId: $target->tenant_id);
                    $this->emails->writeoffEscalated($target->id);

                    return $target;
                }

                $target->limit_applied = $limit;
            }

            foreach ($this->items($target->id) as $item) {
                $this->finalize($target, $item, $actorId);
            }

            $second = $target->status === WriteoffStatus::AwaitingFoundation;
            $target->forceFill(['status' => WriteoffStatus::Approved, 'decided_by' => $actorId, 'decided_at' => now(), 'decision_note' => $text])->save();
            $this->audit->record(InventoryAuditAction::WRITEOFF_APPROVED, InventoryAuditAction::SUBJECT_WRITEOFF, $target->id, [
                'nomor' => $target->number, 'total_nilai' => $target->total_value, 'tingkat' => $second || $foundationLevel ? 'Yayasan' : 'lembaga',
            ], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            $this->emails->writeoffDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    public function reject(Writeoff $writeoff, mixed $note, string $actorId, bool $foundationLevel): Writeoff
    {
        $text = self::note($note, true);

        return DB::transaction(function () use ($writeoff, $text, $actorId, $foundationLevel): Writeoff {
            $target = $this->lockForDecision($writeoff, $actorId, $foundationLevel);
            $this->release($target, $actorId, 'ditolak');
            $target->forceFill(['status' => WriteoffStatus::Rejected, 'decided_by' => $actorId, 'decided_at' => now(), 'decision_note' => $text])->save();
            $this->audit->record(InventoryAuditAction::WRITEOFF_REJECTED, InventoryAuditAction::SUBJECT_WRITEOFF, $target->id, ['nomor' => $target->number], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            $this->emails->writeoffDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * Pengaju membatalkan selama belum final (termasuk saat menunggu Yayasan).
     *
     * @throws InventoryException
     */
    public function cancel(Writeoff $writeoff, string $actorId): Writeoff
    {
        return DB::transaction(function () use ($writeoff, $actorId): Writeoff {
            $target = Writeoff::query()->withoutGlobalScope('tenant')->whereKey($writeoff->id)->lockForUpdate()->firstOrFail();

            if (! $target->status->isOpen()) {
                throw InventoryException::make('cancel', "Pengajuan sudah {$target->status->label()}; tidak bisa dibatalkan.");
            }

            if ($target->submitted_by !== $actorId) {
                throw InventoryException::make('cancel', 'Hanya pengaju yang bisa membatalkan pengajuan ini.');
            }

            $this->release($target, $actorId, 'dibatalkan');
            $target->forceFill(['status' => WriteoffStatus::Cancelled, 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->audit->record(InventoryAuditAction::WRITEOFF_CANCELLED, InventoryAuditAction::SUBJECT_WRITEOFF, $target->id, ['nomor' => $target->number], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * Jumlah per kondisi [Baik, Rusak ringan, Rusak berat] yang diajukan untuk aset terkunci.
     *
     * @param  array<string, mixed>  $line
     * @return array{0: int, 1: int, 2: int}
     *
     * @throws InventoryException
     */
    private static function portion(Asset $asset, WriteoffReason $reason, array $line, string $field): array
    {
        if ($asset->status !== AssetStatus::Active) {
            $why = match ($asset->status) {
                AssetStatus::Loaned => 'sedang dipinjam',
                AssetStatus::InRepair => 'sedang dirawat',
                AssetStatus::PendingWriteoff => 'sudah diajukan dihapus',
                AssetStatus::PendingTransfer => 'sedang diajukan pindah kepemilikan',
                default => 'berstatus '.$asset->status->label(),
            };

            throw InventoryException::make($field.'.asset_id', "{$asset->code} {$why}; tidak bisa diajukan dihapus.");
        }

        if ($asset->tracking === AssetTracking::Unit) {
            if ($reason === WriteoffReason::Broken && $asset->qty_major === 0) {
                throw InventoryException::make($field.'.asset_id', "{$asset->code} tidak berkondisi Rusak berat; pilih alasan lain atau terima laporan kerusakannya dulu.");
            }

            return [$asset->qty_good, $asset->qty_minor, $asset->qty_major];
        }

        $good = self::count($line['qty_good'] ?? null, $field.'.qty_good');
        $minor = self::count($line['qty_minor'] ?? null, $field.'.qty_minor');
        $major = self::count($line['qty_major'] ?? null, $field.'.qty_major');

        if ($reason === WriteoffReason::Broken && $good + $minor > 0) {
            throw InventoryException::make($field.'.qty_good', 'Alasan Rusak berat hanya untuk jumlah yang berkondisi Rusak berat.');
        }

        foreach ([[$good, $asset->freeGood(), 'qty_good', 'Baik'], [$minor, $asset->freeMinor(), 'qty_minor', 'Rusak ringan'], [$major, $asset->freeMajor(), 'qty_major', 'Rusak berat']] as [$value, $free, $key, $label]) {
            if ($value > $free) {
                throw InventoryException::make("{$field}.{$key}", "{$asset->code}: {$label} yang bisa diajukan hanya {$free} (sisanya dipinjam, dirawat, atau sudah diajukan).");
            }
        }

        $quantity = $good + $minor + $major;
        $remaining = $asset->quantity() - $quantity;

        if ($quantity < 1) {
            throw InventoryException::make($field.'.qty_good', "{$asset->code}: isi jumlah yang dihapuskan.");
        }

        if ($remaining === 1) {
            throw InventoryException::make($field.'.qty_good', "{$asset->code}: sisa tidak boleh 1 buah (barang kolektif minimal 2). Hapuskan seluruhnya atau sisakan minimal 2.");
        }

        return [$good, $minor, $major];
    }

    /**
     * @param  object{asset_id: string, qty_good: int, qty_minor: int, qty_major: int}  $item
     */
    private function finalize(Writeoff $writeoff, object $item, string $actorId): void
    {
        $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($item->asset_id)->lockForUpdate()->firstOrFail();
        $quantity = $item->qty_good + $item->qty_minor + $item->qty_major;
        $lost = $writeoff->reason === WriteoffReason::Lost;

        $asset->qty_writeoff_good -= $item->qty_good;
        $asset->qty_writeoff_minor -= $item->qty_minor;
        $asset->qty_writeoff_major -= $item->qty_major;

        if ($asset->tracking === AssetTracking::Unit || $quantity >= $asset->quantity()) {
            // Seluruh barang keluar: kode tidak aktif lagi; jumlah per kondisi disimpan apa adanya sebagai catatan.
            $asset->status = $lost ? AssetStatus::Lost : AssetStatus::WrittenOff;
            $remaining = 0;
        } else {
            $asset->qty_good -= $item->qty_good;
            $asset->qty_minor -= $item->qty_minor;
            $asset->qty_major -= $item->qty_major;
            $remaining = $asset->quantity();
        }

        $asset->save();
        $this->history->record($asset->tenant_id, $asset->id, $lost ? AssetEventType::Lost : AssetEventType::WrittenOff, self::today(), [
            'nomor' => $writeoff->number,
            'jumlah' => $quantity,
            'sisa' => $remaining,
            'cara' => $writeoff->method?->label(),
            'penghapusan' => $writeoff->id,
        ], $actorId);
    }

    /** Kembalikan semua barang pengajuan terbuka ke keadaan semula (ditolak/dibatalkan). */
    private function release(Writeoff $writeoff, string $actorId, string $how): void
    {
        foreach ($this->items($writeoff->id) as $item) {
            $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($item->asset_id)->lockForUpdate()->firstOrFail();
            $asset->qty_writeoff_good -= $item->qty_good;
            $asset->qty_writeoff_minor -= $item->qty_minor;
            $asset->qty_writeoff_major -= $item->qty_major;

            if ($asset->tracking === AssetTracking::Unit) {
                $asset->status = AssetStatus::Active;
            }

            $asset->save();
            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::WriteoffReturned, self::today(), [
                'nomor' => $writeoff->number,
                'keterangan' => "Pengajuan {$how}",
                'penghapusan' => $writeoff->id,
            ], $actorId);
        }
    }

    /**
     * @throws InventoryException
     */
    private function lockForDecision(Writeoff $writeoff, string $actorId, bool $foundationLevel): Writeoff
    {
        $target = Writeoff::query()->withoutGlobalScope('tenant')->whereKey($writeoff->id)->lockForUpdate()->firstOrFail();

        if (! $target->status->isOpen()) {
            throw InventoryException::make('decision', "Pengajuan sudah {$target->status->label()}.");
        }

        if ($target->submitted_by === $actorId) {
            throw InventoryException::make('decision', 'Pengaju tidak boleh memutuskan pengajuannya sendiri.');
        }

        if ($target->status === WriteoffStatus::AwaitingFoundation) {
            if (! $foundationLevel) {
                throw InventoryException::make('decision', 'Pengajuan ini menunggu persetujuan tingkat Yayasan.');
            }

            if ($target->first_decided_by === $actorId) {
                throw InventoryException::make('decision', 'Persetujuan Yayasan harus oleh orang lain, bukan penyetuju tahap pertama.');
            }
        }

        return $target;
    }

    /**
     * @return list<object{asset_id: string, qty_good: int, qty_minor: int, qty_major: int}>
     */
    private function items(string $writeoffId): array
    {
        $result = [];

        foreach (DB::table('inv_writeoff_items')->where('writeoff_id', $writeoffId)->orderBy('asset_id')->get(['asset_id', 'qty_good', 'qty_minor', 'qty_major']) as $row) {
            $result[] = (object) ['asset_id' => (string) $row->asset_id, 'qty_good' => (int) $row->qty_good, 'qty_minor' => (int) $row->qty_minor, 'qty_major' => (int) $row->qty_major];
        }

        return $result;
    }

    /** Nomor `PH-{tahun}-{urut 4}` per yayasan per tahun; dikunci advisory lock agar tidak kembar. */
    private function nextNumber(string $tenantId): string
    {
        $year = substr(BusinessClock::todayString(), 0, 4);
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["inv_writeoff:{$tenantId}:{$year}"]);
        $last = DB::table('inv_writeoffs')->where('tenant_id', $tenantId)->where('number', 'like', "PH-{$year}-%")->max('number');
        $next = is_string($last) ? ((int) substr($last, 8)) + 1 : 1;

        return sprintf('PH-%s-%04d', $year, $next);
    }

    /**
     * @throws InventoryException
     */
    private static function note(mixed $value, bool $required): ?string
    {
        $text = self::text($value);

        if ($required && (mb_strlen($text) < 5 || mb_strlen($text) > 300)) {
            throw InventoryException::make('reason', 'Tulis alasan penolakan, 5–300 karakter.');
        }

        if (mb_strlen($text) > 300) {
            throw InventoryException::make('note', 'Catatan maksimal 300 karakter.');
        }

        return $text === '' ? null : $text;
    }

    /**
     * @throws InventoryException
     */
    private static function money(mixed $value): ?int
    {
        $text = str_replace(['.', ' '], '', self::text($value));

        if ($text === '') {
            return null;
        }

        $number = filter_var($text, FILTER_VALIDATE_INT);

        if ($number === false || $number < 0 || $number > self::MAX_PROCEEDS) {
            throw InventoryException::make('proceeds', 'Isi hasil penjualan dalam rupiah tanpa desimal (boleh kosong).');
        }

        return $number;
    }

    /**
     * @throws InventoryException
     */
    private static function count(mixed $value, string $field): int
    {
        $text = self::text($value);

        if ($text === '') {
            return 0;
        }

        $number = filter_var($text, FILTER_VALIDATE_INT);

        if ($number === false || $number < 0) {
            throw InventoryException::make($field, 'Isi jumlah dengan bilangan bulat 0 atau lebih.');
        }

        return $number;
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
