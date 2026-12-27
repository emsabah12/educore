<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Application\Receipt\ReceiptExpenses;
use Modules\Inventory\Application\Receipt\ReceiptFileStore;
use Modules\Inventory\Application\Receipt\ReceiveAssets;
use Modules\Inventory\Application\Receipt\ReceiveSupplies;
use Modules\Inventory\Application\Receipt\VoidReceipt;
use Modules\Inventory\Application\Stock\SupplyCatalog;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Asset\ReceiptKind;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Modules\Inventory\Http\Controllers\Concerns\OffersManagedOwners;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sarpras → Penerimaan (PRD-013 §6.2): daftar, form terima barang (halaman, form panjang), detail, batalkan, unduh
 * file nota. Lihat: `inventory.items.view` di lembaga pemilik; catat & batalkan: `inventory.items.manage`.
 */
final class ReceiptController
{
    use HandlesInventoryActions;
    use OffersManagedOwners;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function index(Request $request): Response
    {
        Gate::authorize(InventoryAccess::VIEW);

        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        // IV-13 §17.4: saringan "Pembelian belum bertaut" ke pengeluaran Keuangan.
        $unlinked = $request->query('tautan') === 'belum';
        $paginator = Receipt::query()
            ->whereIn('organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
            ->when($unlinked, fn ($query) => $query->where('source', AcquisitionSource::Purchase->value)->whereNull('expense_id')->whereNull('voided_at'))
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'page', max(1, (int) $request->query('page', '1')));
        $items = array_values($paginator->items());
        $ids = array_map(fn (Receipt $receipt): string => $receipt->id, $items);
        $totals = $ids === [] ? [] : DB::table('inv_assets')
            ->whereIn('receipt_id', $ids)
            ->groupBy('receipt_id')
            ->selectRaw('receipt_id, count(*) as items, coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0) as value')
            ->get()
            ->keyBy('receipt_id');
        // Habis pakai (IV-4a): jumlah baris barang & nilai catatan (jumlah × harga satuan).
        $supplyTotals = $ids === [] ? [] : DB::table('inv_stock_movements')
            ->whereIn('receipt_id', $ids)
            ->where('type', StockMovementType::In->value)
            ->groupBy('receipt_id')
            ->selectRaw('receipt_id, count(*) as items, coalesce(sum(coalesce(unit_price, 0) * quantity), 0) as value')
            ->get()
            ->keyBy('receipt_id');
        $names = DB::table('organizations')->whereIn('id', array_map(fn (Receipt $receipt): string => $receipt->organization_id, $items))->pluck('name', 'id')->all();

        return Inertia::render('inventory/receipts/index', [
            'receipts' => array_map(fn (Receipt $receipt): array => [
                'id' => $receipt->id,
                'received_on' => $receipt->received_on->toDateString(),
                'document_number' => $receipt->document_number,
                'source_label' => $receipt->source->label(),
                'supplier' => $receipt->supplier,
                'organization' => (string) ($names[$receipt->organization_id] ?? '—'),
                'kind' => $receipt->kind->value,
                'kind_label' => $receipt->kind->label(),
                'items' => (int) (($receipt->kind === ReceiptKind::Supply ? $supplyTotals : $totals)[$receipt->id]->items ?? 0),
                'value' => (int) (($receipt->kind === ReceiptKind::Supply ? $supplyTotals : $totals)[$receipt->id]->value ?? 0),
                'voided' => $receipt->isVoided(),
                // IV-13: null = bukan pembelian (tidak perlu tautan).
                'linked' => $receipt->source === AcquisitionSource::Purchase ? $receipt->expense_id !== null : null,
            ], $items),
            'unlinkedOnly' => $unlinked,
            'page' => [
                'current' => $paginator->currentPage(),
                'last' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'canReceive' => $this->authorization->visibleNodeIds(InventoryAccess::MANAGE) !== [],
        ]);
    }

    public function create(OrganizationTree $tree): Response
    {
        $owners = $this->ownerOptions($tree);

        if ($owners === []) {
            abort(403);
        }

        return Inertia::render('inventory/receipts/create', [
            'owners' => $owners,
            'rooms' => app(LocationDirectory::class)->roomOptions($this->tenantId()),
            'categories' => array_values(Category::query()
                ->where('kind', CategoryKind::Asset->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (Category $category): array => ['value' => $category->id, 'label' => "{$category->name} ({$category->code})"])
                ->all()),
            'sources' => AcquisitionSource::receiptOptions(),
            'fundSources' => app(ManageFundSources::class)->options($this->tenantId()),
            'conditions' => AssetCondition::options(),
            'today' => BusinessClock::todayString(),
            'limits' => ['lines' => ReceiveAssets::MAX_LINES, 'assets' => ReceiveAssets::MAX_ASSETS, 'fileMb' => ReceiptFileStore::MAX_KILOBYTES / 1024],
        ]);
    }

    public function store(Request $request, ReceiveAssets $receive): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'received_on' => ['required', 'string', 'max:10'],
            'source' => ['required', 'string'],
            'document_number' => ['nullable', 'string', 'max:60'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:300'],
            'fund_source_id' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:'.ReceiveAssets::MAX_LINES],
            'file' => ['nullable', 'file', 'max:'.ReceiptFileStore::MAX_KILOBYTES],
        ], [
            'organization_id.required' => 'Pilih lembaga pemilik barang.',
            'location_id.required' => 'Pilih ruangan tempat barang diterima.',
            'received_on.required' => 'Isi tanggal masuk.',
            'source.required' => 'Pilih sumber perolehan.',
            'lines.required' => 'Tambahkan minimal satu baris barang.',
            'lines.max' => 'Paling banyak '.ReceiveAssets::MAX_LINES.' baris per penerimaan.',
            'file.max' => 'Ukuran file nota maksimal '.(ReceiptFileStore::MAX_KILOBYTES / 1024).' MB.',
        ]);

