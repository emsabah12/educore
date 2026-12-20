<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Support\Str;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\RoomType;

/**
 * Gudang barang habis pakai (OD-IV-22): ruangan aktif berjenis Gudang di pohon lokasi yang boleh menampung barang
 * lembaga pemilik (aturan AssetPlacement). Dipakai penerimaan (IV-4a), barang keluar & penyerahan permintaan (IV-4b).
 */
final class Warehouses
{
    public function __construct(
        private readonly AssetPlacement $placement,
        private readonly LocationDirectory $locations,
    ) {}

    /**
     * @throws InventoryException
     */
    public function assertWarehouse(string $tenantId, mixed $locationId, string $ownerId, string $field = 'location_id'): Location
    {
        $warehouse = is_string($locationId) && Str::isUuid($locationId)
            ? Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($locationId)->sharedLock()->first()
            : null;

        if (! $warehouse instanceof Location) {
            throw InventoryException::make($field, 'Pilih gudang.');
        }

        $this->placement->assertCanHost($warehouse, $ownerId, $field);

        if ($warehouse->room_type !== RoomType::Warehouse) {
            throw InventoryException::make($field, "{$warehouse->name} bukan gudang. Barang habis pakai disimpan di ruangan berjenis Gudang.");
        }

        return $warehouse;
    }

    /**
     * Semua gudang aktif beserta lembaga pemilik pohonnya; layar menyaring per lembaga (pemilik pohon = lembaga itu
     * atau induknya).
     *
     * @return list<array{value: string, label: string, owner: string}>
     */
    public function options(string $tenantId): array
    {
        $options = [];

        foreach ($this->locations->roomOptions($tenantId) as $room) {
            if ($room['type'] === RoomType::Warehouse->value) {
                $options[] = ['value' => $room['value'], 'label' => $room['label'], 'owner' => $room['owner']];
            }
        }

        return $options;
    }
}
