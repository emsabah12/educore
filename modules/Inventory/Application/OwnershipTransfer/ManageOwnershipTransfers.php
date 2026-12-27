<?php

namespace Modules\Inventory\Application\OwnershipTransfer;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransfer;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;

/**
 * Pindah kepemilikan aset antar lembaga (PRD-013 §16.2, IV-12a). Hak akses dicek controller: mengajukan/membatalkan
 * `inventory.items.manage` di lembaga asal, menerima/menolak di lembaga tujuan (§16.4).
 *
 * Selama Diajukan, barang dikunci lewat `qty_transfer_*` (per unit juga berstatus Diajukan pindah). Diterima → utuh:
 * aset yang sama berganti lembaga, kode, dan ruangan; sebagian: aset baru milik lembaga tujuan, aset asal berkurang.
 * Ditolak/Dibatalkan → barang kembali seperti semula.
 */
final class ManageOwnershipTransfers
{
    public const MAX_ITEMS = 50;

    public const TEXT_MIN = 5;

    public const TEXT_MAX = 300;

    public function __construct(
        private readonly AssetHistory $history,
        private readonly AssetCodes $codes,
        private readonly AssetPlacement $placement,
        private readonly AuditLogger $audit,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * @param  list<array{asset_id?: mixed, qty_good?: mixed, qty_minor?: mixed, qty_major?: mixed}>  $lines  kolektif:
     *                                                                                                        jumlah per kondisi; tanpa jumlah = seluruhnya
     *
     * @throws InventoryException
     */
    public function submit(string $tenantId, array $lines, mixed $toOrganizationId, mixed $reason, string $actorId): OwnershipTransfer
    {
        $reasonText = self::text($reason);

        if (mb_strlen($reasonText) < self::TEXT_MIN || mb_strlen($reasonText) > self::TEXT_MAX) {
            throw InventoryException::make('reason', 'Tulis alasan pindah kepemilikan '.self::TEXT_MIN.'–'.self::TEXT_MAX.' karakter.');
        }

        $target = is_string($toOrganizationId) && Str::isUuid($toOrganizationId)
            ? Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($toOrganizationId)->first()
            : null;

        if (! $target instanceof Organization || $target->status !== OrganizationStatus::Active) {
            throw InventoryException::make('to_organization_id', 'Pilih lembaga tujuan yang aktif.');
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

        return DB::transaction(function () use ($tenantId, $wanted, $target, $reasonText, $actorId): OwnershipTransfer {
            $assets = Asset::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                ->whereKey(array_keys($wanted))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $fromId = null;
            $rows = [];
            $total = 0;

            foreach ($wanted as $id => $line) {
                $asset = $assets->get($id);
                $field = "items.{$line['index']}";

                if (! $asset instanceof Asset) {
                    throw InventoryException::make($field.'.asset_id', 'Barang tidak ditemukan.');
                }

                $fromId ??= $asset->organization_id;

                if ($asset->organization_id !== $fromId) {
                    throw InventoryException::make($field.'.asset_id', 'Semua barang dalam satu pengajuan harus milik lembaga yang sama.');
                }

                if ($asset->organization_id === $target->id) {
                    throw InventoryException::make('to_organization_id', "{$asset->code} sudah milik {$target->name}. Pilih lembaga tujuan lain.");
                }

                [$good, $minor, $major] = self::portion($asset, $line, $field);
                $total += ($asset->unit_value ?? 0) * ($good + $minor + $major);

                $asset->qty_transfer_good += $good;
                $asset->qty_transfer_minor += $minor;
                $asset->qty_transfer_major += $major;

                if ($asset->tracking === AssetTracking::Unit) {
                    $asset->status = AssetStatus::PendingTransfer;
                }

                $asset->save();
                $rows[] = ['asset' => $asset, 'good' => $good, 'minor' => $minor, 'major' => $major];
            }

            $transfer = new OwnershipTransfer;
            $transfer->forceFill([
                'tenant_id' => $tenantId,
                'number' => $this->nextNumber($tenantId),
                'from_organization_id' => (string) $fromId,
                'to_organization_id' => $target->id,
                'reason' => $reasonText,
                'status' => OwnershipTransferStatus::Submitted,
                'submitted_by' => $actorId,
            ])->save();

            foreach ($rows as $row) {
                /** @var Asset $asset */
                $asset = $row['asset'];
                DB::table('inv_ownership_transfer_items')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'transfer_id' => $transfer->id,
                    'asset_id' => $asset->id,
                    'old_code' => $asset->code,
                    'qty_good' => $row['good'],
                    'qty_minor' => $row['minor'],
                    'qty_major' => $row['major'],
                    'unit_value' => $asset->unit_value,
                ]);
                $this->history->record($tenantId, $asset->id, AssetEventType::TransferSubmitted, self::today(), [
                    'nomor' => $transfer->number,
                    'jumlah' => $row['good'] + $row['minor'] + $row['major'],
                    'ke' => $target->name,
                    'pindah_kepemilikan' => $transfer->id,
                ], $actorId);
            }

            $this->audit->record(InventoryAuditAction::OWNERSHIP_TRANSFER_SUBMITTED, InventoryAuditAction::SUBJECT_OWNERSHIP_TRANSFER, $transfer->id, [
                'nomor' => $transfer->number, 'dari' => $fromId, 'ke' => $target->id, 'barang' => count($rows), 'total_nilai' => $total,
            ], organizationId: $transfer->from_organization_id, tenantId: $tenantId);
            $this->emails->ownershipSubmitted($transfer->id);

            return $transfer;
        });
    }

