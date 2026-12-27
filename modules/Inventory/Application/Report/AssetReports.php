<?php

namespace Modules\Inventory\Application\Report;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Depreciation\AssetBookValues;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;

/**
 * Angka dashboard & ringkasan aset (PRD-013 §13.1–§13.3, IV-9a). Hanya lembaga dalam cakupan `inventory.items.view`
 * (OD-IV-44); saringan lembaga di luar cakupan diabaikan. Nilai = nilai perolehan; `book` = nilai buku sesudah
 * penyusutan (IV-14b §18.7).
 *
 * @phpstan-type Totals array{codes: int, items: int, good: int, minor: int, major: int, value: int, no_value: int, book: int}
 * @phpstan-type GroupRow array{key: string, label: string, codes: int, items: int, good: int, minor: int, major: int, value: int, no_value: int, book: int}
 * @phpstan-type BookRow array{lembaga: string, kategori: string, lokasi: string, sumber: string, tahun: string, book: int}
 * @phpstan-type SummaryFilters array{lembaga: string|null, kategori: string|null, gedung: string|null}
 */
final class AssetReports
{
    /** Status "aset dimiliki" (§13.1): masih milik lembaga. */
    public const OWNED = [AssetStatus::Active, AssetStatus::Loaned, AssetStatus::InRepair, AssetStatus::PendingWriteoff, AssetStatus::PendingTransfer];

