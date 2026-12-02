<?php

namespace Modules\Dormitory\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Permit\ManagePermits;
use Modules\Dormitory\Application\Permit\PermitDirectory;
use Modules\Dormitory\Application\Permit\PermitLetters;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Domain\Permit\Permit;
use Modules\Dormitory\Domain\Permit\PermitStatus;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Izin keluar/pulang santri (PRD-010 DM-9).
 *
 * - Halaman Perizinan: pemilik izin catat/setujui izin atau lihat penghuni, di lembaga pemilik asrama.
 * - Mencatat, berangkat, kembali, batal: pemilik `dormitory.permits.manage` atau wali kamar aktif kamar santri itu
 *   (dari Kamar saya). Menyetujui/menolak: `dormitory.permits.approve`, bukan pencatatnya.
 * - Izin di luar cakupan → 404; terlihat tanpa hak aksi → 403.
 */
final class PermitController
{
    use HandlesFacilityActions;

    private const TABS = ['menunggu', 'berjalan', 'riwayat'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupervisorDirectory $supervisors,
        private readonly ManagePermits $permits,
        private readonly PermitDirectory $directory,
    ) {}

    public function index(Request $request): Response
    {
        $nodes = $this->viewNodes();

        if ($nodes === []) {
            abort(403);
        }

        $tenantId = $this->tenantId();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'berjalan';
        $dormitories = DB::table('dm_dormitories')->where('tenant_id', $tenantId)->whereIn('organization_id', $nodes)->orderBy('name')->get(['id', 'name']);
        $dormitoryId = $dormitories->firstWhere('id', $request->query('asrama'))?->id;
        $page = $this->directory->page($tenantId, $nodes, $tab, $dormitoryId === null ? null : (string) $dormitoryId, max(1, $request->integer('halaman', 1)));
        $rooms = $this->supervisedRooms();
        $rows = [];

        foreach ($page['data'] as $row) {
            $rows[] = $row + $this->abilities($row['organization_id'], $row['room_id'], $row['status'], $row['requested_by'], $rooms);
        }

        return Inertia::render('dormitory/permits', [
            'tab' => $tab,
            'dormitories' => $dormitories->map(fn ($d): array => ['value' => (string) $d->id, 'label' => (string) $d->name])->values()->all(),
            'dormitory' => $dormitoryId === null ? null : (string) $dormitoryId,
            'permits' => array_merge($page, ['data' => $rows]),
            'counts' => $this->directory->counts($tenantId, $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_APPROVE), $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_MANAGE)),
            'canRequest' => $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_MANAGE) !== [] || $rooms !== [],
            'options' => ['purposeMax' => ManagePermits::PURPOSE_MAX, 'destinationMax' => ManagePermits::DESTINATION_MAX, 'noteMax' => ManagePermits::NOTE_MAX, 'homeMaxDays' => ManagePermits::HOME_MAX_DAYS],
        ]);
    }

    /**
     * Calon santri untuk pop-up Catat izin (JSON, min. 2 huruf).
     */
    public function candidates(Request $request): JsonResponse
    {
        $nodes = $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_MANAGE);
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

        if (! $this->canHandle($placement->organization_id, $placement->room_id)) {
            abort($this->sees($placement->organization_id) ? 403 : 404);
        }

        $this->attempt(fn () => $this->permits->request($this->tenantId(), $placement->id, [
            'kind' => (string) $request->string('kind'),
            'purpose' => $request->string('purpose')->value(),
            'destination' => $request->string('destination')->value(),
            'planned_out' => $request->string('planned_out')->value(),
            'planned_return' => $request->string('planned_return')->value(),
            'pickup_name' => $request->string('pickup_name')->value(),
            'pickup_relation' => $request->string('pickup_relation')->value(),
        ], $this->actorId()));

        return $this->done('Izin dicatat dan menunggu persetujuan Kepala Asrama.');
    }

    public function approve(Request $request, string $permit): RedirectResponse
    {
        $target = $this->find($permit);
        $this->authorizeApprove($target);
        $this->attempt(fn () => $this->permits->approve($this->tenantId(), $target->id, $this->actorId(), $request->string('note')->value()));

        return $this->done('Izin disetujui.');
    }

    public function reject(Request $request, string $permit): RedirectResponse
    {
        $target = $this->find($permit);
        $this->authorizeApprove($target);
        $this->attempt(fn () => $this->permits->reject($this->tenantId(), $target->id, $this->actorId(), $request->string('note')->value()));

        return $this->done('Izin ditolak.');
    }

    public function cancel(string $permit): RedirectResponse
    {
        $target = $this->find($permit);
        $this->authorizeHandle($target);
        $this->attempt(fn () => $this->permits->cancel($this->tenantId(), $target->id, $this->actorId()));

        return $this->done('Izin dibatalkan.');
    }

    public function depart(string $permit): RedirectResponse
    {
        $target = $this->find($permit);
        $this->authorizeHandle($target);
        $this->attempt(fn () => $this->permits->depart($this->tenantId(), $target->id, $this->actorId(), CarbonImmutable::now()));

        return $this->done('Keberangkatan dicatat.');
    }

    public function returned(string $permit): RedirectResponse
    {
        $target = $this->find($permit);
        $this->authorizeHandle($target);
        $this->attempt(fn () => $this->permits->markReturned($this->tenantId(), $target->id, $this->actorId(), CarbonImmutable::now()));

        return $this->done('Kepulangan ke asrama dicatat.');
    }

    /**
     * Halaman cetak surat izin ber-QR (DM-9b): siapa pun yang boleh melihat izin itu; hanya izin yang sudah disetujui
     * (lainnya 404).
     */
    public function letter(string $permit, PermitLetters $letters): Response
    {
        $target = $this->find($permit);
        $letter = $letters->find($this->tenantId(), $target->id);

        if ($letter === null) {
            abort(404);
        }

        return Inertia::render('print/permit-letter', [
            'letter' => $letter,
            'backUrl' => $this->sees($target->organization_id) ? '/asrama/izin' : '/kamar-saya',
            'backLabel' => $this->sees($target->organization_id) ? 'Kembali ke Perizinan' : 'Kembali ke Kamar saya',
        ]);
    }

    /**
     * Hak aksi per baris untuk halaman.
     *
     * @param  list<string>  $rooms  kamar yang diawasi pengguna
     * @return array{can_approve: bool, can_cancel: bool, can_depart: bool, can_return: bool}
     */
    public function abilities(string $organizationId, string $roomId, string $status, ?string $requestedBy, array $rooms): array
    {
        $handle = $this->authorization->allows(DormitoryAccess::PERMITS_MANAGE, $organizationId) || in_array($roomId, $rooms, true);
        $approve = $this->authorization->allows(DormitoryAccess::PERMITS_APPROVE, $organizationId);

        return [
            'can_approve' => $status === PermitStatus::Pending->value && $approve && $requestedBy !== $this->actorId(),
            'can_cancel' => in_array($status, [PermitStatus::Pending->value, PermitStatus::Approved->value], true) && $handle,
            'can_depart' => $status === PermitStatus::Approved->value && $handle,
            'can_return' => $status === PermitStatus::Out->value && $handle,
        ];
    }

    /**
     * @return list<string> kamar yang sedang diawasi pengguna (wali kamar pegawai aktif)
     */
    public function supervisedRooms(): array
    {
        return $this->supervisors->roomIdsOf($this->tenantId(), $this->actorId());
    }

    /**
     * @return list<string>
     */
    private function viewNodes(): array
    {
        return array_values(array_unique(array_merge(
            $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_MANAGE),
            $this->authorization->visibleNodeIds(DormitoryAccess::PERMITS_APPROVE),
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_VIEW),
        )));
    }

    private function find(string $id): Permit
    {
        $permit = Str::isUuid($id) ? Permit::query()->find($id) : null;

        if (! $permit instanceof Permit || ! ($this->sees($permit->organization_id) || in_array($permit->room_id, $this->supervisedRooms(), true))) {
            abort(404);
        }

        return $permit;
    }

    private function sees(string $organizationId): bool
    {
        return in_array($organizationId, $this->viewNodes(), true);
    }

    private function canHandle(string $organizationId, string $roomId): bool
    {
        return $this->authorization->allows(DormitoryAccess::PERMITS_MANAGE, $organizationId) || in_array($roomId, $this->supervisedRooms(), true);
    }

    private function authorizeHandle(Permit $permit): void
    {
        if (! $this->canHandle($permit->organization_id, $permit->room_id)) {
            abort(403);
        }
    }

    private function authorizeApprove(Permit $permit): void
    {
        if (! $this->authorization->allows(DormitoryAccess::PERMITS_APPROVE, $permit->organization_id)) {
            abort(403);
        }
    }
}
