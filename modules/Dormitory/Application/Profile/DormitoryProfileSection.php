<?php

namespace Modules\Dormitory\Application\Profile;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Profile\ProfileSections;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Placement\ResidentReview;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use stdClass;

/**
 * Bagian "Asrama" di profil orang (PRD-010 DM-8).
 *
 * - Petugas (detail siswa/pegawai): hanya asrama yang lembaga pemiliknya ada di cakupan `dormitory.residents.view`.
 *   Isi: penempatan Aktif/Direncanakan (asrama, gedung, kamar, bed/loker, tanggal, wali kamar, tanda Perlu ditinjau),
 *   tautan riwayat hunian, dan kamar yang diawasi orang itu sebagai wali kamar (cakupan `dormitory.facilities.view`).
 *   Tidak ada yang terlihat → bagian tidak tampil.
 * - Orang tua (portal): penempatan Aktif/Direncanakan anak — asrama, gedung, kamar, tanggal, nama wali kamar saja
 *   [OWNER 2026-12-01: tanpa kontak]; tanpa bed/loker dan penghuni lain.
 *
 * @phpstan-import-type ProfileSection from ProfileSections
 * @phpstan-import-type ProfileItem from ProfileSections
 */
final class DormitoryProfileSection
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupervisorDirectory $supervisors,
        private readonly ResidentReview $review,
    ) {}

    /**
     * @return ProfileSection|null
     */
    public function __invoke(string $tenantId, string $membershipId, string $viewer): ?array
    {
        return $viewer === ProfileSections::VIEWER_GUARDIAN
            ? $this->forGuardian($tenantId, $membershipId)
            : $this->forStaff($tenantId, $membershipId);
    }

    /**
     * @return ProfileSection|null
     */
    private function forStaff(string $tenantId, string $membershipId): ?array
    {
        $residentScope = $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_VIEW);
        $facilityScope = $this->authorization->visibleNodeIds(DormitoryAccess::FACILITIES_VIEW);
        $holding = $residentScope === [] ? collect() : $this->placements($tenantId, $membershipId, $residentScope);
        $history = $residentScope === [] ? 0 : DB::table('dm_placements')
            ->where('tenant_id', $tenantId)
            ->where('membership_id', $membershipId)
            ->whereIn('organization_id', $residentScope)
            ->where('status', PlacementStatus::Ended->value)
            ->count();

        $flagged = array_flip($this->review->flagged($tenantId, $holding
            ->filter(fn (stdClass $row): bool => $row->category === PlacementCategory::Resident->value)
            ->map(fn (stdClass $row): array => ['id' => (string) $row->id, 'membership_id' => $membershipId, 'organization_id' => (string) $row->organization_id])
            ->values()
            ->all()));
        $items = [];

        foreach ($holding as $row) {
            $badges = [['label' => PlacementStatus::from((string) $row->status)->label(), 'tone' => 'default']];

            if ($row->category === PlacementCategory::Supervisor->value) {
                $badges[] = ['label' => 'Pengawas', 'tone' => 'default'];
            }

            if (isset($flagged[(string) $row->id])) {
                $badges[] = ['label' => 'Perlu ditinjau', 'tone' => 'warning'];
            }

            $rows = [['label' => 'Gedung', 'value' => (string) $row->building_name]];

            if ($row->bed_code !== null) {
                $rows[] = ['label' => 'Bed', 'value' => (string) $row->bed_code];
            }

            if ($row->locker_code !== null) {
                $rows[] = ['label' => 'Loker', 'value' => (string) $row->locker_code];
            }

            $items[] = $this->item($tenantId, $row, $badges, $rows, '/asrama/kamar/'.$row->room_id);
        }

        foreach ($this->supervisedRooms($tenantId, $membershipId, $facilityScope) as $room) {
            $items[] = [
                'title' => "Wali kamar {$room->room_code}",
                'subtitle' => "{$room->dormitory_name} · {$room->building_name}",
                'badges' => [['label' => 'Wali kamar', 'tone' => 'default']],
                'rows' => [['label' => 'Sejak', 'value' => self::date((string) $room->start_on)]],
                'href' => '/asrama/kamar/'.$room->room_id,
            ];
        }

        if ($items === [] && $history === 0) {
            return null;
        }

        return [
            'key' => 'dormitory',
            'title' => 'Asrama',
            'items' => $items,
            'empty' => $items === [] ? 'Tidak sedang tinggal di asrama.' : null,
            'link' => $history > 0 || $holding->isNotEmpty()
                ? ['label' => "Riwayat hunian ({$history} selesai)", 'href' => '/asrama/penghuni/'.$membershipId]
                : null,
        ];
    }

    /**
     * @return ProfileSection|null
     */
    private function forGuardian(string $tenantId, string $membershipId): ?array
    {
        $items = [];

        foreach ($this->placements($tenantId, $membershipId, null) as $row) {
            $badges = $row->status === PlacementStatus::Planned->value ? [['label' => 'Direncanakan', 'tone' => 'default']] : [];
            $items[] = $this->item($tenantId, $row, $badges, [['label' => 'Gedung', 'value' => (string) $row->building_name]], null);
        }

        return $items === [] ? null : ['key' => 'dormitory', 'title' => 'Asrama', 'items' => $items, 'empty' => null, 'link' => null];
    }

    /**
     * @param  list<array{label: string, tone: 'default'|'warning'}>  $badges
     * @param  list<array{label: string, value: string}>  $rows
     * @return ProfileItem
     */
    private function item(string $tenantId, stdClass $row, array $badges, array $rows, ?string $href): array
    {
        $rows[] = $row->status === PlacementStatus::Active->value
            ? ['label' => 'Tinggal sejak', 'value' => self::date((string) $row->check_in_on)]
            : ['label' => 'Rencana masuk', 'value' => $row->planned_on === null ? '–' : self::date((string) $row->planned_on)];
        $supervisors = array_column($this->supervisors->forRoom($tenantId, (string) $row->room_id), 'name');
        $rows[] = ['label' => 'Wali kamar', 'value' => $supervisors === [] ? 'Belum ada' : implode(', ', $supervisors)];

        return [
            'title' => "{$row->dormitory_name} · Kamar {$row->room_code}",
            'subtitle' => null,
            'badges' => $badges,
            'rows' => $rows,
            'href' => $href,
        ];
    }

    /**
     * Penempatan Aktif/Direncanakan (Aktif dulu), opsional dibatasi lembaga pemilik.
     *
     * @param  list<string>|null  $ownerIds
     * @return Collection<int, stdClass>
     */
    private function placements(string $tenantId, string $membershipId, ?array $ownerIds)
    {
        return DB::table('dm_placements as p')
            ->join('dm_rooms as r', 'r.id', '=', 'p.room_id')
            ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'p.dormitory_id')
            ->leftJoin('dm_beds as bed', 'bed.id', '=', 'p.bed_id')
            ->leftJoin('dm_lockers as locker', 'locker.id', '=', 'p.locker_id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.membership_id', $membershipId)
            ->whereIn('p.status', PlacementStatus::holdingValues())
            ->when($ownerIds !== null, fn ($query) => $query->whereIn('p.organization_id', $ownerIds))
            ->orderByRaw("CASE p.status WHEN 'AKTIF' THEN 0 ELSE 1 END")
            ->get([
                'p.id', 'p.organization_id', 'p.room_id', 'p.status', 'p.category', 'p.check_in_on', 'p.planned_on',
                'r.code as room_code', 'b.name as building_name', 'd.name as dormitory_name',
                'bed.code as bed_code', 'locker.code as locker_code',
            ]);
    }

    /**
     * @param  list<string>  $scope
     * @return list<stdClass>
     */
    private function supervisedRooms(string $tenantId, string $membershipId, array $scope): array
    {
        $roomIds = $scope === [] ? [] : $this->supervisors->roomIdsOf($tenantId, $membershipId);

        if ($roomIds === []) {
            return [];
        }

        $rows = DB::table('dm_room_supervisors as s')
            ->join('dm_rooms as r', 'r.id', '=', 's.room_id')
            ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'r.dormitory_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.membership_id', $membershipId)
            ->whereNull('s.end_on')
            ->whereIn('s.room_id', $roomIds)
            ->whereIn('r.organization_id', $scope)
            ->orderBy('d.name')
            ->orderBy('r.code')
            ->get(['s.room_id', 's.start_on', 'r.code as room_code', 'b.name as building_name', 'd.name as dormitory_name']);
        $result = [];

        foreach ($rows as $row) {
            $result[] = $row;
        }

        return $result;
    }

    private static function date(string $date): string
    {
        $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        [$year, $month, $day] = array_map('intval', explode('-', substr($date, 0, 10)));

        return $day.' '.$months[$month - 1].' '.$year;
    }
}
