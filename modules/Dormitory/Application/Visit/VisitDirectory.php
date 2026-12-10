<?php

namespace Modules\Dormitory\Application\Visit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\ActiveStudents;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use Modules\Dormitory\Domain\Visit\VisitRelation;
use stdClass;

/**
 * Bacaan kunjungan wali santri (PRD-010 DM-10): daftar per tab, kunjungan berlangsung per santri (Kamar saya), calon
 * santri + orang tua/wali tercatat untuk pop-up, dan riwayat untuk portal orang tua.
 *
 * @phpstan-type VisitRow array{id: string, organization_id: string, dormitory_id: string, dormitory: string, room_id: string, room: string, membership_id: string, name: string, visitor_name: string, relation_label: string, visitor_count: int, arrived_at: string, left_at: string|null, outside_schedule: bool, note: string|null, recorded_by_name: string|null, left_by_name: string|null, stale: bool}
 * @phpstan-type Candidate array{placement_id: string, name: string, room: string, dormitory_id: string, dormitory: string, visiting: bool, guardians: list<array{membership_id: string, name: string, relation: string, relation_label: string}>}
 */
final class VisitDirectory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ActiveStudents $students,
    ) {}

    /**
     * @param  list<string>  $nodes  lembaga pemilik asrama yang boleh dilihat
     * @param  list<string>|null  $roomIds  batasi ke kamar tertentu (wali kamar tanpa izin lihat)
     * @return array{data: list<VisitRow>, total: int, page: int, last_page: int}
     */
    public function page(string $tenantId, array $nodes, string $tab, ?string $dormitoryId, int $page = 1, ?array $roomIds = null): array
    {
        $query = $this->base($tenantId)
            ->where(fn (Builder $q) => $q->whereIn('v.organization_id', $nodes)->when($roomIds !== null, fn (Builder $or) => $or->orWhereIn('v.room_id', $roomIds ?? [])))
            ->when($dormitoryId !== null, fn (Builder $q) => $q->where('v.dormitory_id', $dormitoryId));

        if ($tab === 'riwayat') {
            $query->whereNotNull('v.left_at')->orderByDesc('v.arrived_at')->orderByDesc('v.id');
        } else {
            // Urutan tetap walau jam datangnya sama (mis. dicatat bersamaan): penentu terakhir id.
            $query->whereNull('v.left_at')->orderBy('v.arrived_at')->orderBy('v.id');
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $rows = [];

        foreach ($query->forPage($page, self::PER_PAGE)->get() as $row) {
            $rows[] = $this->row($row);
        }

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    /**
     * Kunjungan berlangsung per santri di kamar-kamar tertentu (Kamar saya).
     *
     * @param  list<string>  $roomIds
     * @return array<string, VisitRow> membership_id => kunjungan
     */
    public function ongoingByMember(string $tenantId, array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        $result = [];

        foreach ($this->base($tenantId)->whereIn('v.room_id', $roomIds)->whereNull('v.left_at')->get() as $row) {
            $result[(string) $row->membership_id] = $this->row($row);
        }

        return $result;
    }

    /**
     * Santri Aktif yang bisa dicatat kunjungannya (maks. 20), dicari menurut nama, beserta orang tua/wali tercatatnya.
     *
     * @param  list<string>|null  $nodes  lembaga pemilik asrama (null = tanpa batas lembaga)
     * @param  list<string>|null  $roomIds  batasi kamar (wali kamar)
     * @return list<Candidate>
     */
    public function candidates(string $tenantId, ?array $nodes, ?array $roomIds, string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        $rows = DB::table('dm_placements as pl')
            ->join('memberships as m', 'm.id', '=', 'pl.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pl.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pl.dormitory_id')
            ->leftJoin('dm_visits as v', fn ($join) => $join->on('v.membership_id', '=', 'pl.membership_id')->whereNull('v.left_at'))
            ->where('pl.tenant_id', $tenantId)
            ->where('pl.status', PlacementStatus::Active->value)
            ->where('pl.category', PlacementCategory::Resident->value)
            ->when($nodes !== null, fn (Builder $q) => $q->whereIn('pl.organization_id', $nodes ?? []))
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('pl.room_id', $roomIds ?? []))
            ->where('p.name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('p.name')
            ->limit(20)
            ->get(['pl.id', 'pl.membership_id', 'p.name', 'r.code as room', 'pl.dormitory_id', 'd.name as dormitory', 'v.id as visit_id']);
        $memberIds = [];

        foreach ($rows as $row) {
            $memberIds[] = (string) $row->membership_id;
        }

        $guardians = $this->students->guardiansOf($tenantId, $memberIds);
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'placement_id' => (string) $row->id,
                'name' => (string) $row->name,
                'room' => (string) $row->room,
                'dormitory_id' => (string) $row->dormitory_id,
                'dormitory' => (string) $row->dormitory,
                'visiting' => $row->visit_id !== null,
                'guardians' => $guardians[(string) $row->membership_id] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Orang tua/wali tercatat untuk santri-santri tertentu (pop-up dari Kamar saya).
     *
     * @param  list<string>  $membershipIds
     * @return array<string, list<array{membership_id: string, name: string, relation: string, relation_label: string}>>
     */
    public function guardiansOf(string $tenantId, array $membershipIds): array
    {
        return $this->students->guardiansOf($tenantId, $membershipIds);
    }

    /**
     * Apakah orang ini pernah tinggal di asrama (penentu tombol Kunjungan di portal orang tua)?
     */
    public function everResident(string $tenantId, string $membershipId): bool
    {
        return DB::table('dm_placements')->where('tenant_id', $tenantId)->where('membership_id', $membershipId)
            ->where('category', PlacementCategory::Resident->value)
            ->whereIn('status', [PlacementStatus::Active->value, PlacementStatus::Ended->value])
            ->exists();
    }

    /**
     * Riwayat kunjungan seorang anak untuk portal orang tua (OD-DA-12): tanpa catatan petugas & nama petugas.
     *
     * @return array{data: list<array{id: string, dormitory: string, visitor_name: string, relation_label: string, visitor_count: int, arrived_at: string, left_at: string|null}>, total: int, page: int, last_page: int}
     */
    public function forChild(string $tenantId, string $membershipId, int $page = 1): array
    {
        $query = DB::table('dm_visits as v')
            ->join('dm_dormitories as d', 'd.id', '=', 'v.dormitory_id')
            ->where('v.tenant_id', $tenantId)
            ->where('v.membership_id', $membershipId)
            ->orderByDesc('v.arrived_at')
            ->orderByDesc('v.id');
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $rows = [];

        foreach ($query->forPage($page, self::PER_PAGE)->get(['v.id', 'd.name as dormitory', 'v.visitor_name', 'v.visitor_relation', 'v.visitor_count', 'v.arrived_at', 'v.left_at']) as $row) {
            $rows[] = [
                'id' => (string) $row->id,
                'dormitory' => (string) $row->dormitory,
                'visitor_name' => (string) $row->visitor_name,
                'relation_label' => VisitRelation::from((string) $row->visitor_relation)->label(),
                'visitor_count' => (int) $row->visitor_count,
                'arrived_at' => self::iso($row->arrived_at),
                'left_at' => $row->left_at === null ? null : self::iso($row->left_at),
            ];
        }

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('dm_visits as v')
            ->join('memberships as m', 'm.id', '=', 'v.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'v.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'v.dormitory_id')
            ->leftJoin('memberships as rm', 'rm.id', '=', 'v.recorded_by')
            ->leftJoin('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as lm', 'lm.id', '=', 'v.left_by')
            ->leftJoin('persons as lp', 'lp.id', '=', 'lm.person_id')
            ->where('v.tenant_id', $tenantId)
            ->select([
                'v.*', 'p.name', 'r.code as room', 'd.name as dormitory',
                'rp.name as recorded_by_name', 'lp.name as left_by_name',
            ]);
    }

    /**
     * @return VisitRow
     */
    private function row(stdClass $row): array
    {
        $arrived = CarbonImmutable::parse((string) $row->arrived_at);

        return [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'dormitory_id' => (string) $row->dormitory_id,
            'dormitory' => (string) $row->dormitory,
            'room_id' => (string) $row->room_id,
            'room' => (string) $row->room,
            'membership_id' => (string) $row->membership_id,
            'name' => (string) $row->name,
            'visitor_name' => (string) $row->visitor_name,
            'relation_label' => VisitRelation::from((string) $row->visitor_relation)->label(),
            'visitor_count' => (int) $row->visitor_count,
            'arrived_at' => $arrived->toIso8601String(),
            'left_at' => $row->left_at === null ? null : self::iso($row->left_at),
            'outside_schedule' => (bool) $row->outside_schedule,
            'note' => $row->note === null ? null : (string) $row->note,
            'recorded_by_name' => $row->recorded_by_name === null ? null : (string) $row->recorded_by_name,
            'left_by_name' => $row->left_by_name === null ? null : (string) $row->left_by_name,
            // Belum dicatat pulang sampai berganti hari (zona waktu yayasan).
            'stale' => $row->left_at === null && $arrived->setTimezone(BusinessClock::timezone())->toDateString() < BusinessClock::today()->toDateString(),
        ];
    }

    private static function iso(mixed $value): string
    {
        return CarbonImmutable::parse((string) $value)->toIso8601String();
    }
}
