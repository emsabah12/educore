<?php

namespace Modules\Dormitory\Application\Facility;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use stdClass;

/**
 * Implementasi kontrak DormitoryFacilities (PRD-013 IV-10 §14.1): bacaan sempit asrama, gedung, kamar, dan kamar yang
 * diwalikan. Tidak membuka penghuni.
 *
 * @phpstan-import-type DormitoryRow from DormitoryFacilities
 * @phpstan-import-type StructureBuilding from DormitoryFacilities
 * @phpstan-import-type RoomRow from DormitoryFacilities
 */
final class DormitoryFacilityReader implements DormitoryFacilities
{
    public function __construct(private readonly SupervisorDirectory $supervisors) {}

    public function dormitoriesOwnedBy(string $tenantId, string $organizationId): array
    {
        $rows = [];

        foreach (DB::table('dm_dormitories')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->orderBy('name')->get() as $row) {
            $rows[] = self::dormitoryRow($row);
        }

        return $rows;
    }

    public function dormitory(string $tenantId, string $dormitoryId): ?array
    {
        $row = Str::isUuid($dormitoryId) ? DB::table('dm_dormitories')->where('tenant_id', $tenantId)->where('id', $dormitoryId)->first() : null;

        return $row === null ? null : self::dormitoryRow($row);
    }

    public function structure(string $tenantId, string $dormitoryId): array
    {
        if (! Str::isUuid($dormitoryId)) {
            return [];
        }

        $rooms = DB::table('dm_rooms')->where('tenant_id', $tenantId)->where('dormitory_id', $dormitoryId)->orderBy('code')->get()->groupBy('building_id');
        $result = [];

        foreach (DB::table('dm_buildings')->where('tenant_id', $tenantId)->where('dormitory_id', $dormitoryId)->orderBy('code')->get() as $building) {
            $list = [];

            foreach ($rooms->get($building->id) ?? [] as $room) {
                $list[] = [
                    'id' => (string) $room->id,
                    'code' => (string) $room->code,
                    'name' => $room->name === null ? null : (string) $room->name,
                    'is_active' => (bool) $room->is_active,
                ];
            }

            $result[] = [
                'id' => (string) $building->id,
                'code' => (string) $building->code,
                'name' => (string) $building->name,
                'is_active' => (bool) $building->is_active,
                'rooms' => $list,
            ];
        }

        return $result;
    }

    public function rooms(string $tenantId, array $roomIds): array
    {
        $ids = array_values(array_filter($roomIds, fn (string $id): bool => Str::isUuid($id)));

        if ($ids === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('dm_rooms as r')
            ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'r.dormitory_id')
            ->where('r.tenant_id', $tenantId)
            ->whereIn('r.id', $ids)
            ->get(['r.id', 'r.organization_id', 'r.dormitory_id', 'd.name as dormitory', 'r.building_id', 'b.name as building', 'r.code', 'r.name', 'r.is_active', 'd.inventory_unified_at']) as $row) {
            $result[(string) $row->id] = [
                'id' => (string) $row->id,
                'organization_id' => (string) $row->organization_id,
                'dormitory_id' => (string) $row->dormitory_id,
                'dormitory' => (string) $row->dormitory,
                'building_id' => (string) $row->building_id,
                'building' => (string) $row->building,
                'code' => (string) $row->code,
                'name' => $row->name === null ? null : (string) $row->name,
                'is_active' => (bool) $row->is_active,
                'unified' => $row->inventory_unified_at !== null,
            ];
        }

        return $result;
    }

    public function supervisedRoomIds(string $tenantId, string $membershipId): array
    {
        return $this->supervisors->roomIdsOf($tenantId, $membershipId);
    }

    /**
     * @return DormitoryRow
     */
    private static function dormitoryRow(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'is_active' => (bool) $row->is_active,
            'unified_at' => $row->inventory_unified_at === null ? null : (string) $row->inventory_unified_at,
        ];
    }
}
