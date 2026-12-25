<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Dormitory\Contracts\DormitoryRoomInventory;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Dormitory\DormitoryLocations;
use Modules\Inventory\Application\Dormitory\DormitoryRoomAssets;
use Modules\Inventory\Application\Dormitory\UnifyDormitoryInventory;
use Modules\Inventory\Application\Report\RoomCards;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Penyatuan inventaris kamar asrama ke Sarpras (PRD-013 IV-10 §14.2–§14.3).
 *
 * - Daftar asrama, buat lokasi dari asrama, pindahkan barang, tautkan/lepas kamar: `inventory.items.manage` di lembaga
 *   pemilik asrama / pohon lokasi (di luar cakupan 404, tanpa izin 403).
 * - Halaman barang kamar asrama: izin lihat Sarpras di pohon ruangan, PIC ruangan, izin lihat fasilitas asrama, atau
 *   wali kamar aktif kamar itu. Selain itu 404.
 *
 * @phpstan-import-type DormitoryRow from DormitoryFacilities
 */
final class DormitoryInventoryController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly DormitoryFacilities $facilities,
    ) {}

    public function index(DormitoryRoomInventory $inventory): Response
    {
        Gate::authorize(InventoryAccess::MANAGE);

        $tenantId = $this->tenantId();
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);
        $names = Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('id', $nodes)->pluck('name', 'id')->all();
        $rows = [];

        foreach ($nodes as $node) {
            foreach ($this->facilities->dormitoriesOwnedBy($tenantId, $node) as $dormitory) {
                $rooms = 0;
                $roomIds = [];

                foreach ($this->facilities->structure($tenantId, $dormitory['id']) as $building) {
                    foreach ($building['rooms'] as $room) {
                        if ($building['is_active'] && $room['is_active']) {
                            $rooms++;
                            $roomIds[] = $room['id'];
                        }
                    }
                }

                $rows[] = [
                    'id' => $dormitory['id'],
                    'code' => $dormitory['code'],
                    'name' => $dormitory['name'],
                    'is_active' => $dormitory['is_active'],
                    'organization_id' => $node,
                    'organization' => (string) ($names[$node] ?? ''),
                    'rooms' => $rooms,
                    'linked_rooms' => $roomIds === [] ? 0 : Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('dormitory_room_id', $roomIds)->count(),
                    'items' => $dormitory['unified_at'] === null ? count($inventory->activeItems($tenantId, $dormitory['id'])) : 0,
                    'unified_at' => $dormitory['unified_at'],
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['organization'], $a['name']] <=> [$b['organization'], $b['name']]);

        return Inertia::render('inventory/dormitories/index', ['dormitories' => $rows]);
    }

    public function locations(string $dormitory, DormitoryLocations $links): Response
    {
        $target = $this->managedDormitory($dormitory);

        return Inertia::render('inventory/dormitories/locations', [
            'dormitory' => $target,
            'plan' => $links->plan($this->tenantId(), $target),
        ]);
    }

    public function storeLocations(string $dormitory, DormitoryLocations $links): RedirectResponse
    {
        $target = $this->managedDormitory($dormitory);
        $count = $this->attempt(fn (): array => $links->save($this->tenantId(), $target, $this->actorId()));

        Inertia::flash('toast', ['type' => 'success', 'message' => sprintf(
            'Lokasi asrama %s: %d gedung & %d kamar dibuat, %d gedung & %d kamar ditautkan.',
            $target['name'], $count['buildings_created'], $count['rooms_created'], $count['buildings_linked'], $count['rooms_linked'],
        )]);

        return redirect()->route('inventory.locations.index', ['lembaga' => $target['organization_id']]);
    }

    public function move(string $dormitory, UnifyDormitoryInventory $unify): Response
    {
        $target = $this->managedDormitory($dormitory);

        return Inertia::render('inventory/dormitories/move', [
            'dormitory' => $target,
            'preview' => $target['unified_at'] === null ? $unify->preview($this->tenantId(), $target) : null,
            'categories' => array_values(Category::query()->where('kind', CategoryKind::Asset->value)->where('is_active', true)->orderBy('name')
                ->get(['id', 'code', 'name'])->map(fn (Category $category): array => ['value' => $category->id, 'label' => "{$category->name} ({$category->code})"])->all()),
            'max' => UnifyDormitoryInventory::MAX_ITEMS,
        ]);
    }

    public function storeMove(Request $request, string $dormitory, UnifyDormitoryInventory $unify): RedirectResponse
    {
        $target = $this->managedDormitory($dormitory);
        $categories = $request->input('categories');
        $result = $this->attempt(fn (): array => $unify->save($this->tenantId(), $target, is_array($categories) ? $categories : [], $this->actorId()));

        $message = "Inventaris {$target['name']} disatukan ke Sarpras: {$result['items']} barang → {$result['assets']} aset";
        $message .= $result['lost_assets'] > 0
            ? ", {$result['lost_assets']} aset hilang diajukan penghapusan (".implode(', ', $result['writeoffs']).').'
            : '.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('inventory.dormitories.index');
    }

    public function link(Request $request, string $location, DormitoryLocations $links): RedirectResponse
    {
        $target = $this->managedLocation($location);
        $this->attempt(fn () => $links->link($target, $request->string('dormitory_room_id')->value()), 'dormitory-link');

        return $this->done('Ruangan ditautkan ke kamar asrama.');
    }

    public function unlink(string $location, DormitoryLocations $links): RedirectResponse
    {
        $target = $this->managedLocation($location);
        $this->attempt(fn () => $links->unlink($target), "dormitory-unlink-{$target->id}");

        return $this->done('Tautan ke kamar asrama dilepas.');
    }

    /**
     * Barang kamar asrama di Sarpras (tujuan tautan dari halaman kamar asrama & Kamar saya).
     */
    public function room(string $room, DormitoryRoomAssets $reader, AssetDirectory $assets, RoomCards $cards): Response
    {
        $tenantId = $this->tenantId();
        $dmRoom = Str::isUuid($room) ? ($this->facilities->rooms($tenantId, [$room])[$room] ?? null) : null;

        if ($dmRoom === null) {
            abort(404);
        }

        $location = Location::query()->where('dormitory_room_id', $dmRoom['id'])->first();
        $canSarpras = $location instanceof Location
            && ($this->authorization->allows(InventoryAccess::VIEW, $location->organization_id) || in_array($location->id, $assets->picRoomIds(), true));
        $allowed = $canSarpras
            || $this->authorization->allows(DormitoryFacilities::VIEW_PERMISSION, $dmRoom['organization_id'])
            || in_array($dmRoom['id'], $this->facilities->supervisedRoomIds($tenantId, $this->actorId()), true);

        if (! $allowed) {
            abort(404);
        }

        $data = $location instanceof Location ? $reader->forLocation($location) : null;

        return Inertia::render('inventory/dormitories/room', [
            'room' => [
                'id' => $dmRoom['id'],
                'code' => $dmRoom['code'],
                'name' => $dmRoom['name'],
                'dormitory' => $dmRoom['dormitory'],
                'building' => $dmRoom['building'],
                'unified' => $dmRoom['unified'],
            ],
            'location' => $location instanceof Location && $data !== null ? [
                'id' => $location->id,
                'name' => $location->name,
                'path' => $data['path'],
                'pic' => $data['pic'],
                'locationsUrl' => $this->authorization->allows(InventoryAccess::VIEW, $location->organization_id)
                    ? route('inventory.locations.index', ['lembaga' => $location->organization_id, 'lokasi' => $location->id], false)
                    : null,
                'kirUrl' => $cards->allows($tenantId, [$location->id]) ? "/sarpras/laporan/kir/cetak?ruang[]={$location->id}" : null,
            ] : null,
            'assets' => $data['assets'] ?? [],
            'backUrl' => $this->authorization->allows(DormitoryFacilities::VIEW_PERMISSION, $dmRoom['organization_id'])
                ? "/asrama/kamar/{$dmRoom['id']}?tab=inventaris"
                : '/kamar-saya',
        ]);
    }

    /**
     * @return DormitoryRow
     */
    private function managedDormitory(string $id): array
    {
        $dormitory = $this->facilities->dormitory($this->tenantId(), $id);
        $organization = $dormitory === null ? null : Organization::query()->find($dormitory['organization_id']);

        if ($dormitory === null || ! $organization instanceof Organization) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $organization);

        return $dormitory;
    }

    private function managedLocation(string $id): Location
    {
        $location = Str::isUuid($id) ? Location::query()->find($id) : null;

        if (! $location instanceof Location) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $location);

        return $location;
    }
}
