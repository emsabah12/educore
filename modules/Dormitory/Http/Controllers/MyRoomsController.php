<?php

namespace Modules\Dormitory\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\StudentHealthNotes;
use Modules\Dormitory\Application\Facility\FacilityDirectory;
use Modules\Dormitory\Application\Inventory\InventoryDirectory;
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
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Kamar saya (PRD-008 §17.3, OD-DM-09): kamar yang diawasi pengguna sebagai wali kamar, beserta penghuninya. Hak
 * datang dari penugasan wali kamar aktif (bukan role); pegawai yang sudah tidak aktif tidak mendapat apa pun.
 * Hanya lihat. Halaman Asrama lain tetap butuh permission.
 */
final class MyRoomsController
{
    use HandlesFacilityActions;

    public function index(SupervisorDirectory $supervisors, FacilityDirectory $directory, PlacementDirectory $placements, MutationDirectory $mutations, PermitDirectory $permitDirectory, PermitController $permitAccess, VisitDirectory $visitDirectory, VisitSchedules $visitSchedules, ViolationDirectory $violationDirectory, ViolationCatalog $violationCatalog, InventoryDirectory $inventory, StudentHealthNotes $health): Response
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
        $living = [];

        foreach ($rooms as $room) {
            foreach ($room['holders'] as $holder) {
                $residents[] = $holder['membership_id'];

                if ($holder['status'] === PlacementStatus::Active->value && $holder['category'] === PlacementCategory::Resident->value) {
                    $living[] = $holder['membership_id'];
                }

                $ownerByMember[$holder['membership_id']] = $room['organization_id'];
            }
        }

        return Inertia::render('dormitory/my-rooms', [
            'rooms' => $rooms,
            'permits' => (object) $permits,
            // Alergi & riwayat penyakit santri yang sedang tinggal di kamar ini (PRD-002 §29.3).
            'health' => (object) $health->among($tenantId, $living),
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
            // Inventaris kamar (PRD-010 DM-12): ringkasan per kamar yang diawasi.
            'inventory' => (object) $this->inventoryByRoom($inventory, $tenantId, $roomIds),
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

    /**
     * @param  list<string>  $roomIds
     * @return array<string, array{items: int, units: int, problem_units: int, last_checked_on: string|null, unified: bool}>
     */
    private function inventoryByRoom(InventoryDirectory $inventory, string $tenantId, array $roomIds): array
    {
        $result = [];

        foreach ($inventory->summary($tenantId, [], null, false, $roomIds) as $row) {
            if (! $row['unified']) {
                $result[$row['room_id']] = ['items' => $row['items'], 'units' => $row['units'], 'problem_units' => $row['problem_units'], 'last_checked_on' => $row['last_checked_on'], 'unified' => false];
            }
        }

        // PRD-013 IV-10: kamar di asrama yang sudah disatukan → barangnya dikelola di Sarpras (tampil sebagai tautan).
        foreach (DB::table('dm_rooms as r')->join('dm_dormitories as d', 'd.id', '=', 'r.dormitory_id')
            ->where('r.tenant_id', $tenantId)->whereIn('r.id', $roomIds)->whereNotNull('d.inventory_unified_at')->pluck('r.id') as $roomId) {
            $result[(string) $roomId] = ['items' => 0, 'units' => 0, 'problem_units' => 0, 'last_checked_on' => null, 'unified' => true];
        }

        return $result;
    }
}
