<?php

namespace Modules\Inventory\Http\Controllers;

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
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Receipt\ReceiptFileStore;
use Modules\Inventory\Application\Receipt\ReceiveAssets;
use Modules\Inventory\Application\Receipt\VoidReceipt;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sarpras → Penerimaan (PRD-013 §6.2): daftar, form terima barang (halaman, form panjang), detail, batalkan, unduh
 * file nota. Lihat: `inventory.items.view` di lembaga pemilik; catat & batalkan: `inventory.items.manage`.
 */
final class ReceiptController
{
    use HandlesInventoryActions;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function index(Request $request): Response
    {
        Gate::authorize(InventoryAccess::VIEW);

        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $paginator = Receipt::query()
            ->whereIn('organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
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
        $names = DB::table('organizations')->whereIn('id', array_map(fn (Receipt $receipt): string => $receipt->organization_id, $items))->pluck('name', 'id')->all();

        return Inertia::render('inventory/receipts/index', [
            'receipts' => array_map(fn (Receipt $receipt): array => [
                'id' => $receipt->id,
                'received_on' => $receipt->received_on->toDateString(),
                'document_number' => $receipt->document_number,
                'source_label' => $receipt->source->label(),
                'supplier' => $receipt->supplier,
                'organization' => (string) ($names[$receipt->organization_id] ?? '—'),
                'items' => (int) ($totals[$receipt->id]->items ?? 0),
                'value' => (int) ($totals[$receipt->id]->value ?? 0),
                'voided' => $receipt->isVoided(),
            ], $items),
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
            'rooms' => $this->roomOptions(),
            'categories' => array_values(Category::query()
                ->where('kind', CategoryKind::Asset->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (Category $category): array => ['value' => $category->id, 'label' => "{$category->name} ({$category->code})"])
                ->all()),
            'sources' => AcquisitionSource::receiptOptions(),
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
            $request->only(['organization_id', 'location_id', 'received_on', 'source', 'document_number', 'supplier', 'note']),
            is_array($lines) ? array_values($lines) : [],
            $file instanceof UploadedFile ? $file : null,
            $this->actorId(),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan disimpan.']);

        return redirect()->route('inventory.receipts.show', ['receipt' => $receipt->id]);
    }

    public function show(string $receipt, AssetDirectory $directory): Response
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
                'document_number' => $target->document_number,
                'supplier' => $target->supplier,
                'note' => $target->note,
                'organization' => (string) DB::table('organizations')->where('id', $target->organization_id)->value('name'),
                'location' => $directory->path($target->location_id),
                'file_name' => $target->file_name,
                'created_by' => $target->created_by === null ? null : ($people[$target->created_by] ?? null),
                'voided' => $target->isVoided(),
                'voided_at' => $target->voided_at?->toIso8601String(),
                'voided_by' => $target->voided_by === null ? null : ($people[$target->voided_by] ?? null),
                'void_reason' => $target->void_reason,
            ],
            'assets' => $directory->rows(array_values($assets->all())),
            'canManage' => ! $target->isVoided() && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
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
     * Lembaga yang boleh menerima barang (izin kelola), dengan induk-induknya untuk menyaring ruangan di layar.
     *
     * @return list<array{value: string, label: string, ancestors: list<string>}>
     */
    private function ownerOptions(OrganizationTree $tree): array
    {
        $ids = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        if ($ids === []) {
            return [];
        }

        $options = [];

        foreach (DB::table('organizations')->where('tenant_id', $this->tenantId())->whereIn('id', $ids)
            ->where('status', OrganizationStatus::Active->value)->orderBy('name')->get(['id', 'name']) as $row) {
            $options[] = [
                'value' => (string) $row->id,
                'label' => (string) $row->name,
                'ancestors' => array_values(array_map('strval', $tree->ancestorIds($this->tenantId(), (string) $row->id))),
            ];
        }

        return $options;
    }

    /**
     * Semua ruangan aktif beserta lembaga pemilik pohonnya; layar menyaring yang bisa menampung barang lembaga
     * terpilih (pemilik pohon = lembaga itu atau induknya). Server memeriksa ulang saat menyimpan.
     *
     * @return list<array{value: string, label: string, owner: string}>
     */
    private function roomOptions(): array
    {
        $all = Location::query()->where('is_active', true)->get(['id', 'parent_id', 'organization_id', 'level', 'name'])->keyBy('id');
        $options = [];

        foreach ($all as $location) {
            if ($location->level !== LocationLevel::Room) {
                continue;
            }

            $names = [$location->name];
            $parent = $location->parent_id === null ? null : $all->get($location->parent_id);

            while ($parent instanceof Location) {
                array_unshift($names, $parent->name);
                $parent = $parent->parent_id === null ? null : $all->get($parent->parent_id);
            }

            $options[] = ['value' => $location->id, 'label' => implode(' › ', $names), 'owner' => $location->organization_id];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }
}
