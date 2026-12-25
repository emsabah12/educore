<?php

namespace Modules\Inventory\Application\Report;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;

/**
 * Kartu Inventaris Ruangan (KIR, PRD-013 §13.5, IV-9b): daftar barang dimiliki per ruangan untuk dicetak & ditempel,
 * tanpa nilai rupiah. Ruangan yang boleh dicetak: ruangan di pohon lokasi lembaga yang boleh dilihat, ruangan yang
 * berisi barang yang boleh dilihat, atau ruangan yang di-PIC-i. Isi kartu = barang yang boleh dilihat pencetak.
 *
 * @phpstan-type RoomOption array{id: string, name: string, path: string, building_id: string, building: string, items: int, codes: int, pic: string|null}
 * @phpstan-type CardItem array{code: string, name: string, brand_model: string|null, year: int, quantity: int, good: int, minor: int, major: int, note: string}
 * @phpstan-type Card array{id: string, name: string, path: string, owner: string, pic: string|null, codes: int, items: int, rows: list<CardItem>}
 */
final class RoomCards
{
    /** Ruangan paling banyak sekali cetak (§13.5). */
    public const MAX_ROOMS = 50;

    /** @var array<string, array{id: string, name: string}> */
    private array $buildings = [];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    /**
     * Ruangan yang boleh dicetak KIR-nya, urut jalur lokasi.
     *
     * @return list<RoomOption>
     */
    public function rooms(string $tenantId): array
    {
        $ids = $this->allowedRoomIds($tenantId);

        if ($ids === []) {
            return [];
        }

        $counts = [];

        foreach ($this->ownedVisible()->whereIn('location_id', $ids)->toBase()
            ->selectRaw('location_id, count(*) as codes, coalesce(sum(qty_good + qty_minor + qty_major), 0) as items')
            ->groupBy('location_id')->get() as $row) {
            $counts[(string) $row->location_id] = ['codes' => (int) $row->codes, 'items' => (int) $row->items];
        }

        $rooms = DB::table('inv_locations')->whereIn('id', $ids)->get(['id', 'name']);
        $pics = $this->assets->activePics($ids);
        $result = [];

        foreach ($rooms as $room) {
            $id = (string) $room->id;
            $path = $this->assets->path($id);
            $building = $this->building($id);
            $result[] = [
                'id' => $id,
                'name' => (string) $room->name,
                'path' => $path,
                'building_id' => $building['id'],
                'building' => $building['name'],
                'items' => $counts[$id]['items'] ?? 0,
                'codes' => $counts[$id]['codes'] ?? 0,
                'pic' => $pics[$id] ?? null,
            ];
        }

        usort($result, fn (array $a, array $b): int => strnatcasecmp($a['path'], $b['path']));

        return $result;
    }

    /**
     * Semua ruangan yang diminta boleh dicetak?
     *
     * @param  list<string>  $roomIds
     */
    public function allows(string $tenantId, array $roomIds): bool
    {
        return $roomIds !== [] && array_diff($roomIds, $this->allowedRoomIds($tenantId)) === [];
    }

