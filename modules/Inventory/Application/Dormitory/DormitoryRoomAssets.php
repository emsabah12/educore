<?php

namespace Modules\Inventory\Application\Dormitory;

use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Report\AssetReports;
use Modules\Inventory\Application\Report\RoomCards;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Location\Location;

/**
 * Isi halaman "Barang kamar asrama" (PRD-013 IV-10 §14.3–§14.4): seluruh aset dimiliki di ruangan yang tertaut ke kamar
 * asrama, tanpa nilai rupiah (pola KIR §13.5). Dibuka lewat tautan dari halaman kamar asrama & Kamar saya.
 *
 * @phpstan-type RoomAsset array{id: string, code: string, name: string, category: string, tracking: string, quantity: int, good: int, minor: int, major: int, note: string}
 */
final class DormitoryRoomAssets
{
    public function __construct(private readonly AssetDirectory $assets) {}

    /**
     * @return array{path: string, pic: string|null, assets: list<RoomAsset>}
     */
    public function forLocation(Location $location): array
    {
        $rows = [];

        foreach (Asset::query()->withoutGlobalScope('tenant')
            ->join('inv_categories as c', 'c.id', '=', 'inv_assets.category_id')
            ->where('inv_assets.tenant_id', $location->tenant_id)
            ->where('inv_assets.location_id', $location->id)
            ->whereIn('inv_assets.status', array_map(fn (AssetStatus $status): string => $status->value, AssetReports::OWNED))
            ->orderBy('c.name')->orderBy('inv_assets.code')
            ->get(['inv_assets.*', 'c.name as category_name']) as $asset) {
            $rows[] = [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'category' => (string) $asset->getAttribute('category_name'),
                'tracking' => $asset->tracking->value,
                'quantity' => $asset->qty_good + $asset->qty_minor + $asset->qty_major,
                'good' => $asset->qty_good,
                'minor' => $asset->qty_minor,
                'major' => $asset->qty_major,
                'note' => RoomCards::note($asset),
            ];
        }

        return [
            'path' => $this->assets->path($location->id),
            'pic' => $this->assets->activePics([$location->id])[$location->id] ?? null,
            'assets' => $rows,
        ];
    }
}
