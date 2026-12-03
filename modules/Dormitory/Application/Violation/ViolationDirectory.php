<?php

namespace Modules\Dormitory\Application\Violation;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use Modules\Dormitory\Domain\Violation\ViolationCategory;

/**
 * Bacaan pelanggaran & poin asrama (PRD-010 DM-11): daftar catatan, rekap poin per tahun ajaran, poin santri di Kamar
 * saya, kartu Beranda, calon santri, dan riwayat untuk portal orang tua.
 *
 * @phpstan-import-type SanctionLevel from ViolationCatalog
 *
 * @phpstan-type ViolationRow array{id: string, organization_id: string, room_id: string, name: string, dormitory: string, room: string, type_name: string, category_label: string, points: int, occurred_on: string, academic_year_name: string, note: string|null, recorded_by: string|null, recorded_by_name: string|null, cancelled: bool, cancelled_by_name: string|null, cancel_reason: string|null}
 * @phpstan-type RecapRow array{membership_id: string, name: string, room: string|null, points: int, count: int, sanction: string|null}
 * @phpstan-type Standing array{points: int, sanction: string|null, year: string|null}
 */
final class ViolationDirectory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ViolationCatalog $catalog,
        private readonly ViolationYears $years,
    ) {}

    /**
     * @param  list<string>  $nodes  lembaga pemilik yang boleh dilihat
     * @param  list<string>|null  $roomIds  tambahan kamar (wali kamar)
     * @return array{data: list<ViolationRow>, total: int, page: int, last_page: int}
     */
    public function page(string $tenantId, array $nodes, ?array $roomIds, ?string $organizationId, int $page = 1): array
    {
        $query = DB::table('dm_violations as v')
            ->join('memberships as m', 'm.id', '=', 'v.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'v.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'v.dormitory_id')
            ->leftJoin('memberships as rm', 'rm.id', '=', 'v.recorded_by')
            ->leftJoin('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as cm', 'cm.id', '=', 'v.cancelled_by')
            ->leftJoin('persons as cp', 'cp.id', '=', 'cm.person_id')
            ->where('v.tenant_id', $tenantId)
            ->where(fn (Builder $q) => $q->whereIn('v.organization_id', $nodes)->when($roomIds !== null, fn (Builder $or) => $or->orWhereIn('v.room_id', $roomIds ?? [])))
            ->when($organizationId !== null, fn (Builder $q) => $q->where('v.organization_id', $organizationId))
            ->orderByDesc('v.occurred_on')
            ->orderByDesc('v.id');
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $rows = [];

        foreach ($query->forPage($page, self::PER_PAGE)->get(['v.*', 'p.name', 'r.code as room', 'd.name as dormitory', 'rp.name as recorded_by_name', 'cp.name as cancelled_by_name']) as $row) {
            $rows[] = [
                'id' => (string) $row->id,
                'organization_id' => (string) $row->organization_id,
                'room_id' => (string) $row->room_id,
                'name' => (string) $row->name,
                'dormitory' => (string) $row->dormitory,
                'room' => (string) $row->room,
                'type_name' => (string) $row->type_name,
                'category_label' => ViolationCategory::from((string) $row->category)->label(),
                'points' => (int) $row->points,
                'occurred_on' => (string) $row->occurred_on,
                'academic_year_name' => (string) $row->academic_year_name,
                'note' => $row->note === null ? null : (string) $row->note,
                'recorded_by' => $row->recorded_by === null ? null : (string) $row->recorded_by,
                'recorded_by_name' => $row->recorded_by_name === null ? null : (string) $row->recorded_by_name,
                'cancelled' => $row->cancelled_at !== null,
                'cancelled_by_name' => $row->cancelled_by_name === null ? null : (string) $row->cancelled_by_name,
                'cancel_reason' => $row->cancel_reason === null ? null : (string) $row->cancel_reason,
            ];
        }

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    /**
     * Rekap poin satu lembaga pemilik untuk satu tahun ajaran: santri yang punya poin, poin tertinggi dulu.
     *
     * @param  list<string>|null  $roomIds  batasi ke santri yang dicatat di kamar ini (wali kamar)
     * @return list<RecapRow>
     */
    public function recap(string $tenantId, string $organizationId, string $yearName, ?array $roomIds = null): array
    {
        $levels = $this->catalog->levels($tenantId, $organizationId);
        $rows = DB::table('dm_violations as v')
            ->join('memberships as m', 'm.id', '=', 'v.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('v.tenant_id', $tenantId)
            ->where('v.organization_id', $organizationId)
            ->where('v.academic_year_name', $yearName)
            ->whereNull('v.cancelled_at')
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('v.room_id', $roomIds ?? []))
            ->groupBy('v.membership_id', 'p.name')
            ->orderByRaw('sum(v.points) desc')
            ->orderBy('p.name')
            ->get(['v.membership_id', 'p.name', DB::raw('sum(v.points) as points'), DB::raw('count(*) as total')]);
        $memberIds = [];

        foreach ($rows as $row) {
            $memberIds[] = (string) $row->membership_id;
        }

        $rooms = $this->currentRooms($tenantId, $memberIds);
        $result = [];

        foreach ($rows as $row) {
            $points = (int) $row->points;
            $result[] = [
                'membership_id' => (string) $row->membership_id,
                'name' => (string) $row->name,
                'room' => $rooms[(string) $row->membership_id] ?? null,
                'points' => $points,
                'count' => (int) $row->total,
                'sanction' => ViolationCatalog::sanctionFor($levels, $points)['name'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Poin tahun ajaran berjalan + tanda sanksi untuk santri-santri (Kamar saya), menurut lembaga pemilik asramanya.
     *
     * @param  array<string, string>  $ownerByMember  membership_id => lembaga pemilik asrama
     * @return array<string, Standing>
     */
    public function standings(string $tenantId, array $ownerByMember): array
    {
        $result = [];
        $levels = $this->catalog->levelsMany($tenantId, array_values(array_unique($ownerByMember)));

        foreach (array_unique($ownerByMember) as $owner) {
            $year = $this->years->current($tenantId, $owner);
            $members = array_keys(array_filter($ownerByMember, fn (string $o): bool => $o === $owner));
            $points = $year === null ? [] : DB::table('dm_violations')->where('tenant_id', $tenantId)->where('organization_id', $owner)
                ->where('academic_year_name', $year)->whereNull('cancelled_at')->whereIn('membership_id', $members)
                ->groupBy('membership_id')->selectRaw('membership_id, sum(points) as total')->pluck('total', 'membership_id')->all();

            foreach ($members as $member) {
                $total = (int) ($points[$member] ?? 0);
                $result[(string) $member] = [
                    'points' => $total,
                    'sanction' => ViolationCatalog::sanctionFor($levels[$owner] ?? [], $total)['name'] ?? null,
                    'year' => $year,
                ];
            }
        }

        return $result;
    }

    /**
     * Jumlah santri yang mencapai batas sanksi terendah di tahun ajaran berjalan (kartu Beranda).
     *
     * @param  list<string>  $organizationIds  lembaga pemilik
     */
    public function reachedCount(string $tenantId, array $organizationIds): int
    {
        $count = 0;
        $levels = $this->catalog->levelsMany($tenantId, $organizationIds);
        $owners = DB::table('dm_violations')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)->distinct()->pluck('organization_id')->all();

        foreach ($owners as $owner) {
            $owner = (string) $owner;
            $lowest = $levels[$owner][0]['min_points'] ?? null;
            $year = $this->years->current($tenantId, $owner);

            if ($lowest === null || $year === null) {
                continue;
            }

            $count += DB::query()->fromSub(
                DB::table('dm_violations')->where('tenant_id', $tenantId)->where('organization_id', $owner)
                    ->where('academic_year_name', $year)->whereNull('cancelled_at')
                    ->groupBy('membership_id')->havingRaw('sum(points) >= ?', [$lowest])->select('membership_id'),
                'reached',
            )->count();
        }

        return $count;
    }

    /**
     * Santri Aktif untuk pop-up Catat pelanggaran (maks. 20), dicari menurut nama.
     *
     * @param  list<string>|null  $nodes
     * @param  list<string>|null  $roomIds
     * @return list<array{placement_id: string, organization_id: string, name: string, room: string, dormitory: string}>
     */
    public function candidates(string $tenantId, ?array $nodes, ?array $roomIds, string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        $result = [];

        foreach (DB::table('dm_placements as pl')
            ->join('memberships as m', 'm.id', '=', 'pl.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pl.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pl.dormitory_id')
            ->where('pl.tenant_id', $tenantId)
            ->where('pl.status', PlacementStatus::Active->value)
            ->where('pl.category', PlacementCategory::Resident->value)
            ->when($nodes !== null, fn (Builder $q) => $q->whereIn('pl.organization_id', $nodes ?? []))
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('pl.room_id', $roomIds ?? []))
            ->where('p.name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('p.name')
            ->limit(20)
            ->get(['pl.id', 'pl.organization_id', 'p.name', 'r.code as room', 'd.name as dormitory']) as $row) {
            $result[] = [
                'placement_id' => (string) $row->id,
                'organization_id' => (string) $row->organization_id,
                'name' => (string) $row->name,
                'room' => (string) $row->room,
                'dormitory' => (string) $row->dormitory,
            ];
        }

        return $result;
    }

    /**
     * Pelanggaran anak per tahun ajaran untuk portal orang tua (OD-DA-15): tanpa kronologi & nama pencatat; catatan
     * batal tidak ditampilkan.
     *
     * @return list<array{year: string, organization: string, points: int, sanction: string|null, items: list<array{id: string, occurred_on: string, type_name: string, category_label: string, points: int}>}>
     */
    public function forChild(string $tenantId, string $membershipId): array
    {
        $rows = DB::table('dm_violations as v')
            ->join('organizations as o', 'o.id', '=', 'v.organization_id')
            ->where('v.tenant_id', $tenantId)
            ->where('v.membership_id', $membershipId)
            ->whereNull('v.cancelled_at')
            ->orderByDesc('v.occurred_on')
            ->orderByDesc('v.id')
            ->get(['v.id', 'v.organization_id', 'o.name as organization', 'v.academic_year_name', 'v.occurred_on', 'v.type_name', 'v.category', 'v.points']);
        $owners = [];

        foreach ($rows as $row) {
            $owners[(string) $row->organization_id] = true;
        }

        $levels = $this->catalog->levelsMany($tenantId, array_keys($owners));
        $groups = [];

        foreach ($rows as $row) {
            $key = $row->organization_id.'|'.$row->academic_year_name;
            $groups[$key] ??= ['org' => (string) $row->organization_id, 'year' => (string) $row->academic_year_name, 'organization' => (string) $row->organization, 'points' => 0, 'items' => []];
            $groups[$key]['points'] += (int) $row->points;
            $groups[$key]['items'][] = [
                'id' => (string) $row->id,
                'occurred_on' => (string) $row->occurred_on,
                'type_name' => (string) $row->type_name,
                'category_label' => ViolationCategory::from((string) $row->category)->label(),
                'points' => (int) $row->points,
            ];
        }

        $result = [];

        foreach ($groups as $group) {
            $result[] = [
                'year' => $group['year'],
                'organization' => $group['organization'],
                'points' => $group['points'],
                'sanction' => ViolationCatalog::sanctionFor($levels[$group['org']] ?? [], $group['points'])['name'] ?? null,
                'items' => $group['items'],
            ];
        }

        return $result;
    }

    /**
     * Kode kamar Aktif sekarang per santri.
     *
     * @param  list<string>  $membershipIds
     * @return array<string, string>
     */
    private function currentRooms(string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('dm_placements as pl')->join('dm_rooms as r', 'r.id', '=', 'pl.room_id')
            ->where('pl.tenant_id', $tenantId)->where('pl.status', PlacementStatus::Active->value)->whereIn('pl.membership_id', $membershipIds)
            ->get(['pl.membership_id', 'r.code']) as $row) {
            $result[(string) $row->membership_id] = (string) $row->code;
        }

        return $result;
    }
}
