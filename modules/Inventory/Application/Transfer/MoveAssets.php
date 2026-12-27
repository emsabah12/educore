<?php

namespace Modules\Inventory\Application\Transfer;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Transfer\Transfer;

/**
 * Mutasi lokasi aset (PRD-013 §7, IV-3): pindah ruangan saja, pemilik tetap (OD-IV-19), dicatat langsung oleh
 * petugas (OD-IV-20). Hak kelola per barang diperiksa controller lewat Gate sebelum memanggil service ini.
 *
 * - `moveWhole`: satu atau banyak barang pindah utuh ke satu ruangan (maks. 100, semua atau tidak).
 * - `movePart`: barang kolektif dipindah sebagian (OD-IV-21); bagian itu menjadi aset baru berkode sendiri.
 *
 * Aturan bersama (§7.2): barang Aktif; ruangan tujuan boleh menampung barang lembaga pemiliknya dan berbeda dari
 * ruangan asal; tanggal ≤ hari ini, paling jauh 1 tahun lalu, tidak sebelum tanggal masuk atau mutasi terakhir;
 * alasan 5–300 karakter. Barang dikunci (FOR UPDATE) agar dua petugas tidak memindahkan barang yang sama bersamaan.
 */
final class MoveAssets
{
    public const MAX_ASSETS = 100;

    private const MOVE_EVENTS = [AssetEventType::Moved, AssetEventType::Split, AssetEventType::SplitFrom];