    /** Pengelompokan ringkasan aset (§13.3) beserta judulnya. */
    public const GROUPS = [
        'lembaga' => 'Per lembaga',
        'kategori' => 'Per kategori',
        'lokasi' => 'Per lokasi',
        'sumber' => 'Per sumber perolehan',
        'tahun' => 'Per tahun masuk',
    ];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetBookValues $bookValues,
    ) {}

    /** @return list<string> */
    public function scope(): array
    {
        return array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::VIEW));
    }

    /**
     * Lembaga pemilik aset dalam cakupan (pilihan saringan).
     *
     * @return list<array{value: string, label: string}>
     */
    public function organizationOptions(string $tenantId): array
    {
        $scope = $this->scope();

        if ($scope === []) {
            return [];
        }

        $ids = DB::table('inv_assets')->where('tenant_id', $tenantId)->whereIn('organization_id', $scope)->distinct()->pluck('organization_id')->all();

        return array_values(DB::table('organizations')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all());
    }

    /**
     * Lembaga yang dihitung: semua cakupan, atau lembaga terpilih (bila ada di cakupan).
     *
     * @return list<string>
     */
    public function organizations(?string $selected): array
    {
        $scope = $this->scope();

        return $selected !== null && in_array($selected, $scope, true) ? [$selected] : $scope;
    }

    /**
     * Dashboard Sarpras (§13.2).
     *
     * @param  list<string>  $organizations
     * @return array{totals: Totals, loaned: int, late_loans: int, in_repair: int, pending_writeoff: int, low_stock: int, stocktakes: int, categories: list<GroupRow>, organizations: list<GroupRow>, activity: array{receipts: int, received_items: int, transfers: int, loans: int, damages: int, maintenances: int, maintenance_cost: int, writeoffs: int, writeoff_value: int}}
     */
    public function dashboard(string $tenantId, array $organizations): array
    {
        $today = BusinessClock::today();
        $since = $today->subDays(29)->toDateString();
        $sinceAt = $today->subDays(29)->startOfDay();

        /** @var object{loaned: int|string|null, in_repair: int|string|null, pending: int|string|null} $locks */
        $locks = $this->owned($tenantId, $organizations)->selectRaw(
            "coalesce(sum(qty_loaned), 0) + count(*) filter (where status = 'DIPINJAM') as loaned, coalesce(sum(qty_repair_good + qty_repair_minor + qty_repair_major), 0) as in_repair, coalesce(sum(qty_writeoff_good + qty_writeoff_minor + qty_writeoff_major), 0) as pending"
        )->first();

        $loans = fn (): Builder => DB::table('inv_loans')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations);

        /** @var object{count: int|string, cost: int|string|null} $maintenance */
        $maintenance = DB::table('inv_maintenances')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)
            ->where('status', 'SELESAI')->where('finished_on', '>=', $since)->selectRaw('count(*) as count, coalesce(sum(cost), 0) as cost')->first();
        /** @var object{count: int|string, value: int|string|null} $writeoffs */
        $writeoffs = DB::table('inv_writeoffs')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)
            ->where('status', 'DISETUJUI')->where('decided_at', '>=', $sinceAt)->selectRaw('count(*) as count, coalesce(sum(total_value), 0) as value')->first();
        $receipts = DB::table('inv_receipts')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)
            ->where('kind', 'ASET')->whereNull('voided_at')->where('received_on', '>=', $since)->pluck('id')->all();

        $books = $this->bookRows($this->owned($tenantId, $organizations));

        return [
            'totals' => $this->totals($this->owned($tenantId, $organizations), $books),
            'loaned' => (int) $locks->loaned,
            'late_loans' => $loans()->where('status', 'DIPINJAM')->where('due_on', '<', $today->toDateString())->count(),
            'in_repair' => (int) $locks->in_repair,
            'pending_writeoff' => (int) $locks->pending,
            'low_stock' => DB::table('inv_stock_balances')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)
                ->whereNotNull('minimum')->whereColumn('quantity', '<=', 'minimum')->count(),
            'stocktakes' => DB::table('inv_stocktakes')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)->where('status', 'BERJALAN')->count(),
            'categories' => array_slice($this->group($tenantId, $organizations, 'kategori', ['lembaga' => null, 'kategori' => null, 'gedung' => null], 'value', $books), 0, 10),
            'organizations' => $this->group($tenantId, $organizations, 'lembaga', ['lembaga' => null, 'kategori' => null, 'gedung' => null], 'label', $books),
            'activity' => [
                'receipts' => count($receipts),
                'received_items' => $receipts === [] ? 0 : (int) DB::table('inv_assets')->whereIn('receipt_id', $receipts)
                    ->sum(DB::raw('qty_good + qty_minor + qty_major')),
                'transfers' => DB::table('inv_transfers as t')->join('inv_transfer_items as i', 'i.transfer_id', '=', 't.id')
                    ->join('inv_assets as a', 'a.id', '=', 'i.asset_id')->where('t.tenant_id', $tenantId)->whereIn('a.organization_id', $organizations)
                    ->where('t.moved_on', '>=', $since)->distinct()->count('t.id'),
                'loans' => $loans()->whereNotNull('loaned_on')->where('loaned_on', '>=', $since)->count(),
                'damages' => DB::table('inv_damage_reports')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizations)
                    ->where('status', 'DITERIMA')->where('decided_at', '>=', $sinceAt)->count(),
                'maintenances' => (int) $maintenance->count,
                'maintenance_cost' => (int) $maintenance->cost,
                'writeoffs' => (int) $writeoffs->count,
                'writeoff_value' => (int) $writeoffs->value,
            ],
        ];
    }

    /**
     * Ringkasan aset untuk semua pengelompokan (§13.3).
     *
     * @param  list<string>  $organizations
     * @param  SummaryFilters  $filters
     * @return array{totals: Totals, groups: array<string, list<GroupRow>>}
     */
    public function summary(string $tenantId, array $organizations, array $filters): array
    {
        $groups = [];
        $books = $this->bookRows($this->filtered($tenantId, $organizations, $filters));

        foreach (array_keys(self::GROUPS) as $group) {
            $groups[$group] = $this->group($tenantId, $organizations, $group, $filters, 'label', $books);
        }

        return ['totals' => $this->totals($this->filtered($tenantId, $organizations, $filters), $books), 'groups' => $groups];
    }

    /**
     * Gedung (lokasi tingkat Gedung) yang menampung aset dalam cakupan.
     *
     * @param  list<string>  $organizations
     * @return list<array{value: string, label: string}>
     */
    public function buildingOptions(string $tenantId, array $organizations): array
    {
        $rooms = array_values(array_map('strval', $this->owned($tenantId, $organizations)->distinct()->pluck('location_id')->all()));
        $buildings = [];

        foreach ($this->roomBuildings($rooms) as $building) {
            $buildings[$building['id']] = $building['name'];
        }

        asort($buildings);

        return array_map(fn (string $id, string $name): array => ['value' => $id, 'label' => $name], array_keys($buildings), $buildings);
    }

    /**
     * Kategori aset yang dipakai aset dalam cakupan.
     *
     * @param  list<string>  $organizations
     * @return list<array{value: string, label: string}>
     */
    public function categoryOptions(string $tenantId, array $organizations): array
    {
        $ids = $this->owned($tenantId, $organizations)->distinct()->pluck('category_id')->all();

        return array_values(DB::table('inv_categories')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all());
    }

    /** Kolom tahun paling banyak di rekap per tahun perolehan (§21.5). */
    public const YEAR_RECAP_MAX_YEARS = 30;

    /**
     * Jumlah barang inventaris per tahun perolehan (PRD-013 §21.5, OD-IV-76): baris = nama barang per kategori (nama
     * dicocokkan tanpa membedakan huruf besar/kecil & spasi), kolom = tahun masuk. Aset dimiliki saja (§13.1).
     *
     * @return array{years: list<int>, groups: list<array{category: string, rows: list<array{name: string, counts: array<int, int>, total: int}>, totals: array<int, int>, total: int}>, totals: array<int, int>, total: int, first_year: int|null}
     */
    public function yearRecap(string $tenantId, string $organizationId, ?string $categoryId, ?int $from, ?int $to): array
    {
        $base = $this->owned($tenantId, [$organizationId])->when($categoryId !== null, fn (Builder $query) => $query->where('category_id', $categoryId));
        $firstYear = (clone $base)->min(DB::raw('extract(year from acquired_on)::int'));
        $firstYear = $firstYear === null ? null : (int) $firstYear;
        $thisYear = (int) BusinessClock::today()->format('Y');
        $to = $to === null ? $thisYear : min($to, $thisYear);
        $from = $from ?? ($firstYear ?? $to);
        $from = max($from, $to - self::YEAR_RECAP_MAX_YEARS + 1);
        $years = $from <= $to ? range($from, $to) : [];

        $categoryNames = DB::table('inv_categories')->where('tenant_id', $tenantId)->pluck('name', 'id')->all();
        $rows = (clone $base)
            ->whereRaw('extract(year from acquired_on)::int between ? and ?', [$from, $to])
            ->selectRaw("category_id, lower(regexp_replace(btrim(name), '\\s+', ' ', 'g')) as name_key, min(name) as name, extract(year from acquired_on)::int as year, sum(qty_good + qty_minor + qty_major) as items")
            ->groupBy('category_id', 'name_key', 'year')
            ->get();

        /** @var array<string, array<string, array{name: string, counts: array<int, int>, total: int}>> $tree */
        $tree = [];

        foreach ($rows as $row) {
            $category = (string) ($categoryNames[(string) $row->category_id] ?? '—');
            $key = (string) $row->name_key;
            $tree[$category][$key] ??= ['name' => (string) $row->name, 'counts' => array_fill_keys($years, 0), 'total' => 0];
            $tree[$category][$key]['counts'][(int) $row->year] += (int) $row->items;
            $tree[$category][$key]['total'] += (int) $row->items;
        }

        uksort($tree, 'strnatcasecmp');
        $groups = [];
        $totals = array_fill_keys($years, 0);

        foreach ($tree as $category => $items) {
            uasort($items, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
            $groupTotals = array_fill_keys($years, 0);

            foreach ($items as $item) {
                foreach ($item['counts'] as $year => $count) {
                    $groupTotals[$year] += $count;
                    $totals[$year] += $count;
                }
            }

            $groups[] = ['category' => $category, 'rows' => array_values($items), 'totals' => $groupTotals, 'total' => array_sum($groupTotals)];
        }

        return ['years' => $years, 'groups' => $groups, 'totals' => $totals, 'total' => array_sum($totals), 'first_year' => $firstYear];
    }

    /**
     * Aset dimiliki dalam lembaga terpilih.
     *
     * @param  list<string>  $organizations
     */
    private function owned(string $tenantId, array $organizations): Builder
    {
        return DB::table('inv_assets')->where('tenant_id', $tenantId)
            ->whereIn('organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
            ->whereIn('status', array_map(fn (AssetStatus $status): string => $status->value, self::OWNED));
    }

    /**
     * @param  list<string>  $organizations
     * @param  SummaryFilters  $filters
     */
    private function filtered(string $tenantId, array $organizations, array $filters): Builder
    {
        $query = $this->owned($tenantId, $organizations);

        if ($filters['kategori'] !== null) {
            $query->where('category_id', $filters['kategori']);
        }

        if ($filters['gedung'] !== null) {
            $query->whereIn('location_id', $this->roomsUnder($filters['gedung']));
        }

        return $query;
    }

    /**
     * @param  list<BookRow>  $books
     * @return Totals
     */
    private function totals(Builder $query, array $books): array
    {
        /** @var object{codes: int|string, items: int|string|null, good: int|string|null, minor: int|string|null, major: int|string|null, value: int|string|null, no_value: int|string} $row */
        $row = $query->selectRaw(self::aggregates())->first();

        return ['book' => array_sum(array_column($books, 'book'))] + self::numbers($row);
    }

    /**
     * Nilai buku tiap aset dalam cakupan beserta kunci pengelompokannya (IV-14b §18.7).
     *
     * @return list<BookRow>
     */
    private function bookRows(Builder $query): array
    {
        $assets = Asset::hydrate(array_map(fn (object $row): array => (array) $row, $query->get()->all()));
        $books = $this->bookValues->bookMap(array_values($assets->all()));
        $rows = [];

        foreach ($assets as $asset) {
            if (! isset($books[$asset->id])) {
                continue;
            }

            $rows[] = [
                'lembaga' => $asset->organization_id,
                'kategori' => $asset->category_id,
                'lokasi' => $asset->location_id,
                'sumber' => $asset->acquisition_source->value,
                'tahun' => $asset->acquired_on->format('Y'),
                'book' => $books[$asset->id],
            ];
        }

        return $rows;
    }

    /**
     * Satu pengelompokan; diurut menurut label (atau nilai terbesar untuk "value").
     *
     * @param  list<string>  $organizations
     * @param  SummaryFilters  $filters
     * @param  list<BookRow>  $books
     * @return list<GroupRow>
     */
    private function group(string $tenantId, array $organizations, string $group, array $filters, string $order = 'label', array $books = []): array
    {
        $bookByKey = [];

        foreach ($books as $book) {
            $bookByKey[$book[$group] ?? ''] = ($bookByKey[$book[$group] ?? ''] ?? 0) + $book['book'];
        }

        $column = match ($group) {
            'lembaga' => 'organization_id',
            'kategori' => 'category_id',
            'lokasi' => 'location_id',
            'sumber' => 'acquisition_source',
            default => 'extract(year from acquired_on)::int',
        };

        $rows = $this->filtered($tenantId, $organizations, $filters)
            ->selectRaw($column.' as key, '.self::aggregates())
            ->groupByRaw($column)
            ->get();

        $keys = array_values($rows->pluck('key')->map(fn (mixed $key): string => (string) $key)->all());
        $labels = match ($group) {
            'lembaga' => DB::table('organizations')->whereIn('id', $keys)->pluck('name', 'id')->all(),
            'kategori' => DB::table('inv_categories')->whereIn('id', $keys)->pluck('name', 'id')->all(),
            'lokasi' => $this->roomPaths($keys),
            'sumber' => array_combine($keys, array_map(fn (string $key): string => AcquisitionSource::tryFrom($key)?->label() ?? $key, $keys)),
            default => array_combine($keys, $keys),
        };

        $result = [];

        foreach ($rows as $row) {
            $key = (string) $row->key;
            $result[] = ['key' => $key, 'label' => (string) ($labels[$key] ?? '—'), 'book' => $bookByKey[$key] ?? 0] + self::numbers($row);
        }

        usort($result, fn (array $a, array $b): int => $order === 'value'
            ? ($b['value'] <=> $a['value'] ?: strcmp($a['label'], $b['label']))
            : ($group === 'tahun' ? strcmp($b['label'], $a['label']) : strnatcasecmp($a['label'], $b['label'])));

        return $result;
    }

    /** @return literal-string */
    private static function aggregates(): string
    {
        return 'count(*) as codes, coalesce(sum(qty_good + qty_minor + qty_major), 0) as items, coalesce(sum(qty_good), 0) as good, '
            .'coalesce(sum(qty_minor), 0) as minor, coalesce(sum(qty_major), 0) as major, '
            .'coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0) as value, count(*) filter (where unit_value is null) as no_value';
    }

    /** @return array{codes: int, items: int, good: int, minor: int, major: int, value: int, no_value: int} */
    private static function numbers(object $row): array
    {
        return [
            'codes' => (int) ($row->codes ?? 0),
            'items' => (int) ($row->items ?? 0),
            'good' => (int) ($row->good ?? 0),
            'minor' => (int) ($row->minor ?? 0),
            'major' => (int) ($row->major ?? 0),
            'value' => (int) ($row->value ?? 0),
            'no_value' => (int) ($row->no_value ?? 0),
        ];
    }

    /**
     * Ruangan di bawah satu gedung (langsung atau lewat lantai).
     *
     * @return list<string>
     */
    private function roomsUnder(string $buildingId): array
    {
        $floors = DB::table('inv_locations')->where('parent_id', $buildingId)->pluck('id')->all();

        return array_values(array_map('strval', DB::table('inv_locations')->where('level', 'RUANGAN')
            ->where(fn (Builder $query) => $query->where('parent_id', $buildingId)->orWhereIn('parent_id', $floors === [] ? ['00000000-0000-0000-0000-000000000000'] : $floors))
            ->pluck('id')->all()));
    }

    /**
     * Jalur "Gedung › Lantai › Ruangan" per ruangan.
     *
     * @param  list<string>  $roomIds
     * @return array<string, string>
     */
    private function roomPaths(array $roomIds): array
    {
        $locations = $this->ancestry($roomIds);
        $paths = [];

        foreach ($roomIds as $roomId) {
            $names = [];
            $current = $locations[$roomId] ?? null;

            while ($current !== null) {
                array_unshift($names, $current->name);
                $current = $current->parent_id === null ? null : ($locations[$current->parent_id] ?? null);
            }

            $paths[$roomId] = implode(' › ', $names);
        }

        return $paths;
    }

    /**
     * Gedung tiap ruangan.
     *
     * @param  list<string>  $roomIds
     * @return list<array{id: string, name: string}>
     */
    private function roomBuildings(array $roomIds): array
    {
        $locations = $this->ancestry($roomIds);
        $buildings = [];

        foreach ($roomIds as $roomId) {
            $current = $locations[$roomId] ?? null;

            while ($current !== null && $current->parent_id !== null) {
                $current = $locations[$current->parent_id] ?? null;
            }

            if ($current !== null) {
                $buildings[$current->id] = ['id' => (string) $current->id, 'name' => (string) $current->name];
            }
        }

        return array_values($buildings);
    }

    /**
     * Lokasi ruangan beserta induknya (paling banyak 3 tingkat).
     *
     * @param  list<string>  $roomIds
     * @return array<string, object{id: string, parent_id: string|null, name: string}>
     */
    private function ancestry(array $roomIds): array
    {
        $found = [];
        $pending = array_values(array_unique($roomIds));

        for ($level = 0; $level < 3 && $pending !== []; $level++) {
            $rows = DB::table('inv_locations')->whereIn('id', $pending)->get(['id', 'parent_id', 'name']);
            $pending = [];

            foreach ($rows as $row) {
                /** @var object{id: string, parent_id: string|null, name: string} $row */
                $found[(string) $row->id] = $row;

                if ($row->parent_id !== null && ! isset($found[(string) $row->parent_id])) {
                    $pending[] = (string) $row->parent_id;
                }
            }
        }

        return $found;
    }
}
