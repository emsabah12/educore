<?php

namespace Modules\Inventory\Application\Asset;

use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;

/**
 * Aturan tempat barang (PRD-013 OD-IV-08, §6.1): barang berada di ruangan aktif, di pohon lokasi milik lembaga
 * pemilik barang atau salah satu induknya (gedung milik Unit 1 boleh menampung barang MTs Unit 1, tidak sebaliknya).
 */
final class AssetPlacement
{
    public function __construct(private readonly OrganizationTree $tree) {}

    /**
     * @throws InventoryException
     */
    public function assertCanHost(Location $room, string $ownerOrganizationId, string $field): void
    {
        if ($room->level !== LocationLevel::Room) {
            throw InventoryException::make($field, 'Barang hanya bisa ditempatkan di ruangan, bukan gedung atau lantai.');
        }

        if (! $room->is_active) {
            throw InventoryException::make($field, "{$room->name} nonaktif. Pilih ruangan lain.");
        }

        if (! $this->tree->isDescendantOrSelf($room->tenant_id, $room->organization_id, $ownerOrganizationId)) {
            throw InventoryException::make($field, "{$room->name} tidak bisa menampung barang lembaga ini. Pilih ruangan di gedung milik lembaga itu atau induknya.");
        }
    }
}