    /**
     * Lembaga tujuan menerima ke ruangan yang boleh menampung barangnya (OD-IV-08). Tanggal = hari ini.
     *
     * @throws InventoryException
     */
    public function accept(OwnershipTransfer $transfer, mixed $locationId, string $actorId): OwnershipTransfer
    {
        return DB::transaction(function () use ($transfer, $locationId, $actorId): OwnershipTransfer {
            $target = $this->lockOpen($transfer, 'accept');
            $room = is_string($locationId) && Str::isUuid($locationId)
                ? Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $target->tenant_id)->whereKey($locationId)->first()
                : null;

            if (! $room instanceof Location) {
                throw InventoryException::make('location_id', 'Pilih ruangan tujuan.');
            }

            $this->placement->assertCanHost($room, $target->to_organization_id, 'location_id');

            $from = Organization::query()->withoutGlobalScope('tenant')->findOrFail($target->from_organization_id);
            $to = Organization::query()->withoutGlobalScope('tenant')->findOrFail($target->to_organization_id);
            $today = self::today();
            $total = 0;
            $items = $this->items($target->id);

            foreach ($items as $item) {
                $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($item->asset_id)->lockForUpdate()->firstOrFail();
                $quantity = $item->qty_good + $item->qty_minor + $item->qty_major;
                $total += ($asset->unit_value ?? 0) * $quantity;

                $asset->qty_transfer_good -= $item->qty_good;
                $asset->qty_transfer_minor -= $item->qty_minor;
                $asset->qty_transfer_major -= $item->qty_major;

                $category = Category::query()->withoutGlobalScope('tenant')->findOrFail($asset->category_id);
                $newCode = $this->codes->reserve($asset->tenant_id, $to->code, $category->code, $asset->acquired_on->year, 1)[0];
                $whole = $asset->tracking === AssetTracking::Unit || $quantity >= $asset->quantity();

                if ($whole) {
                    // Aset yang sama berpindah: riwayat lama tetap melekat; kode acak QR tidak diganti (§16.2 butir 5).
                    $asset->forceFill([
                        'organization_id' => $to->id,
                        'code' => $newCode,
                        'location_id' => $room->id,
                        'status' => $asset->tracking === AssetTracking::Unit ? AssetStatus::Active : $asset->status,
                    ])->save();
                    $newAssetId = $asset->id;
                    $remaining = 0;
                } else {
                    $asset->qty_good -= $item->qty_good;
                    $asset->qty_minor -= $item->qty_minor;
                    $asset->qty_major -= $item->qty_major;
                    $asset->save();
                    $remaining = $asset->quantity();
                    $part = $this->splitOff($asset, $to->id, $room->id, $newCode, $item);
                    $newAssetId = $part->id;

                    $this->history->record($asset->tenant_id, $part->id, AssetEventType::TransferredFrom, $today, [
                        'nomor' => $target->number,
                        'dari' => $from->name,
                        'kode_asal' => $item->old_code,
                        'jumlah' => $quantity,
                        'ruangan' => $room->name,
                        'pindah_kepemilikan' => $target->id,
                    ], $actorId);
                }

                $this->history->record($asset->tenant_id, $asset->id, AssetEventType::OwnershipTransferred, $today, [
                    'nomor' => $target->number,
                    'dari' => $from->name,
                    'ke' => $to->name,
                    'kode_lama' => $item->old_code,
                    'kode_baru' => $newCode,
                    'jumlah' => $quantity,
                    'sisa' => $remaining,
                    'pindah_kepemilikan' => $target->id,
                ], $actorId);

                DB::table('inv_ownership_transfer_items')->where('id', $item->id)->update(['new_asset_id' => $newAssetId, 'new_code' => $newCode]);
            }

            $target->forceFill([
                'status' => OwnershipTransferStatus::Accepted,
                'decided_by' => $actorId,
                'decided_at' => now(),
                'to_location_id' => $room->id,
                'received_on' => $today->toDateString(),
            ])->save();

            $this->audit->record(InventoryAuditAction::OWNERSHIP_TRANSFER_ACCEPTED, InventoryAuditAction::SUBJECT_OWNERSHIP_TRANSFER, $target->id, [
                'nomor' => $target->number, 'dari' => $from->id, 'ke' => $to->id, 'barang' => count($items), 'total_nilai' => $total,
            ], organizationId: $target->to_organization_id, tenantId: $target->tenant_id);
            $this->emails->ownershipDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    public function reject(OwnershipTransfer $transfer, mixed $reason, string $actorId): OwnershipTransfer
    {
        $text = self::text($reason);

        if (mb_strlen($text) < self::TEXT_MIN || mb_strlen($text) > self::TEXT_MAX) {
            throw InventoryException::make('reason', 'Tulis alasan penolakan, '.self::TEXT_MIN.'–'.self::TEXT_MAX.' karakter.');
        }

        return DB::transaction(function () use ($transfer, $text, $actorId): OwnershipTransfer {
            $target = $this->lockOpen($transfer, 'reason');
            $count = $this->release($target, $actorId, 'ditolak');
            $target->forceFill(['status' => OwnershipTransferStatus::Rejected, 'decided_by' => $actorId, 'decided_at' => now(), 'reject_reason' => $text])->save();
            $this->audit->record(InventoryAuditAction::OWNERSHIP_TRANSFER_REJECTED, InventoryAuditAction::SUBJECT_OWNERSHIP_TRANSFER, $target->id, [
                'nomor' => $target->number, 'dari' => $target->from_organization_id, 'ke' => $target->to_organization_id, 'barang' => $count,
            ], organizationId: $target->to_organization_id, tenantId: $target->tenant_id);
            $this->emails->ownershipDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * Pengaju membatalkan selama masih Diajukan.
     *
     * @throws InventoryException
     */
    public function cancel(OwnershipTransfer $transfer, string $actorId): OwnershipTransfer
    {
        return DB::transaction(function () use ($transfer, $actorId): OwnershipTransfer {
            $target = $this->lockOpen($transfer, 'cancel');

            if ($target->submitted_by !== $actorId) {
                throw InventoryException::make('cancel', 'Hanya pengaju yang bisa membatalkan pengajuan ini.');
            }

            $count = $this->release($target, $actorId, 'dibatalkan');
            $target->forceFill(['status' => OwnershipTransferStatus::Cancelled, 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->audit->record(InventoryAuditAction::OWNERSHIP_TRANSFER_CANCELLED, InventoryAuditAction::SUBJECT_OWNERSHIP_TRANSFER, $target->id, [
                'nomor' => $target->number, 'dari' => $target->from_organization_id, 'ke' => $target->to_organization_id, 'barang' => $count,
            ], organizationId: $target->from_organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * Jumlah per kondisi [Baik, Rusak ringan, Rusak berat] yang diajukan pindah.
     *
     * @param  array<string, mixed>  $line
     * @return array{0: int, 1: int, 2: int}
     *
     * @throws InventoryException
     */
    private static function portion(Asset $asset, array $line, string $field): array
    {
        if ($asset->status !== AssetStatus::Active) {
            $why = match ($asset->status) {
                AssetStatus::Loaned => 'sedang dipinjam',
                AssetStatus::InRepair => 'sedang dirawat',
                AssetStatus::PendingWriteoff => 'sedang diajukan dihapus',
                AssetStatus::PendingTransfer => 'sudah diajukan pindah kepemilikan',
                default => 'berstatus '.$asset->status->label(),
            };

            throw InventoryException::make($field.'.asset_id', "{$asset->code} {$why}; tidak bisa diajukan pindah kepemilikan.");
        }

        if ($asset->tracking === AssetTracking::Unit) {
            return [$asset->qty_good, $asset->qty_minor, $asset->qty_major];
        }

        // Tanpa jumlah sama sekali (centangan daftar aset) = pindah utuh.
        $given = array_filter([$line['qty_good'] ?? null, $line['qty_minor'] ?? null, $line['qty_major'] ?? null], fn (mixed $value): bool => $value !== null && $value !== '');

        if ($given === []) {
            $good = $asset->qty_good;
            $minor = $asset->qty_minor;
            $major = $asset->qty_major;
        } else {
            $good = self::count($line['qty_good'] ?? null, $field.'.qty_good');
            $minor = self::count($line['qty_minor'] ?? null, $field.'.qty_minor');
            $major = self::count($line['qty_major'] ?? null, $field.'.qty_major');
        }

        foreach ([[$good, $asset->freeGood(), 'qty_good', 'Baik'], [$minor, $asset->freeMinor(), 'qty_minor', 'Rusak ringan'], [$major, $asset->freeMajor(), 'qty_major', 'Rusak berat']] as [$value, $free, $key, $label]) {
            if ($value > $free) {
                throw InventoryException::make("{$field}.{$key}", "{$asset->code}: {$label} yang bisa dipindah hanya {$free} (sisanya dipinjam, dirawat, atau sedang diajukan).");
            }
        }

        $quantity = $good + $minor + $major;

        if ($quantity < 1) {
            throw InventoryException::make($field.'.qty_good', "{$asset->code}: isi jumlah yang dipindah.");
        }

        if ($asset->quantity() - $quantity === 1) {
            throw InventoryException::make($field.'.qty_good', "{$asset->code}: sisa tidak boleh 1 buah (barang kolektif minimal 2). Pindahkan seluruhnya atau sisakan minimal 2.");
        }

        return [$good, $minor, $major];
    }

    /**
     * Aset baru milik lembaga tujuan (pola pecahan mutasi §7.2 butir 5): kolektif bila ≥ 2 buah, per unit bila 1 buah.
     *
     * @param  object{qty_good: int, qty_minor: int, qty_major: int}  $item
     */
    private function splitOff(Asset $asset, string $organizationId, string $locationId, string $code, object $item): Asset
    {
        $total = $item->qty_good + $item->qty_minor + $item->qty_major;
        $part = new Asset;
        $part->fill([
            'tenant_id' => $asset->tenant_id,
            'organization_id' => $organizationId,
            'category_id' => $asset->category_id,
            'location_id' => $locationId,
            'receipt_id' => $asset->receipt_id,
            'code' => $code,
            'name' => $asset->name,
            'brand_model' => $asset->brand_model,
            'serial_number' => null,
            // IV-17a §21.2: bagian pecahan mewarisi ukuran, bahan, sumber dana.
            'size' => $asset->size,
            'material' => $asset->material,
            'fund_source_id' => $asset->fund_source_id,
            'specification' => $asset->specification,
            'tracking' => $total >= 2 ? AssetTracking::Collective : AssetTracking::Unit,
            'qty_good' => $item->qty_good,
            'qty_minor' => $item->qty_minor,
            'qty_major' => $item->qty_major,
            'status' => AssetStatus::Active,
            'acquisition_source' => $asset->acquisition_source,
            'acquired_on' => $asset->acquired_on,
            'unit_value' => $asset->unit_value,
            'document_number' => $asset->document_number,
        ]);
        $part->save();

        return $part;
    }

    /** Kembalikan barang pengajuan ke keadaan semula (ditolak/dibatalkan). Mengembalikan jumlah barang. */
    private function release(OwnershipTransfer $transfer, string $actorId, string $how): int
    {
        $items = $this->items($transfer->id);

        foreach ($items as $item) {
            $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($item->asset_id)->lockForUpdate()->firstOrFail();
            $asset->qty_transfer_good -= $item->qty_good;
            $asset->qty_transfer_minor -= $item->qty_minor;
            $asset->qty_transfer_major -= $item->qty_major;

            if ($asset->tracking === AssetTracking::Unit) {
                $asset->status = AssetStatus::Active;
            }

            $asset->save();
            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::TransferReturned, self::today(), [
                'nomor' => $transfer->number,
                'keterangan' => "Pengajuan {$how}",
                'pindah_kepemilikan' => $transfer->id,
            ], $actorId);
        }

        return count($items);
    }

    /**
     * @throws InventoryException
     */
    private function lockOpen(OwnershipTransfer $transfer, string $field): OwnershipTransfer
    {
        $target = OwnershipTransfer::query()->withoutGlobalScope('tenant')->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

        if ($target->status !== OwnershipTransferStatus::Submitted) {
            throw InventoryException::make($field, "Pengajuan sudah {$target->status->label()}.");
        }

        return $target;
    }

    /**
     * @return list<object{id: string, asset_id: string, old_code: string, qty_good: int, qty_minor: int, qty_major: int}>
     */
    private function items(string $transferId): array
    {
        $rows = [];

        foreach (DB::table('inv_ownership_transfer_items')->where('transfer_id', $transferId)->orderBy('old_code')
            ->get(['id', 'asset_id', 'old_code', 'qty_good', 'qty_minor', 'qty_major']) as $row) {
            $rows[] = (object) [
                'id' => (string) $row->id,
                'asset_id' => (string) $row->asset_id,
                'old_code' => (string) $row->old_code,
                'qty_good' => (int) $row->qty_good,
                'qty_minor' => (int) $row->qty_minor,
                'qty_major' => (int) $row->qty_major,
            ];
        }

        return $rows;
    }

    private function nextNumber(string $tenantId): string
    {
        $year = substr(BusinessClock::todayString(), 0, 4);
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["inv_ownership_transfer:{$tenantId}:{$year}"]);
        $last = DB::table('inv_ownership_transfers')->where('tenant_id', $tenantId)->where('number', 'like', "PK-{$year}-%")->max('number');
        $next = is_string($last) ? ((int) substr($last, 8)) + 1 : 1;

        return sprintf('PK-%s-%04d', $year, $next);
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    }

    /**
     * @throws InventoryException
     */
    private static function count(mixed $value, string $field): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (! is_numeric($value) || (int) $value != $value || (int) $value < 0) {
            throw InventoryException::make($field, 'Jumlah harus bilangan bulat 0 atau lebih.');
        }

        return (int) $value;
    }
}