        $organizationId = $request->string('organization_id')->value();

        if (! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(DB::table('organizations')->where('id', $organizationId)->exists() && $this->authorization->allows(InventoryAccess::VIEW, $organizationId) ? 403 : 404);
        }

        $file = $request->file('file');
        $lines = $request->input('lines');

        $receipt = $this->attempt(fn (): Receipt => $receive->handle(
            $this->tenantId(),
            $request->only(['organization_id', 'location_id', 'received_on', 'source', 'document_number', 'supplier', 'note', 'fund_source_id']),
            is_array($lines) ? array_values($lines) : [],
            $file instanceof UploadedFile ? $file : null,
            $this->actorId(),
            self::optional($request->input('expense_id')),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan disimpan.']);

        return redirect()->route('inventory.receipts.show', ['receipt' => $receipt->id]);
    }

    /** Form penerimaan barang habis pakai (IV-4a, §8.3): tujuannya gudang. */
    public function createSupplies(OrganizationTree $tree, SupplyCatalog $catalog): Response
    {
        $owners = $this->ownerOptions($tree);

        if ($owners === []) {
            abort(403);
        }

        $warehouses = app(Warehouses::class)->options($this->tenantId());

        return Inertia::render('inventory/receipts/create-supplies', [
            'owners' => $owners,
            'warehouses' => $warehouses,
            'supplies' => $catalog->options($this->tenantId()),
            'sources' => AcquisitionSource::receiptOptions(),
            'today' => BusinessClock::todayString(),
            'limits' => ['lines' => ReceiveSupplies::MAX_LINES, 'fileMb' => ReceiptFileStore::MAX_KILOBYTES / 1024],
        ]);
    }

    public function storeSupplies(Request $request, ReceiveSupplies $receive): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'received_on' => ['required', 'string', 'max:10'],
            'source' => ['required', 'string'],
            'document_number' => ['nullable', 'string', 'max:60'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:300'],
            'lines' => ['required', 'array', 'min:1', 'max:'.ReceiveSupplies::MAX_LINES],
            'file' => ['nullable', 'file', 'max:'.ReceiptFileStore::MAX_KILOBYTES],
        ], [
            'organization_id.required' => 'Pilih lembaga pemilik barang.',
            'location_id.required' => 'Pilih gudang tempat barang diterima.',
            'received_on.required' => 'Isi tanggal masuk.',
            'source.required' => 'Pilih sumber perolehan.',
            'lines.required' => 'Tambahkan minimal satu baris barang.',
            'lines.max' => 'Paling banyak '.ReceiveSupplies::MAX_LINES.' baris per penerimaan.',
            'file.max' => 'Ukuran file nota maksimal '.(ReceiptFileStore::MAX_KILOBYTES / 1024).' MB.',
        ]);

