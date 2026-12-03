<?php

namespace Modules\Dormitory\Application\Overflow;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Facility\RoomCapacity;
use Modules\Dormitory\Application\Placement\ResidentEligibility;
use Modules\Dormitory\Application\Placement\RoomOccupancy;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Mutation\EmergencyCategory;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use stdClass;

/**
 * Bacaan kelebihan muatan darurat (PRD-010 DM-13): daftar pengajuan per tab, pilihan kamar & calon santri untuk pop-up
 * Ajukan, dan angka kartu Beranda.
 *
 * @phpstan-type OverflowRow array{id: string, organization_id: string, room_id: string, kind: string, kind_label: string, name: string, room: string, dormitory: string, from_room: string|null, category_label: string, reason: string, until_date: string, status: string, state: string, state_label: string, overdue: bool, requested_by: string|null, requested_by_name: string|null, decided_by_name: string|null, decided_at: string|null, decision_note: string|null, created_at: string}
 * @phpstan-type RoomOption array{id: string, organization_id: string, label: string, gender: string, effective: int, taken: int, overflow: int}
 */
final class OverflowDirectory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ResidentEligibility $eligibility,
    ) {}

    /**
     * @param  list<string>  $nodes  lembaga pemilik kamar tujuan yang boleh dilihat
     * @return array{data: list<OverflowRow>, total: int, page: int, last_page: int}
     */
    public function page(string $tenantId, array $nodes, string $tab, int $page = 1): array
    {
        $query = DB::table('dm_overflow_requests as o')
            ->join('memberships as m', 'm.id', '=', 'o.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'o.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'o.dormitory_id')
            ->leftJoin('dm_placements as fp', 'fp.id', '=', 'o.from_placement_id')
            ->leftJoin('dm_rooms as fr', 'fr.id', '=', 'fp.room_id')
            ->leftJoin('dm_placements as np', 'np.id', '=', 'o.placement_id')
            ->leftJoin('memberships as rm', 'rm.id', '=', 'o.requested_by')
            ->leftJoin('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as dm', 'dm.id', '=', 'o.decided_by')
            ->leftJoin('persons as dp', 'dp.id', '=', 'dm.person_id')
            ->where('o.tenant_id', $tenantId)
            ->whereIn('o.organization_id', $nodes);

        // Berjalan = disetujui, santri masih tinggal & masih tanpa bed/loker.
        $running = fn (Builder $q) => $q->where('o.status', 'DISETUJUI')->where('np.status', PlacementStatus::Active->value)->whereNotNull('np.overflow_until');

        match ($tab) {
            'berjalan' => $query->where($running)->orderBy('o.until_date')->orderBy('o.id'),
            'riwayat' => $query->where(fn (Builder $q) => $q->whereIn('o.status', ['DITOLAK', 'DIBATALKAN'])
                ->orWhere(fn (Builder $q) => $q->where('o.status', 'DISETUJUI')->where(fn (Builder $q) => $q->where('np.status', '<>', PlacementStatus::Active->value)->orWhereNull('np.overflow_until'))))
                ->orderByDesc('o.created_at')->orderByDesc('o.id'),
            default => $query->where('o.status', 'DIAJUKAN')->orderBy('o.created_at')->orderBy('o.id'),
        };

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $today = BusinessClock::todayString();
        $rows = [];

        foreach ($query->forPage($page, self::PER_PAGE)->get([
            'o.*', 'p.name', 'r.code as room', 'd.name as dormitory', 'fr.code as from_room', 'np.status as placement_status',
            'np.overflow_until', 'rp.name as requested_by_name', 'dp.name as decided_by_name',
        ]) as $row) {
            $rows[] = self::row($row, $today);
        }

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    /**
     * Kamar aktif dalam cakupan untuk pop-up Ajukan, dengan hunian & jumlah kelebihan muatan.
     *
     * @param  list<string>  $nodes
     * @return list<RoomOption>
     */
    public function roomOptions(string $tenantId, array $nodes): array
    {
        $rooms = Room::query()->withoutGlobalScope('tenant')
            ->join('dm_buildings as b', 'b.id', '=', 'dm_rooms.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'dm_rooms.dormitory_id')
            ->where('dm_rooms.tenant_id', $tenantId)
            ->whereIn('dm_rooms.organization_id', $nodes)
            ->where('dm_rooms.is_active', true)->where('b.is_active', true)->where('d.is_active', true)
            ->orderBy('d.name')->orderBy('b.code')->orderBy('dm_rooms.code')
            ->get(['dm_rooms.*', 'b.gender as building_gender', 'b.name as building_name', 'd.name as dormitory_name']);
        $roomIds = [];

        foreach ($rooms as $room) {
            $roomIds[] = $room->id;
        }

        $occupancy = RoomOccupancy::forRooms($roomIds);
        $overflow = DB::table('dm_placements')->whereIn('room_id', $roomIds)->whereIn('status', PlacementStatus::holdingValues())
            ->whereNotNull('overflow_until')->groupBy('room_id')->selectRaw('room_id, count(*) as total')->pluck('total', 'room_id')->all();
        $result = [];

        foreach ($rooms as $room) {
            $used = $occupancy[$room->id] ?? RoomOccupancy::empty();
            $gender = (string) $room->getAttribute('building_gender');
            $result[] = [
                'id' => $room->id,
                'organization_id' => $room->organization_id,
                'label' => $room->getAttribute('dormitory_name').' · '.$room->getAttribute('building_name').' · '.$room->code.' ('.($gender === 'L' ? 'putra' : 'putri').')',
                'gender' => $gender,
                'effective' => RoomCapacity::forRoom($room)['effective'],
                'taken' => $used['active'] + $used['planned'],
                'overflow' => (int) ($overflow[$room->id] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Calon santri untuk kamar tujuan: TEMPATKAN = santri layak yang belum tinggal/berencana di asrama; PINDAH =
     * santri Aktif di kamar lain dalam cakupan. Jenis kelamin harus sama dengan gedung kamar tujuan.
     *
     * @param  list<string>  $nodes  lembaga tempat pengguna mengelola penghuni
     * @return list<array{membership_id: string, placement_id: string|null, name: string, detail: string, blocked: string|null}>
     */
    public function candidates(string $tenantId, Room $room, string $kind, string $search, array $nodes): array
    {
        $search = trim($search);
        $gender = (string) DB::table('dm_buildings')->where('id', $room->building_id)->value('gender');
        $owner = (string) DB::table('dm_dormitories')->where('id', $room->dormitory_id)->value('organization_id');

        if ($kind === ManageOverflow::KIND_MOVE) {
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
                ->whereIn('pl.organization_id', $nodes)
                ->where('pl.room_id', '<>', $room->id)
                ->where('p.gender', $gender)
                ->where('p.name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orderBy('p.name')->limit(20)
                ->get(['pl.id', 'pl.membership_id', 'p.name', 'r.code', 'd.name as dormitory']) as $row) {
                $result[] = [
                    'membership_id' => (string) $row->membership_id,
                    'placement_id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'detail' => "Sekarang di {$row->dormitory} · kamar {$row->code}",
                    'blocked' => null,
                ];
            }

            return $result;
        }

        $candidates = $this->eligibility->search($tenantId, $owner, PlacementCategory::Resident, $search);
        $ids = array_column($candidates, 'membership_id');
        $people = $this->eligibility->people($tenantId, $ids);
        $holding = DB::table('dm_placements')->where('tenant_id', $tenantId)->whereIn('membership_id', $ids)
            ->whereIn('status', PlacementStatus::holdingValues())->pluck('status', 'membership_id')->all();
        $result = [];

        foreach ($candidates as $candidate) {
            $person = $people[$candidate['membership_id']] ?? null;
            $result[] = $candidate + [
                'placement_id' => null,
                'blocked' => match (true) {
                    $person === null || $person['gender'] === null => 'Jenis kelamin belum diisi',
                    $person['gender'] !== Gender::from($gender) => $person['gender'] === Gender::Male ? 'Putra' : 'Putri',
                    isset($holding[$candidate['membership_id']]) => $holding[$candidate['membership_id']] === PlacementStatus::Active->value ? 'Sudah tinggal di asrama (pilih jenis Pindah)' : 'Punya rencana penempatan',
                    default => null,
                },
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $nodes
     */
    public function pendingCount(string $tenantId, array $nodes): int
    {
        return $nodes === [] ? 0 : DB::table('dm_overflow_requests')->where('tenant_id', $tenantId)->whereIn('organization_id', $nodes)->where('status', 'DIAJUKAN')->count();
    }

    /**
     * Santri kelebihan muatan darurat yang sudah lewat tanggal batas.
     *
     * @param  list<string>  $nodes
     */
    public function overdueCount(string $tenantId, array $nodes): int
    {
        return $nodes === [] ? 0 : DB::table('dm_placements')->where('tenant_id', $tenantId)->whereIn('organization_id', $nodes)
            ->where('status', PlacementStatus::Active->value)->whereNotNull('overflow_until')
            ->where('overflow_until', '<', BusinessClock::todayString())->count();
    }

    /**
     * @return OverflowRow
     */
    private static function row(stdClass $row, string $today): array
    {
        $status = (string) $row->status;
        $running = $status === 'DISETUJUI' && $row->placement_status === PlacementStatus::Active->value && $row->overflow_until !== null;
        [$state, $label] = match (true) {
            $status === 'DIAJUKAN' => ['MENUNGGU', 'Menunggu persetujuan'],
            $running => ['BERJALAN', 'Berjalan'],
            $status === 'DISETUJUI' => ['SELESAI', 'Selesai (sudah dapat bed/loker atau keluar)'],
            $status === 'DITOLAK' => ['DITOLAK', 'Ditolak'],
            default => ['DIBATALKAN', 'Dibatalkan'],
        };

        return [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'room_id' => (string) $row->room_id,
            'kind' => (string) $row->kind,
            'kind_label' => $row->kind === ManageOverflow::KIND_MOVE ? 'Pindah' : 'Tempatkan',
            'name' => (string) $row->name,
            'room' => (string) $row->room,
            'dormitory' => (string) $row->dormitory,
            'from_room' => $row->from_room === null ? null : (string) $row->from_room,
            'category_label' => EmergencyCategory::from((string) $row->category)->label(),
            'reason' => (string) $row->reason,
            'until_date' => (string) $row->until_date,
            'status' => $status,
            'state' => $state,
            'state_label' => $label,
            'overdue' => $running && (string) $row->until_date < $today,
            'requested_by' => $row->requested_by === null ? null : (string) $row->requested_by,
            'requested_by_name' => $row->requested_by_name === null ? null : (string) $row->requested_by_name,
            'decided_by_name' => $row->decided_by_name === null ? null : (string) $row->decided_by_name,
            'decided_at' => $row->decided_at === null ? null : CarbonImmutable::parse((string) $row->decided_at)->toIso8601String(),
            'decision_note' => $row->decision_note === null ? null : (string) $row->decision_note,
            'created_at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
        ];
    }
}
