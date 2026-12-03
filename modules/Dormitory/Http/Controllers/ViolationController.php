<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Application\Violation\ManageViolations;
use Modules\Dormitory\Application\Violation\ViolationCatalog;
use Modules\Dormitory\Application\Violation\ViolationDirectory;
use Modules\Dormitory\Application\Violation\ViolationYears;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Violation\ViolationCategory;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Pelanggaran & poin asrama (PRD-010 DM-11).
 *
 * - Lihat: pemilik `violations.manage`, `violations.cancel`, atau `residents.view` di lembaga pemilik asrama; wali
 *   kamar melihat catatan & rekap kamarnya.
 * - Catat: `violations.manage` di lembaga pemilik, atau wali kamar aktif kamar santri itu (OD-DA-14).
 * - Batal: `violations.cancel` di lembaga pemilik, bukan pencatatnya.
 * - Katalog & batas sanksi: `facilities.manage` di lembaga pemilik (OD-DA-13).
 * - Di luar cakupan → 404; terlihat tanpa hak aksi → 403.
 */
final class ViolationController
{
    use HandlesFacilityActions;

    private const TABS = ['catatan', 'rekap', 'pengaturan'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupervisorDirectory $supervisors,
        private readonly ManageViolations $violations,
        private readonly ViolationDirectory $directory,
        private readonly ViolationCatalog $catalog,
        private readonly ViolationYears $years,
    ) {}

    public function index(Request $request): Response
    {
        $nodes = $this->viewNodes();
        $rooms = $this->supervisedRooms();

        if ($nodes === [] && $rooms === []) {
            abort(403);
        }

        $tenantId = $this->tenantId();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'catatan';
        $owners = $this->owners($nodes, $rooms);
        $ownerIds = array_column($owners, 'value');
        $selected = in_array($request->query('lembaga'), $ownerIds, true) ? (string) $request->query('lembaga') : null;
        // Rekap & pengaturan selalu untuk satu lembaga pemilik.
        $owner = $selected ?? ($tab === 'catatan' ? null : ($ownerIds[0] ?? null));
        $props = [
            'tab' => $tab,
            'owners' => $owners,
            'owner' => $owner,
            'canRecord' => $this->authorization->visibleNodeIds(DormitoryAccess::VIOLATIONS_MANAGE) !== [] || $rooms !== [],
            'catalogs' => (object) $this->catalogs($ownerIds, $rooms),
            'options' => self::options(),
        ];

        if ($tab === 'catatan') {
            $page = $this->directory->page($tenantId, $nodes, $rooms, $owner, max(1, $request->integer('halaman', 1)));
            $rows = [];

            foreach ($page['data'] as $row) {
                $rows[] = $row + ['can_cancel' => ! $row['cancelled'] && $row['recorded_by'] !== $this->actorId()
                    && $this->authorization->allows(DormitoryAccess::VIOLATIONS_CANCEL, $row['organization_id'])];
            }

            $props['records'] = array_merge($page, ['data' => $rows]);
        } elseif ($owner !== null && $tab === 'rekap') {
            $years = array_column($this->years->forOwner($tenantId, $owner), 'name');
            $year = in_array($request->query('tahun'), $years, true) ? (string) $request->query('tahun') : $this->years->current($tenantId, $owner);
            $props['recap'] = [
                'years' => $years,
                'year' => $year,
                'levels' => $this->catalog->levels($tenantId, $owner),
                'rows' => $year === null ? [] : $this->directory->recap($tenantId, $owner, $year, in_array($owner, $nodes, true) ? null : $rooms),
            ];
        } elseif ($owner !== null) {
            $props['settings'] = [
                'types' => $this->catalog->types($tenantId, $owner),
                'levels' => $this->catalog->levels($tenantId, $owner),
                'canManage' => $this->authorization->allows(DormitoryAccess::FACILITIES_MANAGE, $owner),
            ];
        }

        return Inertia::render('dormitory/violations', $props);
    }

    public function candidates(Request $request): JsonResponse
    {
        $nodes = $this->authorization->visibleNodeIds(DormitoryAccess::VIOLATIONS_MANAGE);
        $rooms = $this->supervisedRooms();

        if ($nodes === [] && $rooms === []) {
            abort(403);
        }

        return response()->json($this->directory->candidates($this->tenantId(), $nodes === [] ? null : $nodes, $nodes === [] ? $rooms : null, (string) $request->string('q')));
    }

    public function store(Request $request): RedirectResponse
    {
        $placement = Str::isUuid((string) $request->input('placement_id')) ? Placement::query()->find($request->input('placement_id')) : null;

        if (! $placement instanceof Placement) {
            throw ValidationException::withMessages(['placement_id' => 'Pilih santri.']);
        }

        if (! $this->authorization->allows(DormitoryAccess::VIOLATIONS_MANAGE, $placement->organization_id) && ! in_array($placement->room_id, $this->supervisedRooms(), true)) {
            abort(in_array($placement->organization_id, $this->viewNodes(), true) ? 403 : 404);
        }

        $this->attempt(fn (): string => $this->violations->record(
            $this->tenantId(),
            $placement->id,
            $request->string('type_id')->value(),
            $request->string('date')->value(),
            $request->string('note')->value(),
            $this->actorId(),
        ));

        return $this->done('Pelanggaran dicatat.');
    }