        $organizationId = $request->string('organization_id')->value();

        if (! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(DB::table('organizations')->where('id', $organizationId)->exists() && $this->authorization->allows(InventoryAccess::VIEW, $organizationId) ? 403 : 404);
        }

        $file = $request->file('file');
        $lines = $request->input('lines');

        $receipt = $this->attempt(fn (): Receipt => $receive->handle(
            $this->tenantId(),
            $request->only(['organization_id', 'location_id', 'received_on', 'source', 'document_number', 'supplier', 'note']),
            is_array($lines) ? array_values($lines) : [],
            $file instanceof UploadedFile ? $file : null,
            $this->actorId(),
            self::optional($request->input('expense_id')),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan disimpan; stok bertambah.']);

        return redirect()->route('inventory.receipts.show', ['receipt' => $receipt->id]);
    }

    public function show(string $receipt, AssetDirectory $directory, ReceiptExpenses $expenses): Response
    {
        $target = $this->find($receipt);
        Gate::authorize(InventoryAccess::VIEW, $target);

        $assets = Asset::query()->where('receipt_id', $target->id)->orderBy('code')->get();
        $people = DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('m.id', array_values(array_filter([$target->created_by, $target->voided_by])))
            ->pluck('p.name', 'm.id')->all();

        return Inertia::render('inventory/receipts/show', [
            'receipt' => [
                'id' => $target->id,
                'received_on' => $target->received_on->toDateString(),
                'source_label' => $target->source->label(),
                'source' => $target->source->value,
                'document_number' => $target->document_number,
                'supplier' => $target->supplier,
                'note' => $target->note,
                'fund_source' => $target->fund_source_id === null ? null : (string) DB::table('inv_fund_sources')->where('id', $target->fund_source_id)->value('name'),
                'organization_id' => $target->organization_id,
                'organization' => (string) DB::table('organizations')->where('id', $target->organization_id)->value('name'),
                'location' => $directory->path($target->location_id),
                'file_name' => $target->file_name,
                'created_by' => $target->created_by === null ? null : ($people[$target->created_by] ?? null),
                'voided' => $target->isVoided(),
                'voided_at' => $target->voided_at?->toIso8601String(),
                'voided_by' => $target->voided_by === null ? null : ($people[$target->voided_by] ?? null),
                'void_reason' => $target->void_reason,
                'kind' => $target->kind->value,
                'kind_label' => $target->kind->label(),
            ],
            'assets' => $directory->rows(array_values($assets->all())),
            'supplyLines' => $target->kind === ReceiptKind::Supply ? $this->supplyLines($target) : [],
            'canManage' => $canManage = ! $target->isVoided() && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            // IV-13 §17.4: pengeluaran Keuangan bertaut (data ringkas) & hak menautkan.
            'expense' => $expense = $expenses->summary($target),
            'expenseFinanceUrl' => $expense !== null && $this->authorization->allows('finance.cash.view', $expense['organization_id']) ? '/keuangan/pengeluaran' : null,
            'receiptValue' => $expenses->value($target),
            'canLinkExpense' => $canManage && $target->source === AcquisitionSource::Purchase,
            // Form cetak label ke tab baru (IV-2b) adalah form biasa, jadi butuh token CSRF.
            'csrfToken' => csrf_token(),
        ]);
    }

    public function void(Request $request, string $receipt, VoidReceipt $void): RedirectResponse
    {
        $target = $this->find($receipt);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $bag = "void-{$target->id}";

        $this->attempt(fn (): Receipt => $void->handle($target, self::optional($request->input('reason')), $this->actorId()), $bag);

        return $this->done('Penerimaan dibatalkan.');
    }

    /**
     * Calon pengeluaran untuk pop-up cari (IV-13 §17.4), JSON. Butuh izin kelola di lembaga pemilik; data ringkas saja.
     */
    public function expenseCandidates(Request $request, ReceiptExpenses $expenses): JsonResponse
    {
        $organizationId = (string) $request->query('lembaga', '');

        if (! Str::isUuid($organizationId) || ! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(404);
        }

        $search = $request->query('q');

        return response()->json(['expenses' => $expenses->candidates($this->tenantId(), $organizationId, is_string($search) ? mb_substr($search, 0, 100) : null)]);
    }

    public function linkExpense(Request $request, string $receipt, ReceiptExpenses $expenses): RedirectResponse
    {
        $target = $this->find($receipt);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $this->attempt(fn () => $expenses->link($target, $request->input('expense_id'), $this->actorId()), 'expense');

        return $this->done('Penerimaan ditautkan ke pengeluaran.');
    }

    public function unlinkExpense(string $receipt, ReceiptExpenses $expenses): RedirectResponse
    {
        $target = $this->find($receipt);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $expenses->unlink($target, $this->actorId());

        return $this->done('Tautan ke pengeluaran dilepas.');
    }

    public function file(string $receipt, ReceiptFileStore $files): BinaryFileResponse
    {
        $target = $this->find($receipt);
        Gate::authorize(InventoryAccess::VIEW, $target);

        if ($target->file_path === null || ! $files->exists($target->file_path)) {
            abort(404);
        }

        return response()->download($files->absolutePath($target->file_path), $target->file_name ?? 'nota');
    }

    private function find(string $id): Receipt
    {
        $receipt = Str::isUuid($id) ? Receipt::query()->find($id) : null;

        if (! $receipt instanceof Receipt) {
            abort(404);
        }

        return $receipt;
    }

    /**
     * Baris penerimaan habis pakai (IV-4a): barang, jumlah, satuan, harga satuan catatan, tautan kartu stok.
     *
     * @return list<array{supply: string, unit: string, quantity: int, unit_price: int|null, balance_id: string|null}>
     */
    private function supplyLines(Receipt $receipt): array
    {
        $rows = DB::table('inv_stock_movements as m')
            ->join('inv_supplies as s', 's.id', '=', 'm.supply_id')
            ->leftJoin('inv_stock_balances as b', function ($join): void {
                $join->on('b.organization_id', '=', 'm.organization_id')->on('b.location_id', '=', 'm.location_id')->on('b.supply_id', '=', 'm.supply_id');
            })
            ->where('m.receipt_id', $receipt->id)
            ->where('m.type', StockMovementType::In->value)
            ->orderBy('s.name')
            ->get(['s.name', 's.unit', 'm.quantity', 'm.unit_price', 'b.id as balance_id']);
        $lines = [];

        foreach ($rows as $row) {
            $lines[] = [
                'supply' => (string) $row->name,
                'unit' => (string) $row->unit,
                'quantity' => (int) $row->quantity,
                'unit_price' => $row->unit_price === null ? null : (int) $row->unit_price,
                'balance_id' => $row->balance_id === null ? null : (string) $row->balance_id,
            ];
        }

        return $lines;
    }
}
