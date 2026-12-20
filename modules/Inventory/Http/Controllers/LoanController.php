<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\ActiveStudents;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Loan\LendAssets;
use Modules\Inventory\Application\Loan\LoanDirectory;
use Modules\Inventory\Application\Loan\LoanRequests;
use Modules\Inventory\Application\Loan\ReturnLoanItems;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Loan\BorrowerKind;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Loan\LoanStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Modules\Inventory\Http\Controllers\Concerns\OffersManagedOwners;

/**
 * Sarpras → Peminjaman (PRD-013 §9, IV-5a): daftar (izin lihat), catat langsung & terima kembali (izin kelola di
 * lembaga pemilik). IV-5b: pengajuan PIC (ajukan, serahkan, tolak, batalkan), tab Pengajuan.
 */
final class LoanController
{
    use HandlesInventoryActions;
    use OffersManagedOwners;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly LoanDirectory $directory,
        private readonly AssetDirectory $assets,
    ) {}

    public function index(Request $request, OrganizationTree $tree): Response
    {
        if (! $this->directory->canBrowse()) {
            abort(403);
        }

        $tab = in_array($request->query('tab'), LoanDirectory::TABS, true) ? (string) $request->query('tab') : 'dipinjam';
        $lembaga = $request->query('lembaga');
        $filters = [
            'tab' => $tab,
            'q' => mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100),
            'lembaga' => is_string($lembaga) && Str::isUuid($lembaga) ? $lembaga : null,
        ];
        $result = $this->directory->list($this->tenantId(), $filters, (int) $request->query('page', '1'), $this->actorId());

        return Inertia::render('inventory/loans/index', [
            'filters' => $filters,
            'loans' => $result['rows'],
            'page' => $result['page'],
            'organizations' => $this->viewableOrganizations(),
            'canManage' => $this->ownerOptions($tree) !== [],
            // Lencana tab Pengajuan (IV-5b): pengajuan Diajukan di lembaga yang dikelola.
            'pendingRequests' => $this->directory->requestedCount($this->tenantId(), $this->authorization->visibleNodeIds(InventoryAccess::MANAGE)),
            'isPic' => $this->assets->picRoomIds() !== [],
        ]);
    }

    public function create(Request $request, OrganizationTree $tree): Response
    {
        $owners = array_map(fn (array $owner): array => ['value' => $owner['value'], 'label' => $owner['label']], $this->ownerOptions($tree));

        if ($owners === []) {
            abort(403);
        }

        // Dari daftar/detail aset: ?aset[]=… (barang yang bisa dipinjam di lembaga pemilik aset pertama).
        $requested = array_values(array_filter((array) $request->query('aset', []), fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));
        $preselected = [];
        $owner = null;

        if ($requested !== []) {
            $first = Asset::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenantId())->whereIn('id', $requested)->orderBy('code')->first();

            if ($first instanceof Asset && in_array($first->organization_id, array_column($owners, 'value'), true)) {
                $owner = $first->organization_id;
                $preselected = $this->directory->lendable($this->tenantId(), $owner, '', array_slice($requested, 0, LendAssets::MAX_ITEMS));
            }
        }

        return Inertia::render('inventory/loans/create', [
            'mode' => 'lend',
            'owners' => $owners,
            'owner' => $owner,
            'preselected' => $preselected,
            'skipped' => count($requested) - count($preselected),
            'today' => BusinessClock::todayString(),
            'backdateDays' => LendAssets::BACKDATE_DAYS,
            'maxDays' => LendAssets::MAX_DAYS,
            'maxItems' => LendAssets::MAX_ITEMS,
        ]);
    }

    public function store(Request $request, LendAssets $lend): RedirectResponse
    {
        $organizationId = $request->input('organization_id');

        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            return back()->withErrors(['organization_id' => 'Pilih lembaga yang Anda kelola.'], 'loan')->withInput();
        }

        $items = $request->input('items');
        $loan = $this->attempt(fn (): Loan => $lend->handle(
            $this->tenantId(),
            $organizationId,
            $request->input('borrower_kind'),
            $request->input('borrower_id'),
            $request->input('responsible_id'),
            $request->input('purpose'),
            $request->input('loaned_on'),
            $request->input('due_on'),
            is_array($items) ? $items : [],
            $this->actorId(),
        ), 'loan');

        return redirect()->route('inventory.loans.show', $loan->id)->with('success', 'Peminjaman dicatat; barang berstatus Dipinjam.');
    }

    /**
     * Form Ajukan pinjam untuk PIC ruangan (IV-5b, OD-IV-26): hanya barang di ruangan yang di-PIC-i.
     */
    public function requestForm(Request $request): Response
    {
        $rooms = $this->assets->picRoomIds();

        if ($rooms === []) {
            abort(403);
        }

        $requested = array_values(array_filter((array) $request->query('aset', []), fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));
        $preselected = $requested === [] ? [] : $this->directory->lendable($this->tenantId(), null, '', array_slice($requested, 0, LendAssets::MAX_ITEMS), rooms: $rooms);

        return Inertia::render('inventory/loans/create', [
            'mode' => 'request',
            'owners' => [],
            'owner' => $preselected[0]['organization_id'] ?? null,
            'preselected' => $preselected,
            'skipped' => count($requested) - count($preselected),
            'today' => BusinessClock::todayString(),
            'backdateDays' => 0,
            'maxDays' => LendAssets::MAX_DAYS,
            'maxItems' => LendAssets::MAX_ITEMS,
        ]);
    }

    public function storeRequest(Request $request, LendAssets $lend): RedirectResponse
    {
        if ($this->assets->picRoomIds() === []) {
            abort(403);
        }

        $items = $request->input('items');
        $loan = $this->attempt(fn (): Loan => $lend->request(
            $this->tenantId(),
            $request->input('borrower_kind'),
            $request->input('borrower_id'),
            $request->input('responsible_id'),
            $request->input('purpose'),
            $request->input('due_on'),
            is_array($items) ? $items : [],
            $this->actorId(),
        ), 'loan');

        return redirect()->route('inventory.loans.show', $loan->id)->with('success', 'Pengajuan peminjaman dikirim ke petugas sarpras.');
    }

    public function show(string $loan): Response
    {
        $target = $this->find($loan);

        if (! $this->directory->canView($target, $this->actorId())) {
            abort(404);
        }

        return Inertia::render('inventory/loans/show', $this->directory->show($target) + [
            'canManage' => $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            'canCancel' => $target->status === LoanStatus::Requested && $target->requested_by === $this->actorId(),
            'today' => BusinessClock::todayString(),
            'maxDays' => LendAssets::MAX_DAYS,
        ]);
    }

    public function handOver(Request $request, string $loan, LendAssets $lend): RedirectResponse
    {
        $target = $this->find($loan);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): Loan => $lend->handOver($target, $request->input('due_on'), $this->actorId()), 'handover');

        return $this->done('Pengajuan diserahkan; barang berstatus Dipinjam.');
    }

    public function reject(Request $request, string $loan, LoanRequests $requests): RedirectResponse
    {
        $target = $this->find($loan);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): Loan => $requests->reject($target, $request->input('reason'), $this->actorId()), 'reject');

        return $this->done('Pengajuan peminjaman ditolak.');
    }

    public function cancel(string $loan, LoanRequests $requests): RedirectResponse
    {
        $target = $this->find($loan);

        if (! $this->directory->canView($target, $this->actorId())) {
            abort(404);
        }

        $this->attempt(fn (): Loan => $requests->cancel($target, $this->actorId()), 'cancel');

        return $this->done('Pengajuan peminjaman dibatalkan.');
    }

    public function returnItems(Request $request, string $loan, ReturnLoanItems $return): RedirectResponse
    {
        $target = $this->find($loan);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $returns = $request->input('returns');

        $count = $this->attempt(fn (): int => $return->handle($target, is_array($returns) ? $returns : [], $request->input('returned_on'), $this->actorId()), 'return');

        return $this->done("{$count} buah barang dikembalikan.");
    }

    /**
     * Calon peminjam / penanggung jawab: pegawai aktif (nama) atau siswa/santri aktif (nama, NISN, nomor induk).
     */
    public function borrowers(Request $request, LocationDirectory $locations, ActiveStudents $students): JsonResponse
    {
        if ($this->authorization->visibleNodeIds(InventoryAccess::MANAGE) === [] && $this->assets->picRoomIds() === []) {
            abort(403);
        }

        $query = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        if (mb_strlen($query) < 2) {
            return response()->json(['candidates' => []]);
        }

        if ($request->query('jenis') !== BorrowerKind::Student->value) {
            return response()->json(['candidates' => array_map(fn (array $row): array => ['membership_id' => $row['membership_id'], 'name' => $row['name'], 'detail' => 'Pegawai'], $locations->candidates($this->tenantId(), $query))]);
        }

        $organizations = array_values(array_map('strval', DB::table('organizations')->where('tenant_id', $this->tenantId())->pluck('id')->all()));

        return response()->json(['candidates' => array_map(fn (array $row): array => [
            'membership_id' => $row['membership_id'],
            'name' => $row['name'],
            // Lembaga & kelas berjalan untuk membedakan nama yang sama; tanpa data pribadi lain.
            'detail' => implode(', ', array_map(fn (array $enrollment): string => $enrollment['class'] === null ? $enrollment['organization'] : "{$enrollment['organization']} · {$enrollment['class']}", $row['enrollments'])),
        ], $students->search($this->tenantId(), $organizations, $query, 20))]);
    }

    /**
     * Barang yang bisa dipinjam dari satu lembaga (cari kode/nama).
     */
    public function assets(Request $request): JsonResponse
    {
        $query = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        // PIC (IV-5b): barang di ruangan yang di-PIC-i, lembaga apa pun (satu lembaga per pengajuan dicek server).
        if ($request->query('mode') === 'pic') {
            $rooms = $this->assets->picRoomIds();

            if ($rooms === []) {
                abort(403);
            }

            return response()->json(['assets' => $this->directory->lendable($this->tenantId(), null, $query, rooms: $rooms)]);
        }

        $organizationId = $request->query('lembaga');

        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(403);
        }

        return response()->json(['assets' => $this->directory->lendable($this->tenantId(), $organizationId, $query)]);
    }

    private function find(string $id): Loan
    {
        $loan = Str::isUuid($id) ? Loan::query()->find($id) : null;

        if (! $loan instanceof Loan) {
            abort(404);
        }

        return $loan;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function viewableOrganizations(): array
    {
        $ids = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $result = [];

        foreach (DB::table('inv_loans as l')->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->where('l.tenant_id', $this->tenantId())->whereIn('l.organization_id', $ids)
            ->distinct()->orderBy('o.name')->get(['o.id', 'o.name']) as $row) {
            $result[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $result;
    }
}
