<?php

namespace Modules\Dormitory\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Application\Visit\ManageVisits;
use Modules\Dormitory\Application\Visit\VisitDirectory;
use Modules\Dormitory\Application\Visit\VisitSchedules;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Visit\Visit;
use Modules\Dormitory\Domain\Visit\VisitRelation;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Kunjungan wali santri (PRD-010 DM-10).
 *
 * - Halaman Kunjungan: pemilik `dormitory.visits.manage` atau `dormitory.residents.view` di lembaga pemilik asrama,
 *   atau wali kamar (kunjungan kamarnya saja).
 * - Mencatat Datang/Pulang: pemilik `dormitory.visits.manage` atau wali kamar aktif kamar santri itu (OD-DA-10).
 * - Jadwal kunjungan per asrama: `dormitory.facilities.manage` (tab Pengaturan detail asrama).
 * - Di luar cakupan → 404; terlihat tanpa hak aksi → 403.
 */
final class VisitController
{
    use HandlesFacilityActions;

    private const TABS = ['berlangsung', 'riwayat'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupervisorDirectory $supervisors,
        private readonly ManageVisits $visits,
        private readonly VisitDirectory $directory,
        private readonly VisitSchedules $schedules,
    ) {}

    public function index(Request $request): Response
    {
        $nodes = $this->viewNodes();
        $rooms = $this->supervisedRooms();

        if ($nodes === [] && $rooms === []) {
            abort(403);
        }

        $tenantId = $this->tenantId();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'berlangsung';
        $dormitories = DB::table('dm_dormitories')->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->whereIn('organization_id', $nodes)->orWhereIn('id', DB::table('dm_rooms')->whereIn('id', $rooms)->select('dormitory_id')))
            ->orderBy('name')->get(['id', 'name']);
        $dormitoryId = $dormitories->firstWhere('id', $request->query('asrama'))?->id;
        $dormitoryIds = [];

        foreach ($dormitories as $row) {
            $dormitoryIds[] = (string) $row->id;
        }

        $page = $this->directory->page($tenantId, $nodes, $tab, $dormitoryId === null ? null : (string) $dormitoryId, max(1, $request->integer('halaman', 1)), $rooms);
        $rows = [];

        foreach ($page['data'] as $row) {
            $rows[] = $row + ['can_end' => $row['left_at'] === null && $this->canHandle($row['organization_id'], $row['room_id'], $rooms)];
        }