    public function __construct(
        private readonly AssetPlacement $placement,
        private readonly AssetCodes $codes,
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $assetIds
     *
     * @throws InventoryException
     */
    public function moveWhole(string $tenantId, array $assetIds, mixed $toLocationId, mixed $movedOn, mixed $reason, string $actorId): Transfer
    {
        $ids = array_values(array_unique($assetIds));

        if ($ids === []) {
            throw InventoryException::make('aset', 'Pilih minimal satu barang.');
        }

        if (count($ids) > self::MAX_ASSETS) {
            throw InventoryException::make('aset', 'Paling banyak '.self::MAX_ASSETS.' barang sekali pindah.');
        }

        $reasonText = self::reason($reason);

        return DB::transaction(function () use ($tenantId, $ids, $toLocationId, $movedOn, $reasonText, $actorId): Transfer {
            $room = $this->room($tenantId, $toLocationId);
            $assets = $this->lock($tenantId, $ids);

            if ($assets->count() !== count($ids)) {
                throw InventoryException::make('aset', 'Ada barang yang tidak ditemukan. Muat ulang halaman.');
            }

            $date = $this->date($tenantId, $assets, $movedOn);
            $names = $this->locationNames($tenantId, array_values($assets->map(fn (Asset $asset): string => $asset->location_id)->all()));

            foreach ($assets as $asset) {
                $this->assertMovable($asset, $room);
            }

            $transfer = $this->createTransfer($tenantId, $room, $date, $reasonText, $actorId);

            foreach ($assets as $asset) {
                $from = $asset->location_id;
                $this->addItem($tenantId, $transfer, $asset, $from, $asset->qty_good, $asset->qty_minor, $asset->qty_major, null);
                $asset->location_id = $room->id;
                $asset->save();
                $this->history->record($tenantId, $asset->id, AssetEventType::Moved, $date, [
                    'dari' => $names[$from] ?? '-',
                    'ke' => $room->name,
                    'alasan' => $reasonText,
                ], $actorId);
            }

            $this->recordAudit($tenantId, $transfer, $assets, $room);

            return $transfer;
        });
    }

    /**
     * Kolektif dipindah sebagian. Bila jumlahnya sama dengan seluruh barang, diperlakukan sebagai pindah utuh.
     *
     * @return array{transfer: Transfer, new_asset_id: string|null}
     *
     * @throws InventoryException
     */
    public function movePart(string $tenantId, string $assetId, mixed $toLocationId, mixed $movedOn, mixed $reason, mixed $good, mixed $minor, mixed $major, string $actorId): array
    {
        $reasonText = self::reason($reason);
        $moving = ['good' => self::count($good, 'qty_good'), 'minor' => self::count($minor, 'qty_minor'), 'major' => self::count($major, 'qty_major')];
        $total = array_sum($moving);

        if ($total < 1) {
            throw InventoryException::make('qty_good', 'Isi jumlah yang dipindah, minimal 1.');
        }

        return DB::transaction(function () use ($tenantId, $assetId, $toLocationId, $movedOn, $reasonText, $moving, $total, $actorId): array {
            $room = $this->room($tenantId, $toLocationId);
            $assets = $this->lock($tenantId, [$assetId]);
            $asset = $assets->first();

            if (! $asset instanceof Asset) {
                throw InventoryException::make('aset', 'Barang tidak ditemukan. Muat ulang halaman.');
            }

            if ($asset->tracking !== AssetTracking::Collective) {
                throw InventoryException::make('qty_good', 'Hanya barang kolektif yang bisa dipindah sebagian.');
            }

            foreach (['good' => 'qty_good', 'minor' => 'qty_minor', 'major' => 'qty_major'] as $key => $column) {
                if ($moving[$key] > $asset->{$column}) {
                    throw InventoryException::make($column, "Melebihi yang ada ({$asset->{$column}}).");
                }
            }

            $remaining = $asset->quantity() - $total;

            if ($remaining === 1) {
                throw InventoryException::make('qty_good', 'Sisa di kode lama tinggal 1 buah, padahal barang kolektif minimal 2. Pindahkan semuanya, atau sisakan minimal 2.');
            }

            $date = $this->date($tenantId, $assets, $movedOn);
            $this->assertMovable($asset, $room);
            $from = $asset->location_id;
            $fromName = $this->locationNames($tenantId, [$from])[$from] ?? '-';
            $transfer = $this->createTransfer($tenantId, $room, $date, $reasonText, $actorId);

            if ($remaining === 0) {
                // Seluruh jumlah dipindah: sama dengan pindah utuh, kode tidak berubah.
                $this->addItem($tenantId, $transfer, $asset, $from, $asset->qty_good, $asset->qty_minor, $asset->qty_major, null);
                $asset->location_id = $room->id;
                $asset->save();
                $this->history->record($tenantId, $asset->id, AssetEventType::Moved, $date, ['dari' => $fromName, 'ke' => $room->name, 'alasan' => $reasonText], $actorId);
                $this->recordAudit($tenantId, $transfer, $assets, $room);

                return ['transfer' => $transfer, 'new_asset_id' => null];
            }

            $part = $this->splitOff($tenantId, $asset, $room, $moving, $total);
            $this->addItem($tenantId, $transfer, $asset, $from, $moving['good'], $moving['minor'], $moving['major'], $part->id);

            $asset->qty_good -= $moving['good'];
            $asset->qty_minor -= $moving['minor'];
            $asset->qty_major -= $moving['major'];
            $asset->save();

            $this->history->record($tenantId, $asset->id, AssetEventType::Split, $date, [
                'jumlah' => $total,
                'kode_baru' => $part->code,
                'ke' => $room->name,
                'alasan' => $reasonText,
            ], $actorId);
            $this->history->record($tenantId, $part->id, AssetEventType::SplitFrom, $date, [
                'jumlah' => $total,
                'kode_asal' => $asset->code,
                'dari' => $fromName,
                'ke' => $room->name,
                'alasan' => $reasonText,
            ], $actorId);
            $this->recordAudit($tenantId, $transfer, $assets, $room);

            return ['transfer' => $transfer, 'new_asset_id' => $part->id];
        });
    }

    /**
     * Aset baru hasil pecahan (OD-IV-21): kolektif bila ≥ 2 buah, per unit bila 1 buah [ASUMSI §7.2]. Data barang
     * disalin dari barang asal; kode baru memakai tahun masuk asal.
     *
     * @param  array{good: int, minor: int, major: int}  $moving
     */
    private function splitOff(string $tenantId, Asset $asset, Location $room, array $moving, int $total): Asset
    {
        $owner = Organization::query()->withoutGlobalScope('tenant')->findOrFail($asset->organization_id);
        $category = Category::query()->withoutGlobalScope('tenant')->findOrFail($asset->category_id);
        $code = $this->codes->reserve($tenantId, $owner->code, $category->code, $asset->acquired_on->year, 1)[0];

        $part = new Asset;
        $part->fill([
            'tenant_id' => $tenantId,
            'organization_id' => $asset->organization_id,
            'category_id' => $asset->category_id,
            'location_id' => $room->id,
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
            'qty_good' => $moving['good'],
            'qty_minor' => $moving['minor'],
            'qty_major' => $moving['major'],
            'status' => AssetStatus::Active,
            'acquisition_source' => $asset->acquisition_source,
            'acquired_on' => $asset->acquired_on,
            'unit_value' => $asset->unit_value,
            'document_number' => $asset->document_number,
        ]);
        $part->save();

        return $part;
    }

    /**
     * @throws InventoryException
     */
    private function assertMovable(Asset $asset, Location $room): void
    {
        if ($asset->status !== AssetStatus::Active) {
            throw InventoryException::make('aset', "{$asset->code} tidak aktif ({$asset->status->label()}); tidak bisa dipindah.");
        }

        // Kolektif yang sebagian dipinjam tidak bisa dipindah/dipecah sampai kembali (PRD-013 §9.2 butir 6).
        if ($asset->isOnLoan()) {
            throw InventoryException::make('aset', "{$asset->code} sedang dipinjam; kembalikan dulu sebelum dipindah.");
        }

        // Kolektif yang sebagian sedang dirawat juga dikunci (§10.2 butir 1); per unit sudah berstatus Dalam perbaikan.
        if ($asset->isInRepair()) {
            throw InventoryException::make('aset', "{$asset->code} sedang dirawat; selesaikan perawatannya dulu sebelum dipindah.");
        }

        if ($asset->isPendingWriteoff()) {
            throw InventoryException::make('aset', "{$asset->code} sedang diajukan dihapus; tidak bisa dipindah.");
        }

        if ($asset->isPendingTransfer()) {
            throw InventoryException::make('aset', "{$asset->code} sedang diajukan pindah kepemilikan; tidak bisa dipindah ruangan.");
        }

        if ($asset->location_id === $room->id) {
            throw InventoryException::make('location_id', "{$asset->code} sudah berada di {$room->name}.");
        }

        $this->placement->assertCanHost($room, $asset->organization_id, 'location_id');
    }

    /**
     * @throws InventoryException
     */
    private function room(string $tenantId, mixed $locationId): Location
    {
        $room = is_string($locationId) && Str::isUuid($locationId)
            ? Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($locationId)->first()
            : null;

        if (! $room instanceof Location) {
            throw InventoryException::make('location_id', 'Pilih ruangan tujuan.');
        }

        return $room;
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, Asset>
     */
    private function lock(string $tenantId, array $ids): Collection
    {
        return Asset::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id))))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Asset>  $assets
     *
     * @throws InventoryException
     */
    private function date(string $tenantId, Collection $assets, mixed $value): CarbonImmutable
    {
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value)
            : null;

        if (! $date instanceof CarbonImmutable || $date->toDateString() !== $value) {
            throw InventoryException::make('moved_on', 'Isi tanggal pindah yang benar.');
        }

        if ($date->gt($today)) {
            throw InventoryException::make('moved_on', 'Tanggal pindah tidak boleh di masa depan.');
        }

        if ($date->lt($today->subYear())) {
            throw InventoryException::make('moved_on', 'Tanggal pindah paling jauh 1 tahun lalu.');
        }

        foreach ($assets as $asset) {
            if ($date->lt($asset->acquired_on)) {
                throw InventoryException::make('moved_on', "Tanggal pindah sebelum tanggal masuk {$asset->code} ({$asset->acquired_on->format('d-m-Y')}).");
            }
        }

        $last = DB::table('inv_asset_events')
            ->where('tenant_id', $tenantId)
            ->whereIn('asset_id', $assets->pluck('id')->all())
            ->whereIn('type', array_map(fn (AssetEventType $type): string => $type->value, self::MOVE_EVENTS))
            ->where('happened_on', '>', $date->toDateString())
            ->orderByDesc('happened_on')
            ->first(['asset_id', 'happened_on']);

        if ($last !== null) {
            $code = $assets->firstWhere('id', $last->asset_id)?->code;
            $when = CarbonImmutable::parse((string) $last->happened_on)->format('d-m-Y');

            throw InventoryException::make('moved_on', "{$code} terakhir dipindah {$when}; tanggal pindah tidak boleh sebelum itu.");
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function reason(mixed $value): string
    {
        $text = is_string($value) ? trim($value) : '';

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Alasan wajib diisi, 5–300 karakter.');
        }

        return $text;
    }

    /**
     * @throws InventoryException
     */
    private static function count(mixed $value, string $field): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $text = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : '');

        if (preg_match('/^\d{1,9}$/', $text) !== 1) {
            throw InventoryException::make($field, 'Isi angka bulat 0 atau lebih.');
        }

        return (int) $text;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function locationNames(string $tenantId, array $ids): array
    {
        /** @var array<string, string> */
        return DB::table('inv_locations')->where('tenant_id', $tenantId)->whereIn('id', array_values(array_unique($ids)))->pluck('name', 'id')->all();
    }

    private function createTransfer(string $tenantId, Location $room, CarbonImmutable $date, string $reason, string $actorId): Transfer
    {
        $transfer = new Transfer;
        $transfer->fill([
            'tenant_id' => $tenantId,
            'to_location_id' => $room->id,
            'moved_on' => $date,
            'reason' => $reason,
            'created_by' => $actorId,
        ]);
        $transfer->save();

        return $transfer;
    }

    private function addItem(string $tenantId, Transfer $transfer, Asset $asset, string $fromLocationId, int $good, int $minor, int $major, ?string $newAssetId): void
    {
        DB::table('inv_transfer_items')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'transfer_id' => $transfer->id,
            'asset_id' => $asset->id,
            'from_location_id' => $fromLocationId,
            'qty_good' => $good,
            'qty_minor' => $minor,
            'qty_major' => $major,
            'new_asset_id' => $newAssetId,
        ]);
    }

    /**
     * Audit per lembaga pemilik: jumlah barang & ruangan tujuan, tanpa alasan (§7.3).
     *
     * @param  Collection<int, Asset>  $assets
     */
    private function recordAudit(string $tenantId, Transfer $transfer, Collection $assets, Location $room): void
    {
        foreach ($assets->groupBy('organization_id') as $organizationId => $group) {
            $this->audit->record(
                InventoryAuditAction::ASSETS_MOVED,
                InventoryAuditAction::SUBJECT_TRANSFER,
                $transfer->id,
                ['barang' => $group->count(), 'ruangan' => $room->name],
                organizationId: (string) $organizationId,
                tenantId: $tenantId,
            );
        }
    }
}
