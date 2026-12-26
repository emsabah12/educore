<?php

namespace Modules\Inventory\Application\Depreciation;

use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;

/**
 * Nilai buku aset (PRD-013 IV-14 §18.3, §18.7): akumulasi penyusutan s.d. akhir bulan lalu. Bulan yang sudah diproses
 * (IV-14b) dibekukan di baris penyusutan; bulan sesudahnya dihitung dengan pengaturan yang berlaku sekarang.
 *
 * @phpstan-import-type UnitState from DepreciationStates
 *
 * @phpstan-type BookValue array{method: string, method_label: string, life_months: int, residual: int, inherited: bool, cost: int, accumulated: int, book: int, monthly: int, months_left: int, through: string|null, processed_through: string|null, starts: string, history: list<array{month: string, amount: int, processed: bool}>}
 */
final class AssetBookValues
{
    public const DEFAULT_LIFE_MONTHS = 48;

    /** Status yang masih dimiliki & disusutkan (§18.3 butir 7). */
    public const OWNED = [AssetStatus::Active, AssetStatus::Loaned, AssetStatus::InRepair, AssetStatus::PendingWriteoff, AssetStatus::PendingTransfer];

    /** @var array<string, int> */
    private array $fiscal = [];

    /** @var array<string, UnitState|null> */
    private array $states = [];

    public function __construct(private readonly LedgerPostings $ledger) {}

    /**
     * Pengaturan yang berlaku untuk aset: [metode, masa manfaat (bulan), residu per satuan, ikut kategori?].
     *
     * @return array{0: DepreciationMethod, 1: int, 2: int, 3: bool}
     */
    public static function settings(Asset $asset, ?Category $category): array
    {
        return self::settingsFrom($asset->depreciation_method, $asset->useful_life_months, $asset->residual_value, $category?->depreciation_method, $category === null ? null : $category->useful_life_months);
    }

    /**
     * Sama dengan `settings()` dari nilai mentah (dipakai proses bulanan yang membaca tabel langsung).
     *
     * @return array{0: DepreciationMethod, 1: int, 2: int, 3: bool}
     */
    public static function settingsFrom(?string $assetMethod, ?int $assetLife, ?int $assetResidual, ?string $categoryMethod, ?int $categoryLife): array
    {
        $fallback = DepreciationMethod::tryFrom((string) $categoryMethod) ?? DepreciationMethod::StraightLine;
        $method = DepreciationMethod::tryFrom((string) $assetMethod) ?? $fallback;
        $inherited = $assetMethod === null && $assetLife === null && $assetResidual === null;

        return [$method, $assetLife ?? $categoryLife ?? self::DEFAULT_LIFE_MONTHS, $assetResidual ?? 0, $inherited];
    }

    /**
     * Muat keadaan terproses banyak aset sekaligus (daftar, ekspor, ringkasan).
     *
     * @param  list<string>  $assetIds
     */
    public function prime(array $assetIds): void
    {
        $missing = array_values(array_filter($assetIds, fn (string $id): bool => ! array_key_exists($id, $this->states)));

        if ($missing === []) {
            return;
        }

        $found = DepreciationStates::latest($missing);

        foreach ($missing as $id) {
            $this->states[$id] = $found[$id] ?? null;
        }
    }

    /**
     * Nilai buku banyak aset: id → nilai buku (aset tanpa nilai / tidak dimiliki tidak ada di hasil).
     *
     * @param  list<Asset>  $assets
     * @return array<string, int>
     */
    public function bookMap(array $assets): array
    {
        $this->prime(array_map(fn (Asset $asset): string => $asset->id, $assets));
        $categoryIds = array_values(array_unique(array_map(fn (Asset $asset): string => $asset->category_id, $assets)));
        $categories = Category::query()->withoutGlobalScope('tenant')->whereIn('id', $categoryIds)->get()->keyBy('id');
        $books = [];

        foreach ($assets as $asset) {
            $value = $this->forAsset($asset, $categories->get($asset->category_id));

            if ($value !== null) {
                $books[$asset->id] = $value['book'];
            }
        }

        return $books;
    }

    /**
     * Null bila aset tanpa nilai atau tidak lagi dimiliki.
     *
     * @return BookValue|null
     */
    public function forAsset(Asset $asset, ?Category $category, bool $withHistory = false): ?array
    {
        if ($asset->unit_value === null || $asset->unit_value <= 0 || ! in_array($asset->status, self::OWNED, true)) {
            return null;
        }

        $this->prime([$asset->id]);
        $state = $this->states[$asset->id] ?? null;

        [$method, $life, $residual, $inherited] = self::settings($asset, $category);
        $quantity = $asset->quantity();
        $first = DepreciationSchedule::index((int) $asset->acquired_on->format('Y'), (int) $asset->acquired_on->format('n')) + 1;
        $today = BusinessClock::todayString();
        $through = DepreciationSchedule::index((int) substr($today, 0, 4), (int) substr($today, 5, 2)) - 1;
        $fiscal = $this->fiscal[$asset->tenant_id] ??= $this->ledger->fiscalStartMonth($asset->tenant_id);

        // Lanjut dari bulan terakhir yang diproses; tanpa proses, hitung dari awal.
        $run = $state !== null && $state['index'] <= $through
            ? DepreciationSchedule::run($asset->unit_value, $residual, $method, $life, $state['index'] + 1, $through, $fiscal, $state)
            : DepreciationSchedule::run($asset->unit_value, $residual, $method, $life, $first, $through, $fiscal);
        $nextIndex = max($first, $through + 1, $state === null ? 0 : $state['index'] + 1);
        $next = DepreciationSchedule::run($asset->unit_value, $residual, $method, $life, $nextIndex, $nextIndex, $fiscal, $run);
        $history = [];

        if ($withHistory) {
            if ($state !== null) {
                foreach (DB::table('inv_depreciation_lines')->where('asset_id', $asset->id)->where('kind', DepreciationStates::KIND_DEPRECIATION)
                    ->where('amount', '>', 0)->orderByDesc('month')->limit(12)->get(['month', 'amount']) as $line) {
                    $history[substr((string) $line->month, 0, 7)] = ['month' => substr((string) $line->month, 0, 7), 'amount' => (int) $line->amount, 'processed' => true];
                }
            }

            foreach ($run['amounts'] as $index => $amount) {
                $history[DepreciationSchedule::label($index)] = ['month' => DepreciationSchedule::label($index), 'amount' => $amount * $quantity, 'processed' => false];
            }

            ksort($history);
            $history = array_slice(array_values($history), -12);
        }

        $cost = $asset->unit_value * $quantity;
        $accumulated = $run['accumulated'] * $quantity;
        $last = $run['amounts'] === [] ? ($state === null ? null : $state['index']) : array_key_last($run['amounts']);

        return [
            'method' => $method->value,
            'method_label' => $method->label(),
            'life_months' => $life,
            'residual' => $residual,
            'inherited' => $inherited,
            'cost' => $cost,
            'accumulated' => $accumulated,
            'book' => $cost - $accumulated,
            'monthly' => (array_values($next['amounts'])[0] ?? 0) * $quantity,
            'months_left' => $method === DepreciationMethod::None ? 0 : max(0, $life - $run['months_done']),
            'through' => $last === null ? null : DepreciationSchedule::label($last),
            'processed_through' => $state === null ? null : DepreciationSchedule::label($state['index']),
            'starts' => DepreciationSchedule::label($first),
            'history' => array_reverse($history),
        ];
    }
}
