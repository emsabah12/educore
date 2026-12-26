<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Depreciation\AssetBookValues;
use Modules\Inventory\Application\Depreciation\DepreciationSettings;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Halaman Pengaturan → Kategori barang (PRD-013 §5.1). Kategori berlaku untuk seluruh yayasan (OD-IV-11), jadi butuh
 * `inventory.categories.manage` di tingkat Yayasan (lembaga kerja Seluruh Yayasan), seperti Katalog SDM.
 */
final class CategoryController
{
    use HandlesInventoryActions;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function index(LedgerPostings $ledger): Response
    {
        $this->authorize();
        $tenantId = $this->tenantId();

        $categories = Category::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'code' => $category->code,
                'name' => $category->name,
                'kind' => $category->kind->value,
                'is_active' => $category->is_active,
                // IV-14 §18.2: pengaturan penyusutan (kosong = bawaan).
                'depreciation' => $category->kind === CategoryKind::Asset ? [
                    'method' => $category->depreciation_method ?? DepreciationMethod::StraightLine->value,
                    'life_years' => intdiv($category->useful_life_months ?? AssetBookValues::DEFAULT_LIFE_MONTHS, 12),
                    'asset_account_id' => $category->asset_account_id,
                    'accumulated_account_id' => $category->accumulated_account_id,
                    'expense_account_id' => $category->expense_account_id,
                ] : null,
            ])
            ->values()
            ->all();

        return Inertia::render('inventory/categories', [
            'kinds' => CategoryKind::options(),
            'categories' => $categories,
            'depreciation' => [
                'methods' => DepreciationMethod::options(),
                'assetAccounts' => $assets = $ledger->accountOptions($tenantId, 'ASET'),
                'expenseAccounts' => $ledger->accountOptions($tenantId, 'BEBAN'),
                'defaults' => ['asset' => LedgerPostings::DEFAULT_EQUIPMENT, 'accumulated' => LedgerPostings::DEFAULT_ACCUMULATED, 'expense' => LedgerPostings::DEFAULT_DEPRECIATION_EXPENSE],
                'ledgerReady' => $assets !== [],
            ],
        ]);
    }

    /** Pengaturan penyusutan kategori aset tetap (IV-14a §18.2). */
    public function depreciation(Request $request, string $category, DepreciationSettings $settings): RedirectResponse
    {
        $this->authorize();
        $target = $this->find($category);
        $this->attempt(fn () => $settings->setCategory($target, $request->only(['method', 'life_years', 'asset_account_id', 'accumulated_account_id', 'expense_account_id'])), "depreciation-{$target->id}");

        return $this->done('Pengaturan penyusutan disimpan; nilai buku dihitung ulang.');
    }

    public function store(Request $request, ManageCategories $categories): RedirectResponse
    {
        $this->authorize();
        $request->validateWithBag('create', $this->rules(true), $this->messages());

        $category = $this->attempt(fn (): Category => $categories->create(
            $this->tenantId(),
            $request->input('code'),
            $request->input('name'),
            CategoryKind::from($request->string('kind')->value()),
        ), 'create');

        return $this->done("Kategori {$category->name} ditambahkan.");
    }

    public function update(Request $request, string $category, ManageCategories $categories): RedirectResponse
    {
        $this->authorize();
        $target = $this->find($category);
        $bag = "edit-{$target->id}";
        $request->validateWithBag($bag, $this->rules(false), $this->messages());

        $this->attempt(fn (): Category => $categories->update(
            $target,
            $request->input('name'),
            CategoryKind::from($request->string('kind')->value()),
        ), $bag);

        return $this->done('Kategori disimpan.');
    }

    public function deactivate(string $category, ManageCategories $categories): RedirectResponse
    {
        $this->authorize();
        $target = $categories->setActive($this->find($category), false);

        return $this->done("Kategori {$target->name} dinonaktifkan.");
    }

    public function activate(string $category, ManageCategories $categories): RedirectResponse
    {
        $this->authorize();
        $target = $categories->setActive($this->find($category), true);

        return $this->done("Kategori {$target->name} diaktifkan kembali.");
    }

    public function fillDefaults(ManageCategories $categories): RedirectResponse
    {
        $this->authorize();
        $added = $categories->fillDefaults($this->tenantId());

        return $this->done($added === 0 ? 'Semua kategori contoh sudah ada.' : "{$added} kategori contoh ditambahkan.");
    }

    private function authorize(): void
    {
        $this->authorization->inspectTarget(InventoryAccess::CATEGORIES_MANAGE, null, null)->authorize();
    }

    /** Kategori di yayasan aktif (filter yayasan otomatis). Tidak ada → 404. */
    private function find(string $id): Category
    {
        $category = Str::isUuid($id) ? Category::query()->find($id) : null;

        if (! $category instanceof Category) {
            abort(404);
        }

        return $category;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(bool $withCode): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:'.ManageCategories::NAME_MAX_LENGTH],
            'kind' => ['required', Rule::enum(CategoryKind::class)],
        ];

        return $withCode ? ['code' => ['required', 'string', 'max:20']] + $rules : $rules;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'code.required' => 'Kode wajib diisi.',
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama paling panjang '.ManageCategories::NAME_MAX_LENGTH.' karakter.',
            'kind.required' => 'Pilih jenis kategori.',
            'kind.enum' => 'Pilih jenis kategori.',
        ];
    }
}
