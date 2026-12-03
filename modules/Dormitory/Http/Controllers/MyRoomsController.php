<?php

namespace Modules\Dormitory\Http\Controllers;

use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Dormitory\Application\Facility\FacilityDirectory;
use Modules\Dormitory\Application\Mutation\MutationDirectory;
use Modules\Dormitory\Application\Permit\ManagePermits;
use Modules\Dormitory\Application\Permit\PermitDirectory;
use Modules\Dormitory\Application\Placement\PlacementDirectory;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Application\Violation\ViolationCatalog;
use Modules\Dormitory\Application\Violation\ViolationDirectory;
use Modules\Dormitory\Application\Visit\VisitDirectory;
use Modules\Dormitory\Application\Visit\VisitSchedules;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Kamar saya (PRD-008 §17.3, OD-DM-09): kamar yang diawasi pengguna sebagai wali kamar, beserta penghuninya. Hak
 * datang dari penugasan wali kamar aktif (bukan role); pegawai yang sudah tidak aktif tidak mendapat apa pun.
 * Hanya lihat. Halaman Asrama lain tetap butuh permission.
 */
final class MyRoomsController
{
    use HandlesFacilityActions;

    public function index(SupervisorDirectory $supervisors, FacilityDirectory $directory, PlacementDirectory $placements, MutationDirectory $mutations, PermitDirectory $permitDirectory, PermitController $permitAccess, VisitDirectory $visitDirectory, VisitSchedules $visitSchedules, ViolationDirectory $violationDirectory, ViolationCatalog $violationCatalog): Response
    {
        $tenantId = $this->tenantId();
        $roomIds = $supervisors->roomIdsOf($tenantId, $this->actorId());

        if ($roomIds === []) {
            abort(404);
        }

        // Izin terbuka santri kamar ini (PRD-010 DM-9) beserta hak aksi wali kamar.
        $permits = [];

        foreach ($permitDirectory->openByMember($tenantId, $roomIds) as $membershipId => $row) {
            $permits[$membershipId] = $row + $permitAccess->abilities($row['organization_id'], $row['room_id'], $row['status'], $row['requested_by'], $roomIds);
        }

        $rooms = [];
        $residents = [];
        $dormitoryIds = [];

        foreach (Room::query()->whereKey($roomIds)->orderBy('code')->get() as $room) {
            $detail = $directory->room($room);
            $rooms[] = [
                'room' => $detail['room'],
                'capacity' => $detail['capacity'],
                'occupancy' => $detail['occupancy'],
                'over_capacity' => $detail['over_capacity'],
                'holders' => $holders = $placements->holders($tenantId, $room->id),
                'dormitory_id' => $dormitoryIds[] = $room->dormitory_id,
                'organization_id' => $room->organization_id,
                'openMutations' => $mutations->openForPlacements($tenantId, array_map(fn (array $row): string => $row['id'], $holders)),
                'supervisors' => $supervisors->forRoom($tenantId, $room->id),
            ];
        }

        // Lembaga pemilik asrama per santri (katalog & poin pelanggaran, PRD-010 DM-11).
        $ownerByMember = [];

        foreach ($rooms as $room) {
            foreach ($room['holders'] as $holder) {
                $residents[] = $holder['membership_id'];
                $ownerByMember[$holder['membership_id']] = $room['organization_id'];
            }
        }

        return Inertia::render('dormitory/my-rooms', [
            'rooms' => $rooms,
            'permits' => (object) $permits,
            // Kunjungan wali santri (PRD-010 DM-10): kunjungan berlangsung, orang tua/wali tercatat, jadwal asrama.
            'visits' => (object) $visitDirectory->ongoingByMember($tenantId, $roomIds),
            'guardians' => (object) $visitDirectory->guardiansOf($tenantId, $residents),
            'visitSchedules' => (object) ($schedules = $visitSchedules->many($tenantId, $dormitoryIds = array_values(array_unique($dormitoryIds)))),
            'visitScheduleOpen' => (object) $visitSchedules->openStates($tenantId, $schedules, $dormitoryIds, CarbonImmutable::now()),
            'visitOptions' => VisitController::options(),
            // Pelanggaran & poin (PRD-010 DM-11): poin tahun ajaran berjalan per santri, jenis aktif per lembaga pemilik.
            'violationStandings' => (object) $violationDirectory->standings($tenantId, $ownerByMember),
            'violationCatalogs' => (object) $this->catalogs($violationCatalog, $tenantId, array_values(array_unique($ownerByMember))),
            'violationOptions' => ViolationController::options(),
            'permitOptions' => ['purposeMax' => ManagePermits::PURPOSE_MAX, 'destinationMax' => ManagePermits::DESTINATION_MAX, 'noteMax' => ManagePermits::NOTE_MAX, 'homeMaxDays' => ManagePermits::HOME_MAX_DAYS],
        ]);
    }

    /**
     * Jenis pelanggaran aktif per lembaga pemilik asrama.
     *
     * @param  list<string>  $owners
     * @return array<string, list<array{id: string, name: string, category: string, category_label: string, points: int, is_active: bool, used: bool}>>
     */
    private function catalogs(ViolationCatalog $catalog, string $tenantId, array $owners): array
    {
        $result = [];

        foreach ($owners as $owner) {
            $result[$owner] = $catalog->types($tenantId, $owner, true);
        }

        return $result;
    }
}
