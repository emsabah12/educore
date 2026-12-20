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
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Application\Stock\IssueDirectory;
use Modules\Inventory\Application\Stock\IssueStock;
use Modules\Inventory\Application\Stock\SupplyCatalog;
use Modules\Inventory\Application\Stock\VoidIssue;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Modules\Inventory\Http\Controllers\Concerns\OffersManagedOwners;

/**
 * Sarpras → Barang keluar (PRD-013 §8.4, IV-4b): catat (izin kelola lembaga pemilik), lihat (izin lihat), batalkan
 * (izin kelola, alasan wajib; stok kembali). Daftar tampil di tab "Keluar" halaman Stok habis pakai.
 */
final class IssueController
{
    use HandlesInventoryActions;
    use OffersManagedOwners;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function create(OrganizationTree $tree, SupplyCatalog $catalog, Warehouses $warehouses): Response
    {
        $owners = $this->ownerOptions($tree);

        if ($owners === []) {
            abort(403);
        }

        return Inertia::render('inventory/issues/create', [
            'owners' => $owners,
            'warehouses' => $warehouses->options($this->tenantId()),
            'supplies' => $catalog->options($this->tenantId()),
            'stock' => $this->stockByWarehouse(array_column($owners, 'value')),
            'today' => BusinessClock::todayString(),
            'backdateDays' => IssueStock::BACKDATE_DAYS,
            'maxLines' => IssueStock::MAX_LINES,
        ]);
    }

    public function store(Request $request, IssueStock $issues): RedirectResponse
    {
        $organizationId = $request->input('organization_id');

        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            return back()->withErrors(['organization_id' => 'Pilih lembaga yang Anda kelola.'], 'issue')->withInput();
        }

        $lines = $request->input('lines');
        $issue = $this->attempt(fn (): StockIssue => $issues->handle(
            $this->tenantId(),
            $organizationId,
            $request->input('location_id'),
            $request->input('issued_on'),
            self::optional($request->input('recipient_id')),
            self::optional($request->input('recipient_name')),
            $request->input('purpose'),
            is_array($lines) ? $lines : [],
            $this->actorId(),
        ), 'issue');

        return redirect()->route('inventory.issues.show', $issue->id)->with('success', 'Barang keluar dicatat.');
    }

    public function show(string $issue, IssueDirectory $directory): Response
    {
        $target = $this->find($issue);
        Gate::authorize(InventoryAccess::VIEW, $target);

        return Inertia::render('inventory/issues/show', $directory->show($target) + [
            'canManage' => $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
        ]);
    }

    public function void(Request $request, string $issue, VoidIssue $void): RedirectResponse
    {
        $target = $this->find($issue);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): StockIssue => $void->handle($target, self::optional($request->input('reason')), $this->actorId()), "void-{$target->id}");

        return $this->done('Barang keluar dibatalkan, stok dikembalikan.');
    }

    /**
     * Calon penerima: pegawai aktif seluruh yayasan (nama), untuk pencatat barang keluar.
     */
    public function recipients(Request $request, LocationDirectory $directory): JsonResponse
    {
        if ($this->authorization->visibleNodeIds(InventoryAccess::MANAGE) === []) {
            abort(403);
        }

        $query = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        return response()->json(['candidates' => mb_strlen($query) < 2 ? [] : $directory->candidates($this->tenantId(), $query)]);
    }

    private function find(string $id): StockIssue
    {
        $issue = Str::isUuid($id) ? StockIssue::query()->find($id) : null;

        if (! $issue instanceof StockIssue) {
            abort(404);
        }

        return $issue;
    }

    /**
     * Saldo per gudang per barang untuk lembaga-lembaga yang dikelola: ["org|gudang" => [barang => jumlah]].
     *
     * @param  list<string>  $organizationIds
     * @return array<string, array<string, int>>
     */
    private function stockByWarehouse(array $organizationIds): array
    {
        $result = [];

        foreach (DB::table('inv_stock_balances')->where('tenant_id', $this->tenantId())
            ->whereIn('organization_id', $organizationIds)->where('quantity', '>', 0)
            ->get(['organization_id', 'location_id', 'supply_id', 'quantity']) as $row) {
            $result["{$row->organization_id}|{$row->location_id}"][(string) $row->supply_id] = (int) $row->quantity;
        }

        return $result;
    }
}
