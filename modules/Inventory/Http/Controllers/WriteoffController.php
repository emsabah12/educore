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
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Dormitory\ManageRoomChecks;
use Modules\Inventory\Application\Dormitory\RoomCheckDirectory;
use Modules\Inventory\Application\Writeoff\ManageWriteoffs;
use Modules\Inventory\Application\Writeoff\WriteoffApprovalLimitSetting;
use Modules\Inventory\Application\Writeoff\WriteoffDirectory;
use Modules\Inventory\Application\Writeoff\WriteoffFileStore;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Modules\Inventory\Domain\Writeoff\WriteoffMethod;
use Modules\Inventory\Domain\Writeoff\WriteoffReason;
use Modules\Inventory\Domain\Writeoff\WriteoffStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Sarpras → Penghapusan (PRD-013 §11, IV-7a): daftar, form pengajuan, detail, setujui/tolak (dua tahap), batalkan.
 * Mengajukan: `inventory.items.manage` di lembaga pemilik setiap barang. Memutuskan: `inventory.writeoff.approve`
 * (tahap 1 di lembaga pemilik; tahap 2 tingkat Yayasan). Di luar cakupan 404, tanpa izin 403. IV-7b: lampiran &
 * berita acara cetak.
 */
final class WriteoffController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly WriteoffDirectory $directory,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request): Response
    {
        if (! $this->directory->canBrowse()) {
            abort(403);
        }

        $lembaga = $request->query('lembaga');
        $filters = [
            'tab' => in_array($request->query('tab'), WriteoffDirectory::TABS, true) ? (string) $request->query('tab') : 'menunggu',
            'q' => mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100),
            'lembaga' => is_string($lembaga) && Str::isUuid($lembaga) ? $lembaga : null,
        ];
        $result = $this->directory->list($this->tenantId(), $this->actorId(), $filters, (int) $request->query('page', '1'));

        return Inertia::render('inventory/writeoffs/index', [
            'filters' => $filters,
            'writeoffs' => $result['rows'],
            'page' => $result['page'],
            'decidable' => $result['decidable'],
            'organizations' => $this->viewableOrganizations(),
            'canSubmit' => $this->authorization->visibleNodeIds(InventoryAccess::MANAGE) !== [],
        ]);
    }

    public function create(Request $request, WriteoffApprovalLimitSetting $limits, RoomCheckDirectory $checks): Response
    {
        $managed = array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::MANAGE));

        if ($managed === []) {
            abort(403);
        }

        $ids = array_values(array_filter((array) $request->query('aset'), fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));
        $prefill = null;
        $checkId = $request->query('cek');

        // IV-10b (§14.4): dari hasil cek kamar — barang yang tidak ditemukan, alasan Hilang, jumlah terisi.
        if (is_string($checkId) && Str::isUuid($checkId)) {
            $detail = $checks->detail($this->tenantId(), $checkId);

            if ($detail === null || ! $this->authorization->allows(InventoryAccess::MANAGE, $detail['organization_id'])) {
                abort(404);
            }

            $quantities = [];

            foreach ($detail['items'] as $item) {
                if (array_sum($item['missing']) > 0) {
                    $quantities[$item['asset_id']] = $item['missing'];
                }
            }

            if ($detail['check']['writeoff_id'] === null && $quantities !== []) {
                $ids = array_keys($quantities);
                $prefill = [
                    'roomCheckId' => $checkId,
                    'reason' => 'HILANG',
                    'explanation' => "Tidak ditemukan saat cek barang kamar {$detail['check']['checked_on']}.",
                    'quantities' => $quantities,
                ];
            }
        }

        $assets = array_slice($ids, 0, ManageWriteoffs::MAX_ITEMS);

        foreach ($assets as $id) {
            $asset = Asset::query()->find($id);

            if (! $asset instanceof Asset) {
                abort(404);
            }

            Gate::authorize(InventoryAccess::MANAGE, $asset);
        }

        $limitsByOrg = [];

        foreach ($managed as $organizationId) {
            $limitsByOrg[$organizationId] = $limits->for($this->tenantId(), $organizationId);
        }

        return Inertia::render('inventory/writeoffs/create', [
            'preselected' => $this->directory->preselected($this->tenantId(), $assets),
            'reasons' => WriteoffReason::options(),
            'methods' => WriteoffMethod::options(),
            'limits' => $limitsByOrg,
            'maxItems' => ManageWriteoffs::MAX_ITEMS,
            'maxFiles' => WriteoffFileStore::MAX_FILES,
            'prefill' => $prefill,
        ]);
    }

    /** Calon barang untuk form (lembaga yang dikelola). */
    public function assets(Request $request): JsonResponse
    {
        $managed = array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::MANAGE));

        if ($managed === []) {
            abort(403);
        }

        $query = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        return response()->json(['assets' => $this->directory->candidates($this->tenantId(), $managed, $query)]);
    }

    public function store(Request $request, ManageWriteoffs $manage, ManageRoomChecks $manageChecks): RedirectResponse
    {
        $lines = array_values(array_filter((array) $request->input('items'), 'is_array'));

        foreach ($lines as $line) {
            $id = $line['asset_id'] ?? null;
            $asset = is_string($id) && Str::isUuid($id) ? Asset::query()->find($id) : null;

            if (! $asset instanceof Asset) {
                abort(404);
            }

            Gate::authorize(InventoryAccess::MANAGE, $asset);
        }

        /** @var list<array{asset_id?: mixed, qty_good?: mixed, qty_minor?: mixed, qty_major?: mixed}> $lines */
        $created = $this->attempt(fn (): Writeoff => $manage->submit(
            $this->tenantId(),
            $lines,
            $request->only(['reason', 'explanation', 'method', 'proceeds']),
            $this->actorId(),
            array_values((array) $request->file('files', [])),
        ), 'writeoff');

        // IV-10b: pengajuan dari hasil cek kamar ditautkan ke pemeriksaannya (tombol tidak muncul lagi).
        $checkId = $request->input('room_check_id');

        if (is_string($checkId) && Str::isUuid($checkId)) {
            $manageChecks->attachWriteoff($this->tenantId(), $checkId, $created);
        }

        return redirect()->route('inventory.writeoffs.show', $created->id)->with('success', "Pengajuan {$created->number} terkirim ke penyetuju.");
    }

    public function show(string $writeoff): Response
    {
        $target = $this->find($writeoff);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        return Inertia::render('inventory/writeoffs/show', [
            'writeoff' => $this->directory->show($target, $this->actorId()),
            'canDecide' => $this->directory->canDecide($target, $this->actorId()),
            'canCancel' => $target->status->isOpen() && $target->submitted_by === $this->actorId(),
        ]);
    }

    /** Lampiran: hanya bagi yang boleh melihat pengajuan (izin lihat / setujui di lembaga pemilik). */
    public function file(string $writeoff, string $file, WriteoffFileStore $files): HttpResponse
    {
        $target = $this->find($writeoff);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        $row = Str::isUuid($file) ? $this->directory->file($target->id, $file) : null;
        $response = $row === null ? null : $files->response($row->path, $row->mime, $row->name);

        return $response ?? abort(404);
    }

    /**
     * Berita acara penghapusan (OD-IV-36, IV-7b): halaman cetak A4, hanya untuk pengajuan Disetujui. Disimpan PDF lewat
     * dialog cetak browser.
     */
    public function report(string $writeoff): Response
    {
        $target = $this->find($writeoff);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        if ($target->status !== WriteoffStatus::Approved) {
            abort(404);
        }

        return Inertia::render('print/writeoff-report', [
            'tenant' => (string) DB::table('tenants')->where('id', $target->tenant_id)->value('name'),
            'writeoff' => $this->directory->show($target, $this->actorId()),
            'backUrl' => "/sarpras/penghapusan/{$target->id}",
        ]);
    }

    public function approve(Request $request, string $writeoff, ManageWriteoffs $manage): RedirectResponse
    {
        $target = $this->authorizeDecision($writeoff);
        $result = $this->attempt(fn (): Writeoff => $manage->approve($target, $request->input('note'), $this->actorId(), $this->directory->foundationApprover()), 'decision');

        return $this->done($result->status === WriteoffStatus::AwaitingFoundation
            ? 'Disetujui tahap lembaga; total nilai di atas batas, diteruskan ke penyetuju Yayasan.'
            : 'Penghapusan disetujui; status barang diperbarui.');
    }

    public function reject(Request $request, string $writeoff, ManageWriteoffs $manage): RedirectResponse
    {
        $target = $this->authorizeDecision($writeoff);
        $this->attempt(fn (): Writeoff => $manage->reject($target, $request->input('reason'), $this->actorId(), $this->directory->foundationApprover()), 'reject');

        return $this->done('Pengajuan ditolak; barang kembali aktif.');
    }

    public function cancel(string $writeoff, ManageWriteoffs $manage): RedirectResponse
    {
        $target = $this->find($writeoff);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $this->attempt(fn (): Writeoff => $manage->cancel($target, $this->actorId()), 'cancel');

        return $this->done('Pengajuan dibatalkan; barang kembali aktif.');
    }

    /**
     * Tahap 1: izin setujui di lembaga pemilik (di luar cakupan 404, tanpa izin 403). Tahap 2: penyetuju tingkat Yayasan.
     */
    private function authorizeDecision(string $id): Writeoff
    {
        $target = $this->find($id);

        if ($target->status === WriteoffStatus::AwaitingFoundation && $this->directory->foundationApprover()) {
            return $target;
        }

        Gate::authorize(InventoryAccess::WRITEOFF_APPROVE, $target);

        return $target;
    }

    private function find(string $id): Writeoff
    {
        $found = Str::isUuid($id) ? Writeoff::query()->find($id) : null;

        if (! $found instanceof Writeoff) {
            abort(404);
        }

        return $found;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function viewableOrganizations(): array
    {
        $ids = array_values(array_unique(array_map('strval', [
            ...$this->authorization->visibleNodeIds(InventoryAccess::VIEW),
            ...$this->authorization->visibleNodeIds(InventoryAccess::WRITEOFF_APPROVE),
        ])));
        $result = [];

        foreach (DB::table('inv_writeoffs as w')->join('organizations as o', 'o.id', '=', 'w.organization_id')
            ->where('w.tenant_id', $this->tenantId())->whereIn('w.organization_id', $ids)
            ->distinct()->orderBy('o.name')->get(['o.id', 'o.name']) as $row) {
            $result[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $result;
    }
}
