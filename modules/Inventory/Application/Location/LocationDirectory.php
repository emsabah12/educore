<?php

namespace Modules\Inventory\Application\Location;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\Inventory\Application\Dormitory\RoomCheckDirectory;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomPic;

/**
 * Data tampilan halaman Lokasi & PIC ruangan (PRD-013 §5.2–§5.3): pilihan lembaga pemilik dan isi pohon lokasinya.
 *
 * @phpstan-type PicRow array{id: string, membership_id: string, name: string, start_on: string, end_on: string|null, note: string|null, employee_active: bool}
 * @phpstan-type NodeRow array{id: string, parent_id: string|null, level: string, level_label: string, code: string, name: string, room_type: string|null, room_type_label: string|null, is_active: bool, children: int, pic: PicRow|null, pic_history: list<PicRow>, dormitory_room: array{id: string, label: string, active: bool, unified: bool}|null, dormitory_building: bool, last_check: array{id: string, checked_on: string, checker: string|null, missing_units: int}|null}
 */
final class LocationDirectory
{
    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly DormitoryFacilities $facilities,
        private readonly RoomCheckDirectory $checks,
    ) {}

    /**
     * Lembaga aktif yang boleh dipilih sebagai pemilik pohon (semua node dalam cakupan izin, bukan hanya LEMBAGA).
     *
     * @param  list<string>  $organizationIds
     * @return list<array{value: string, label: string}>
     */
    public function ownerOptions(string $tenantId, array $organizationIds): array
    {
        if ($organizationIds === []) {
            return [];
        }

        $options = [];

        foreach (Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $organizationIds)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get(['id', 'name']) as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    /**
     * Lembaga pertama (urutan pilihan) yang sudah punya lokasi.
     *
     * @param  list<string>  $organizationIds
     */
    public function firstOwnerWithLocations(string $tenantId, array $organizationIds): ?string
    {
        if ($organizationIds === []) {
            return null;
        }

        $owners = array_flip(array_map('strval', DB::table('inv_locations')
            ->where('tenant_id', $tenantId)
            ->whereIn('organization_id', $organizationIds)
            ->distinct()
            ->pluck('organization_id')
            ->all()));

        foreach ($organizationIds as $id) {
            if (isset($owners[$id])) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Semua simpul pohon lokasi milik satu lembaga, urut tingkat lalu kode. Nonaktif ikut bila diminta.
     *
     * @return list<NodeRow>
     */
    public function tree(string $tenantId, string $organizationId, bool $includeInactive): array
    {
        $locations = Location::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get();

        if ($locations->isEmpty()) {
            return [];
        }

        $ids = array_values($locations->map(fn (Location $location): string => $location->id)->all());
        $children = DB::table('inv_locations')
            ->selectRaw('parent_id, count(*) as total')
            ->whereIn('parent_id', $ids)
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->groupBy('parent_id')
            ->pluck('total', 'parent_id')
            ->all();
        $pics = $this->pics($tenantId, $ids);
        // Kamar asrama tertaut (PRD-013 IV-10 §14.2).
        $dmRooms = $this->facilities->rooms($tenantId, array_values(array_filter($locations->map(fn (Location $location): ?string => $location->dormitory_room_id)->all())));
        // Pemeriksaan terakhir ruangan Kamar asrama tertaut (IV-10b §14.4).
        $lastChecks = $this->checks->latest(array_values(array_map('strval', $locations->filter(fn (Location $location): bool => $location->dormitory_room_id !== null)->pluck('id')->all())));
        $rows = [];

        foreach ($locations as $location) {
            $history = $pics[$location->id] ?? [];
            $active = null;

            foreach ($history as $index => $pic) {
                if ($pic['end_on'] === null) {
                    $active = $pic;
                    unset($history[$index]);
                }
            }

            $rows[] = [
                'id' => $location->id,
                'parent_id' => $location->parent_id,
                'level' => $location->level->value,
                'level_label' => $location->level->label(),
                'code' => $location->code,
                'name' => $location->name,
                'room_type' => $location->room_type?->value,
                'room_type_label' => $location->room_type?->label(),
                'is_active' => $location->is_active,
                'children' => (int) ($children[$location->id] ?? 0),
                'pic' => $active,
                'pic_history' => array_values($history),
                'dormitory_room' => $location->dormitory_room_id === null ? null : (isset($dmRooms[$location->dormitory_room_id]) ? [
                    'id' => $location->dormitory_room_id,
                    'label' => "{$dmRooms[$location->dormitory_room_id]['dormitory']} › {$dmRooms[$location->dormitory_room_id]['building']} › {$dmRooms[$location->dormitory_room_id]['code']}",
                    'active' => $dmRooms[$location->dormitory_room_id]['is_active'],
                    'unified' => $dmRooms[$location->dormitory_room_id]['unified'],
                ] : ['id' => $location->dormitory_room_id, 'label' => 'Kamar asrama tidak ditemukan', 'active' => false, 'unified' => false]),
                'dormitory_building' => $location->dormitory_building_id !== null,
                'last_check' => isset($lastChecks[$location->id]) ? [
                    'id' => $lastChecks[$location->id]['id'],
                    'checked_on' => $lastChecks[$location->id]['checked_on'],
                    'checker' => $lastChecks[$location->id]['checker'],
                    'missing_units' => $lastChecks[$location->id]['missing_units'],
                ] : null,
            ];
        }

        return $rows;
    }

    /**
     * Calon PIC: pegawai aktif yayasan yang cocok dengan pencarian nama.
     *
     * @return list<array{membership_id: string, name: string}>
     */
    public function candidates(string $tenantId, string $query): array
    {
        return array_map(
            fn (array $row): array => ['membership_id' => $row['membership_id'], 'name' => $row['name']],
            $this->employees->searchInTenant($tenantId, $query, 20),
        );
    }

    /**
     * Lokasi yang bisa menjadi tujuan Pindahkan untuk `$location` (§5.2 butir 4).
     *
     * @return list<array{value: string, label: string}>
     */
    public function moveTargets(Location $location): array
    {
        if ($location->level === LocationLevel::Building) {
            return [];
        }

        $levels = array_map(fn (LocationLevel $level): string => $level->value, $location->level->allowedParents());
        $all = Location::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $location->tenant_id)
            ->where('organization_id', $location->organization_id)
            ->where('is_active', true)
            ->get(['id', 'parent_id', 'level', 'code', 'name'])
            ->keyBy('id');
        $options = [];

        foreach ($all as $candidate) {
            if (! in_array($candidate->level->value, $levels, true) || $candidate->id === $location->parent_id || $candidate->id === $location->id) {
                continue;
            }

            $parent = $candidate->parent_id === null ? null : $all->get($candidate->parent_id);
            $options[] = ['value' => $candidate->id, 'label' => ($parent instanceof Location ? $parent->name.' › ' : '').$candidate->name];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * Penugasan PIC per lokasi (terbaru dulu), dengan nama dan tanda pegawai masih aktif.
     *
     * @param  list<string>  $locationIds
     * @return array<string, list<PicRow>>
     */
    private function pics(string $tenantId, array $locationIds): array
    {
        $records = RoomPic::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereIn('location_id', $locationIds)
            ->orderByDesc('start_on')
            ->orderByDesc('id')
            ->get();

        if ($records->isEmpty()) {
            return [];
        }

        $memberships = array_values(array_unique($records->pluck('membership_id')->all()));
        $names = DB::table('memberships as m')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('m.tenant_id', $tenantId)
            ->whereIn('m.id', $memberships)
            ->pluck('p.name', 'm.id')
            ->all();
        $active = array_flip($this->employees->activeMembershipIds($tenantId, $memberships));
        $result = [];

        foreach ($records as $pic) {
            $result[$pic->location_id][] = [
                'id' => $pic->id,
                'membership_id' => $pic->membership_id,
                'name' => (string) ($names[$pic->membership_id] ?? '—'),
                'start_on' => self::day($pic->start_on),
                'end_on' => $pic->end_on === null ? null : self::day($pic->end_on),
                'note' => $pic->note,
                'employee_active' => isset($active[$pic->membership_id]),
            ];
        }

        return $result;
    }

    private static function day(CarbonImmutable $date): string
    {
        return $date->toDateString();
    }

    /**
     * Semua ruangan aktif beserta lembaga pemilik pohonnya ("Gedung A › Lantai 2 › Kelas 8A"). Layar menyaring yang
     * bisa menampung barang lembaga tertentu (pemilik pohon = lembaga itu atau induknya); server memeriksa ulang.
     * Dipakai form penerimaan (IV-2a) dan pop-up mutasi (IV-3).
     *
     * @return list<array{value: string, label: string, owner: string, type: string|null}>
     */
    public function roomOptions(string $tenantId): array
    {
        $all = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('is_active', true)
            ->get(['id', 'parent_id', 'organization_id', 'level', 'name', 'room_type'])->keyBy('id');
        $options = [];

        foreach ($all as $location) {
            if ($location->level !== LocationLevel::Room) {
                continue;
            }

            $names = [$location->name];
            $parent = $location->parent_id === null ? null : $all->get($location->parent_id);

            while ($parent instanceof Location) {
                array_unshift($names, $parent->name);
                $parent = $parent->parent_id === null ? null : $all->get($parent->parent_id);
            }

            $options[] = ['value' => $location->id, 'label' => implode(' › ', $names), 'owner' => $location->organization_id, 'type' => $location->room_type?->value];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }
}
