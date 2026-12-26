<?php

namespace Modules\Inventory\Application\Depreciation;

use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;

/**
 * Nilai buku aset (PRD-013 IV-14a §18.3, §18.7): akumulasi penyusutan s.d. akhir bulan lalu dengan pengaturan
 * kategori/aset yang berlaku. Sampai proses bulanan IV-14b ada, seluruh bulan dihitung dari pengaturan sekarang.
 *
 * @phpstan-type BookValue array{method: string, method_label: string, life_months: int, residual: int, inherited: bool, cost: int, accumulated: int, book: int, monthly: int, months_left: int, through: string|null, starts: string, history: list<array{month: string, amount: int}>}
 */
final class AssetBookValues
{
    public const DEFAULT_LIFE_MONTHS = 48;

    /** Status yang masih dimiliki & disusutkan (§18.3 butir 7). */
    public const OWNED = [AssetStatus::Active, AssetStatus::Loaned, AssetStatus::InRepair, AssetStatus::PendingWriteoff, AssetStatus::PendingTransfer];

    /** @var array<string, int> */
    private array $fiscal = [];

    public function __construct(private readonly LedgerPostings $ledger) {}

    /**
     * Pengaturan yang berlaku untuk aset: [metode, masa manfaat (bulan), residu per satuan, ikut kategori?].
     *
     * @return array{0: DepreciationMethod, 1: int, 2: int, 3: bool}
     */
    public static function settings(Asset $asset, ?Category $category): array
    {
        $categoryMethod = DepreciationMethod::tryFrom((string) $category?->depreciation_method) ?? DepreciationMethod::StraightLine;
        $categoryLife = $category === null ? self::DEFAULT_LIFE_MONTHS : ($category->useful_life_months ?? self::DEFAULT_LIFE_MONTHS);
        $method = DepreciationMethod::tryFrom((string) $asset->depreciation_method) ?? $categoryMethod;
        $life = $asset->useful_life_months ?? $categoryLife;
        $inherited = $asset->depreciation_method === null && $asset->useful_life_months === null && $asset->residual_value === null;

        return [$method, $life, $asset->residual_value ?? 0, $inherited];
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

        [$method, $life, $residual, $inherited] = self::settings($asset, $category);
        $quantity = $asset->quantity();
        $first = DepreciationSchedule::index((int) $asset->acquired_on->format('Y'), (int) $asset->acquired_on->format('n')) + 1;
        $today = BusinessClock::todayString();
        $through = DepreciationSchedule::index((int) substr($today, 0, 4), (int) substr($today, 5, 2)) - 1;
        $fiscal = $this->fiscal[$asset->tenant_id] ??= $this->ledger->fiscalStartMonth($asset->tenant_id);
        $run = DepreciationSchedule::run($asset->unit_value, $residual, $method, $life, $first, $through, $fiscal);
        $next = DepreciationSchedule::run($asset->unit_value, $residual, $method, $life, max($first, $through + 1), max($first, $through + 1), $fiscal, $run);
        $history = [];

        if ($withHistory) {
            foreach (array_slice($run['amounts'], -12, null, true) as $index => $amount) {
                $history[] = ['month' => DepreciationSchedule::label($index), 'amount' => $amount * $quantity];
            }
        }

        $cost = $asset->unit_value * $quantity;
        $accumulated = $run['accumulated'] * $quantity;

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
            'through' => $run['amounts'] === [] ? null : DepreciationSchedule::label(array_key_last($run['amounts'])),
            'starts' => DepreciationSchedule::label($first),
            'history' => array_reverse($history),
        ];
    }
}