        return Inertia::render('dormitory/visits', [
            'tab' => $tab,
            'dormitories' => $dormitories->map(fn ($d): array => ['value' => (string) $d->id, 'label' => (string) $d->name])->values()->all(),
            'dormitory' => $dormitoryId === null ? null : (string) $dormitoryId,
            'visits' => array_merge($page, ['data' => $rows]),
            'canRecord' => $this->authorization->visibleNodeIds(DormitoryAccess::VISITS_MANAGE) !== [] || $rooms !== [],
            'schedules' => (object) ($schedules = $this->schedules->many($tenantId, $dormitoryIds)),
            'scheduleOpen' => (object) $this->schedules->openStates($tenantId, $schedules, $dormitoryIds, CarbonImmutable::now()),
            'options' => self::options(),
        ]);
    }

    /**
     * Calon santri + orang tua/wali tercatat untuk pop-up Catat kunjungan (JSON, min. 2 huruf).
     */
    public function candidates(Request $request): JsonResponse
    {
        $nodes = $this->authorization->visibleNodeIds(DormitoryAccess::VISITS_MANAGE);
        $rooms = $this->supervisedRooms();

        if ($nodes === [] && $rooms === []) {
            abort(403);
        }

        return response()->json($this->directory->candidates(
            $this->tenantId(),
            $nodes === [] ? null : $nodes,
            $nodes === [] ? $rooms : null,
            (string) $request->string('q'),
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $placement = Str::isUuid((string) $request->input('placement_id'))
            ? Placement::query()->find($request->input('placement_id'))
            : null;

        if (! $placement instanceof Placement) {
            throw ValidationException::withMessages(['placement_id' => 'Pilih santri.']);
        }

        if (! $this->canHandle($placement->organization_id, $placement->room_id, $this->supervisedRooms())) {
            abort($this->sees($placement->organization_id) ? 403 : 404);
        }

        $visit = $this->attempt(fn (): Visit => $this->visits->record($this->tenantId(), $placement->id, [
            'guardian_membership_id' => $request->string('guardian_membership_id')->value(),
            'visitor_name' => $request->string('visitor_name')->value(),
            'visitor_relation' => $request->string('visitor_relation')->value(),
            'visitor_count' => $request->string('visitor_count')->value(),
            'note' => $request->string('note')->value(),
        ], $this->actorId(), CarbonImmutable::now()));

        return $this->done($visit->outside_schedule ? 'Kunjungan dicatat (di luar jadwal kunjungan).' : 'Kunjungan dicatat.');
    }

    public function end(string $visit): RedirectResponse
    {
        $target = Str::isUuid($visit) ? Visit::query()->find($visit) : null;
        $rooms = $this->supervisedRooms();

        if (! $target instanceof Visit || ! ($this->sees($target->organization_id) || in_array($target->room_id, $rooms, true))) {
            abort(404);
        }

        if (! $this->canHandle($target->organization_id, $target->room_id, $rooms)) {
            abort(403);
        }

        $this->attempt(fn () => $this->visits->end($this->tenantId(), $target->id, $this->actorId(), CarbonImmutable::now()));

        return $this->done('Kunjungan selesai dicatat.');
    }

    public function storeSchedule(Request $request, string $dormitory): RedirectResponse
    {
        $target = $this->managedDormitory($dormitory);
        $this->attempt(fn () => $this->schedules->add(
            $this->tenantId(),
            $target->organization_id,
            $target->id,
            $request->string('weekday')->value(),
            $request->string('start')->value(),
            $request->string('end')->value(),
        ));

        return $this->done('Jadwal kunjungan ditambahkan.');
    }

    public function destroySchedule(string $dormitory, string $schedule): RedirectResponse
    {
        $target = $this->managedDormitory($dormitory);
        $this->attempt(fn () => $this->schedules->remove($this->tenantId(), $target->id, $schedule));

        return $this->done('Jadwal kunjungan dihapus.');
    }

    /**
     * @return array{relations: list<array{value: string, label: string}>, days: list<array{value: string, label: string}>, nameMax: int, noteMax: int, countMax: int}
     */
    public static function options(): array
    {
        return [
            'relations' => VisitRelation::options(),
            'days' => VisitSchedules::dayOptions(),
            'nameMax' => ManageVisits::NAME_MAX,
            'noteMax' => ManageVisits::NOTE_MAX,
            'countMax' => ManageVisits::COUNT_MAX,
        ];
    }

    private function managedDormitory(string $id): Dormitory
    {
        $dormitory = Str::isUuid($id) ? Dormitory::query()->find($id) : null;

        if (! $dormitory instanceof Dormitory) {
            abort(404);
        }

        Gate::authorize(DormitoryAccess::FACILITIES_MANAGE, $dormitory);

        return $dormitory;
    }

    /**
     * @return list<string> kamar yang sedang diawasi pengguna (wali kamar pegawai aktif)
     */
    private function supervisedRooms(): array
    {
        return $this->supervisors->roomIdsOf($this->tenantId(), $this->actorId());
    }

    /**
     * @return list<string>
     */
    private function viewNodes(): array
    {
        return array_values(array_unique(array_merge(
            $this->authorization->visibleNodeIds(DormitoryAccess::VISITS_MANAGE),
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_VIEW),
        )));
    }

    private function sees(string $organizationId): bool
    {
        return in_array($organizationId, $this->viewNodes(), true);
    }

    /**
     * @param  list<string>  $rooms
     */
    private function canHandle(string $organizationId, string $roomId, array $rooms): bool
    {
        return $this->authorization->allows(DormitoryAccess::VISITS_MANAGE, $organizationId) || in_array($roomId, $rooms, true);
    }
}