    public function cancel(Request $request, string $violation): RedirectResponse
    {
        $row = Str::isUuid($violation) ? DB::table('dm_violations')->where('tenant_id', $this->tenantId())->where('id', $violation)->first(['organization_id', 'room_id']) : null;

        if ($row === null || ! (in_array((string) $row->organization_id, $this->viewNodes(), true) || in_array((string) $row->room_id, $this->supervisedRooms(), true))) {
            abort(404);
        }

        if (! $this->authorization->allows(DormitoryAccess::VIOLATIONS_CANCEL, (string) $row->organization_id)) {
            abort(403);
        }

        $this->attempt(fn () => $this->violations->cancel($this->tenantId(), $violation, $request->string('reason')->value(), $this->actorId()));

        return $this->done('Catatan pelanggaran dibatalkan.');
    }

    public function storeType(Request $request, string $organization): RedirectResponse
    {
        $this->managedOwner($organization);
        $this->attempt(fn () => $this->catalog->saveType($this->tenantId(), $organization, null, $request->string('name')->value(), $request->string('category')->value(), $request->string('points')->value()));

        return $this->done('Jenis pelanggaran ditambahkan.');
    }

    public function updateType(Request $request, string $organization, string $type): RedirectResponse
    {
        $this->managedOwner($organization);
        $this->attempt(fn () => $this->catalog->saveType($this->tenantId(), $organization, $type, $request->string('name')->value(), $request->string('category')->value(), $request->string('points')->value(), $request->boolean('is_active')));

        return $this->done('Jenis pelanggaran disimpan.');
    }

    public function samples(string $organization): RedirectResponse
    {
        $this->managedOwner($organization);
        $count = $this->attempt(fn (): int => $this->catalog->fillSamples($this->tenantId(), $organization));

        return $this->done("{$count} contoh jenis pelanggaran ditambahkan. Sesuaikan poinnya dengan aturan asrama.");
    }

    public function storeLevel(Request $request, string $organization): RedirectResponse
    {
        $this->managedOwner($organization);
        $this->attempt(fn () => $this->catalog->addLevel($this->tenantId(), $organization, $request->string('min_points')->value(), $request->string('name')->value()));

        return $this->done('Batas sanksi ditambahkan.');
    }

    public function destroyLevel(string $organization, string $level): RedirectResponse
    {
        $this->managedOwner($organization);
        $this->attempt(fn () => $this->catalog->removeLevel($this->tenantId(), $organization, $level));

        return $this->done('Batas sanksi dihapus.');
    }

    /**
     * @return array{categories: list<array{value: string, label: string}>, noteMax: int, nameMax: int, levelNameMax: int, maxLevels: int, backdateDays: int, today: string}
     */
    public static function options(): array
    {
        return [
            'categories' => ViolationCategory::options(),
            'noteMax' => ManageViolations::NOTE_MAX,
            'nameMax' => ViolationCatalog::NAME_MAX,
            'levelNameMax' => ViolationCatalog::LEVEL_NAME_MAX,
            'maxLevels' => ViolationCatalog::MAX_LEVELS,
            'backdateDays' => ManageViolations::BACKDATE_DAYS,
            'today' => BusinessClock::todayString(),
        ];
    }

    /**
     * Jenis pelanggaran aktif per lembaga pemilik untuk pop-up Catat (hanya lembaga tempat pengguna bisa mencatat).
     *
     * @param  list<string>  $ownerIds
     * @param  list<string>  $rooms
     * @return array<string, list<array{id: string, name: string, category: string, category_label: string, points: int, is_active: bool, used: bool}>>
     */
    public function catalogs(array $ownerIds, array $rooms): array
    {
        $tenantId = $this->tenantId();
        $roomOwners = $rooms === [] ? [] : DB::table('dm_rooms')->whereIn('id', $rooms)->distinct()->pluck('organization_id')->map(fn ($id): string => (string) $id)->all();
        $result = [];

        foreach ($ownerIds as $owner) {
            if ($this->authorization->allows(DormitoryAccess::VIOLATIONS_MANAGE, $owner) || in_array($owner, $roomOwners, true)) {
                $result[$owner] = $this->catalog->types($tenantId, $owner, true);
            }
        }

        return $result;
    }

    /**
     * Lembaga pemilik asrama yang terlihat (dari izin lihat atau kamar yang diawasi).
     *
     * @param  list<string>  $nodes
     * @param  list<string>  $rooms
     * @return list<array{value: string, label: string}>
     */
    private function owners(array $nodes, array $rooms): array
    {
        $options = [];

        foreach (DB::table('organizations as o')
            ->where('o.tenant_id', $this->tenantId())
            ->whereIn('o.id', DB::table('dm_dormitories')->where('tenant_id', $this->tenantId())
                ->where(fn ($q) => $q->whereIn('organization_id', $nodes)->orWhereIn('id', DB::table('dm_rooms')->whereIn('id', $rooms)->select('dormitory_id')))
                ->select('organization_id'))
            ->orderBy('o.name')
            ->get(['o.id', 'o.name']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $options;
    }

    private function managedOwner(string $organization): void
    {
        $owns = Str::isUuid($organization) && DB::table('dm_dormitories')->where('tenant_id', $this->tenantId())->where('organization_id', $organization)->exists();

        if (! $owns || ! in_array($organization, $this->viewNodes(), true)) {
            abort(404);
        }

        if (! $this->authorization->allows(DormitoryAccess::FACILITIES_MANAGE, $organization)) {
            abort(403);
        }
    }

    /**
     * @return list<string>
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
            $this->authorization->visibleNodeIds(DormitoryAccess::VIOLATIONS_MANAGE),
            $this->authorization->visibleNodeIds(DormitoryAccess::VIOLATIONS_CANCEL),
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_VIEW),
            $this->authorization->visibleNodeIds(DormitoryAccess::FACILITIES_MANAGE),
        )));
    }
}