    /**
     * Isi kartu per ruangan, urut seperti permintaan.
     *
     * @param  list<string>  $roomIds
     * @return list<Card>
     */
    public function cards(array $roomIds): array
    {
        $rooms = DB::table('inv_locations as l')->leftJoin('organizations as o', 'o.id', '=', 'l.organization_id')
            ->whereIn('l.id', $roomIds)->get(['l.id', 'l.name', 'o.name as owner'])->keyBy('id');
        $pics = $this->assets->activePics($roomIds);
        $categories = DB::table('inv_categories')->pluck('name', 'id')->all();
        $assets = $this->ownedVisible()->whereIn('location_id', $roomIds)->get()->groupBy('location_id');
        $cards = [];

        foreach ($roomIds as $roomId) {
            $room = $rooms->get($roomId);

            if ($room === null) {
                continue;
            }

            /** @var list<Asset> $items */
            $items = array_values(($assets->get($roomId) ?? collect())->all());
            usort($items, fn (Asset $a, Asset $b): int => strnatcasecmp((string) ($categories[$a->category_id] ?? ''), (string) ($categories[$b->category_id] ?? '')) ?: strcmp($a->code, $b->code));
            $rows = array_map(fn (Asset $asset): array => [
                'code' => $asset->code,
                'name' => $asset->name,
                'brand_model' => $asset->brand_model,
                'year' => (int) $asset->acquired_on->format('Y'),
                'quantity' => $asset->quantity(),
                'good' => $asset->qty_good,
                'minor' => $asset->qty_minor,
                'major' => $asset->qty_major,
                'note' => self::note($asset),
            ], $items);

            $cards[] = [
                'id' => $roomId,
                'name' => (string) $room->name,
                'path' => $this->assets->path($roomId),
                'owner' => (string) ($room->owner ?? '—'),
                'pic' => $pics[$roomId] ?? null,
                'codes' => count($rows),
                'items' => array_sum(array_column($rows, 'quantity')),
                'rows' => $rows,
            ];
        }

        return $cards;
    }

    /** Keterangan keadaan barang yang tidak sedang di ruangan seluruhnya ("2 dipinjam", "Dalam perbaikan"). */
    public static function note(Asset $asset): string
    {
        if ($asset->tracking === AssetTracking::Unit) {
            return match ($asset->status) {
                AssetStatus::Loaned => 'Dipinjam',
                AssetStatus::InRepair => 'Dalam perbaikan',
                AssetStatus::PendingWriteoff => 'Diajukan dihapus',
                AssetStatus::PendingTransfer => 'Diajukan pindah',
                default => '',
            };
        }

        return implode(', ', array_filter([
            $asset->qty_loaned > 0 ? $asset->qty_loaned.' dipinjam' : null,
            $asset->repairQuantity() > 0 ? $asset->repairQuantity().' diperbaiki' : null,
            $asset->writeoffQuantity() > 0 ? $asset->writeoffQuantity().' diajukan dihapus' : null,
            $asset->transferQuantity() > 0 ? $asset->transferQuantity().' diajukan pindah' : null,
        ]));
    }

    /**
     * @return Builder<Asset>
     */
    private function ownedVisible(): Builder
    {
        return $this->assets->visible()->whereIn('status', array_map(fn (AssetStatus $status): string => $status->value, AssetReports::OWNED));
    }

    /**
     * Ruangan aktif di pohon lokasi lembaga yang boleh dilihat, ruangan berisi barang yang boleh dilihat, dan ruangan
     * yang di-PIC-i.
     *
     * @return list<string>
     */
    private function allowedRoomIds(string $tenantId): array
    {
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $owned = $nodes === [] ? [] : DB::table('inv_locations')->where('tenant_id', $tenantId)->where('level', 'RUANGAN')
            ->where('is_active', true)->whereIn('organization_id', $nodes)->pluck('id')->all();
        $withAssets = $this->ownedVisible()->toBase()->distinct()->pluck('location_id')->all();

        return array_values(array_unique(array_map('strval', [...$owned, ...$withAssets, ...$this->assets->picRoomIds()])));
    }

    /**
     * Gedung tempat ruangan berada.
     *
     * @return array{id: string, name: string}
     */
    private function building(string $roomId): array
    {
        if (isset($this->buildings[$roomId])) {
            return $this->buildings[$roomId];
        }

        $current = DB::table('inv_locations')->where('id', $roomId)->first(['id', 'parent_id', 'name']);

        while ($current !== null && $current->parent_id !== null) {
            $current = DB::table('inv_locations')->where('id', $current->parent_id)->first(['id', 'parent_id', 'name']);
        }

        return $this->buildings[$roomId] = $current === null ? ['id' => $roomId, 'name' => '—'] : ['id' => (string) $current->id, 'name' => (string) $current->name];
    }
}
