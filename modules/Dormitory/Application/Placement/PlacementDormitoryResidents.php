<?php

namespace Modules\Dormitory\Application\Placement;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Dormitory\Contracts\DormitoryResidents;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;

/** Implementasi kontrak DormitoryResidents dari data penempatan (PRD-003 §20). */
final class PlacementDormitoryResidents implements DormitoryResidents
{
    public function __construct(private readonly OrganizationTree $tree) {}

    public function residentsDuring(string $tenantId, string $organizationId, array $membershipIds, string $from, string $to): array
    {
        $membershipIds = array_values(array_filter($membershipIds, fn (string $id): bool => Str::isUuid($id)));

        if ($membershipIds === [] || ! Str::isUuid($organizationId)) {
            return [];
        }

        // Asrama boleh dihuni santri lembaga ini bila pemiliknya lembaga itu sendiri atau salah satu induknya.
        $owners = array_values($this->tree->ancestorIds($tenantId, $organizationId));

        if ($owners === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk($membershipIds, 500) as $chunk) {
            foreach (DB::table('dm_placements')
                ->where('tenant_id', $tenantId)
                ->whereIn('organization_id', $owners)
                ->whereIn('membership_id', $chunk)
                ->where('category', PlacementCategory::Resident->value)
                ->whereIn('status', [PlacementStatus::Active->value, PlacementStatus::Ended->value])
                ->where('check_in_on', '<=', $to)
                ->where(fn (Builder $query) => $query->whereNull('check_out_on')->orWhere('check_out_on', '>', $from))
                ->distinct()
                ->pluck('membership_id') as $id) {
                $found[(string) $id] = true;
            }
        }

        return array_values(array_filter($membershipIds, fn (string $id): bool => isset($found[$id])));
    }

    public function placementsOn(string $tenantId, array $membershipIds, string $date): array
    {
        $membershipIds = array_values(array_unique(array_filter($membershipIds, fn (string $id): bool => Str::isUuid($id))));

        if ($membershipIds === [] || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return [];
        }

        $result = [];

        foreach (array_chunk($membershipIds, 500) as $chunk) {
            $rows = DB::table('dm_placements as p')
                ->join('dm_dormitories as d', 'd.id', '=', 'p.dormitory_id')
                ->join('dm_rooms as r', 'r.id', '=', 'p.room_id')
                ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
                ->where('p.tenant_id', $tenantId)
                ->whereIn('p.membership_id', $chunk)
                ->where('p.category', PlacementCategory::Resident->value)
                ->whereIn('p.status', [PlacementStatus::Active->value, PlacementStatus::Ended->value])
                ->where('p.check_in_on', '<=', $date)
                ->where(fn (Builder $query) => $query->whereNull('p.check_out_on')->orWhere('p.check_out_on', '>', $date))
                ->orderBy('p.membership_id')
                ->orderByDesc('p.check_in_on')
                ->get(['p.membership_id', 'd.organization_id', 'd.id as dormitory_id', 'd.name as dormitory_name', 'b.id as building_id', 'b.name as building_name', 'r.id as room_id', 'r.code as room_code', 'r.name as room_name']);

            foreach ($rows as $row) {
                $room = (string) $row->room_code;

                if ($row->room_name !== null && trim((string) $row->room_name) !== '') {
                    $room .= ' — '.trim((string) $row->room_name);
                }

                $result[(string) $row->membership_id][] = [
                    'organization_id' => (string) $row->organization_id,
                    'dormitory_id' => (string) $row->dormitory_id,
                    'dormitory' => (string) $row->dormitory_name,
                    'building_id' => (string) $row->building_id,
                    'building' => (string) $row->building_name,
                    'room_id' => (string) $row->room_id,
                    'room' => $room,
                ];
            }
        }

        return $result;
    }
}
