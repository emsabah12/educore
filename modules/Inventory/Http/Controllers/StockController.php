<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Stock\IssueDirectory;
use Modules\Inventory\Application\Stock\ManageSupplies;
use Modules\Inventory\Application\Stock\RequestDirectory;
use Modules\Inventory\Application\Stock\SetStockMinimum;
use Modules\Inventory\Application\Stock\StockDirectory;
use Modules\Inventory\Application\Stock\SupplyCatalog;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Application\SupplyCount\SupplyCountDirectory;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Stock\Supply;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Modules\Inventory\Http\Controllers\Concerns\OffersManagedOwners;

/**
 * Sarpras → Stok habis pakai (PRD-013 §8.1–§8.2, IV-4a): tab Stok (saldo per gudang) & Katalog, kartu stok, kelola
 * katalog. Lihat stok: izin lihat di lembaga pemilik atau PIC gudang. Kelola katalog: `inventory.items.manage` di
 * lembaga mana pun (katalog berlaku seluruh yayasan).
 */
final class StockController
{
    use HandlesInventoryActions;
    use OffersManagedOwners;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly StockDirectory $directory,
        private readonly SupplyCatalog $catalog,
    ) {}

    public function index(Request $request, IssueDirectory $issues, RequestDirectory $requests, SupplyCountDirectory $counts, OrganizationTree $tree, Warehouses $warehouses): Response
    {
        if (! $this->directory->canBrowse()) {
            abort(403);
        }

        $uuid = fn (string $key): ?string => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? $request->query($key) : null;
        $filters = [
            'q' => mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100),
            'gudang' => $uuid('gudang'),
            'kategori' => $uuid('kategori'),
            'lembaga' => $uuid('lembaga'),
            'menipis' => $request->query('menipis') === '1',
        ];
        $result = $this->directory->list($this->tenantId(), $filters, (int) $request->query('page', '1'));
        $canManage = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE) !== [];
        $status = RequestStatus::tryFrom(is_string($request->query('status')) ? $request->query('status') : '');

        return Inertia::render('inventory/stock/index', [
            'filters' => $filters,
            'stock' => $result['rows'],
            'page' => $result['page'],
            'options' => $this->directory->filterOptions($this->tenantId()) + [
                'categories' => $this->catalog->categoryOptions($this->tenantId()),
            ],
            'catalog' => $this->catalog->all($this->tenantId()),
            'canManage' => $canManage,
            // IV-4b: tab Keluar (izin lihat) & Permintaan (petugas)
            'issues' => $issues->list($this->tenantId(), (int) $request->query('hk', '1')),
            'requests' => $canManage ? $requests->queue($this->tenantId(), $status) : [],
            'requestStatus' => $status?->value,
            'requestStatuses' => array_map(fn (RequestStatus $s): array => ['value' => $s->value, 'label' => $s->label()], RequestStatus::cases()),
            'pendingRequests' => $requests->pendingCount($this->tenantId()),
            // IV-11 (§15.4): tab Hitung stok.
            'counts' => $counts->list($this->tenantId()),
            'countOwners' => $canManage ? $this->ownerOptions($tree) : [],
            'warehouses' => $canManage ? $warehouses->options($this->tenantId()) : [],
        ]);
    }

    public function card(string $balance): Response
    {
        $data = Str::isUuid($balance) ? $this->directory->card($this->tenantId(), $balance) : null;

        if ($data === null) {
            abort(404);
        }

        return Inertia::render('inventory/stock/card', $data + [
            'canManage' => $this->authorization->allows(InventoryAccess::MANAGE, $data['balance']['organization_id']),
        ]);
    }

    /**
     * Atur stok minimum satu baris stok (PRD-013 §8.6, IV-4c): izin kelola di lembaga pemilik.
     */
    public function minimum(Request $request, string $balance, SetStockMinimum $setter): RedirectResponse
    {
        $data = Str::isUuid($balance) ? $this->directory->card($this->tenantId(), $balance) : null;

        if ($data === null) {
            abort(404);
        }

        if (! $this->authorization->allows(InventoryAccess::MANAGE, $data['balance']['organization_id'])) {
            abort(403);
        }

        $this->attempt(fn () => $setter->handle($this->tenantId(), $balance, $request->input('minimum'), $this->actorId()), 'minimum');

        return $this->done('Stok minimum disimpan.');
    }

    public function storeSupply(Request $request, ManageSupplies $supplies): RedirectResponse
    {
        $this->assertCanManageCatalog();
        $this->attempt(fn (): Supply => $supplies->create($this->tenantId(), $request->input('category_id'), $request->input('name'), $request->input('unit')), 'supply');

        return $this->done('Barang ditambahkan ke katalog.');
    }

    public function updateSupply(Request $request, string $supply, ManageSupplies $supplies): RedirectResponse
    {
        $this->assertCanManageCatalog();
        $target = $this->supply($supply);
        $this->attempt(fn (): Supply => $supplies->update($target, $request->input('category_id'), $request->input('name'), $request->input('unit')), "supply-{$target->id}");

        return $this->done('Barang diubah.');
    }

    public function supplyStatus(Request $request, string $supply, ManageSupplies $supplies): RedirectResponse
    {
        $this->assertCanManageCatalog();
        $target = $this->supply($supply);
        $active = $request->boolean('active');
        $supplies->setActive($target, $active);

        return $this->done($active ? 'Barang diaktifkan kembali.' : 'Barang dinonaktifkan.');
    }

    private function assertCanManageCatalog(): void
    {
        if ($this->authorization->visibleNodeIds(InventoryAccess::MANAGE) === []) {
            abort(403);
        }
    }

    private function supply(string $id): Supply
    {
        $supply = Str::isUuid($id) ? Supply::query()->find($id) : null;

        if (! $supply instanceof Supply) {
            abort(404);
        }

        return $supply;
    }
}
