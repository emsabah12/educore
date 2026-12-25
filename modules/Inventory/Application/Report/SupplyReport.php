<?php

namespace Modules\Inventory\Application\Report;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Rekap barang habis pakai per periode (PRD-013 §13.6, IV-9c). Jumlah di `inv_stock_movements.quantity` bertanda
 * (masuk +, keluar −), jadi saldo awal = jumlah gerakan sebelum periode dan saldo akhir = saldo awal + gerakan periode.
 *
 * @phpstan-type SupplyRow array{organization: string, warehouse: string, supply: string, category: string, unit: string, opening: int, in: int, out: int, adjust: int, closing: int, minimum: int|null, low: bool}
 * @phpstan-type UsageRow array{organization: string, recipient: string, supply: string, unit: string, quantity: int, issues: int}
 * @phpstan-type MovementRow array{date: string, organization: string, warehouse: string, supply: string, unit: string, type: string, quantity: int, balance_after: int, document: string}
 * @phpstan-type SupplyFilters array{lembaga: string|null, gudang: string|null, kategori: string|null}
 */
final class SupplyReport
{
    /** Baris rincian yang dikirim ke layar; unduhan .xlsx memuat semuanya. */
    public const SCREEN_MOVEMENTS = 200;

    /**
     * @param  list<string>  $organizations
     * @param  SupplyFilters  $filters
     * @return array{rows: list<SupplyRow>, totals: array{in: int, out: int, adjust: int}, usage: list<UsageRow>, movements: list<MovementRow>, movement_count: int}
     */
    public function build(string $tenantId, array $organizations, array $filters, ReportPeriod $period, ?int $movementLimit = self::SCREEN_MOVEMENTS): array
    {
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $in = [StockMovementType::In->value, StockMovementType::InVoided->value];
        $out = [StockMovementType::Out->value, StockMovementType::Handed->value, StockMovementType::OutVoided->value];

        $aggregates = $this->movements($tenantId, $organizations, $filters)
            ->where('m.happened_on', '<=', $to)
            ->groupBy('m.organization_id', 'm.location_id', 'm.supply_id')
            ->selectRaw('m.organization_id, m.location_id, m.supply_id, '
                .'coalesce(sum(m.quantity) filter (where m.happened_on < ?), 0) as opening, '
                .'coalesce(sum(m.quantity) filter (where m.happened_on >= ? and m.type in (?, ?)), 0) as moved_in, '
                .'coalesce(sum(m.quantity) filter (where m.happened_on >= ? and m.type in (?, ?, ?)), 0) as moved_out, '
                .'coalesce(sum(m.quantity) filter (where m.happened_on >= ? and m.type = ?), 0) as adjusted', [$from, $from, ...$in, $from, ...$out, $from, StockMovementType::Adjustment->value])
            ->get();

        $names = $this->names($aggregates->pluck('organization_id')->all(), $aggregates->pluck('location_id')->all(), $aggregates->pluck('supply_id')->all());
        $minimums = DB::table('inv_stock_balances')->where('tenant_id', $tenantId)->whereNotNull('minimum')
            ->get(['organization_id', 'location_id', 'supply_id', 'minimum'])
            ->mapWithKeys(fn (object $row): array => [$row->organization_id.'|'.$row->location_id.'|'.$row->supply_id => (int) $row->minimum])->all();

        $rows = [];

        foreach ($aggregates as $row) {
            $opening = (int) $row->opening;
            $movedIn = (int) $row->moved_in;
            $movedOut = -(int) $row->moved_out;
            $adjusted = (int) $row->adjusted;

            if ($opening === 0 && $movedIn === 0 && $movedOut === 0 && $adjusted === 0) {
                continue;
            }

            // IV-11 (§15.4): Penyesuaian opname kolom sendiri.
            $closing = $opening + $movedIn - $movedOut + $adjusted;
            $minimum = $minimums[$row->organization_id.'|'.$row->location_id.'|'.$row->supply_id] ?? null;
            $supply = $names['supplies'][(string) $row->supply_id] ?? ['name' => '—', 'unit' => '', 'category' => '—'];
            $rows[] = [
                'organization' => $names['organizations'][(string) $row->organization_id] ?? '—',
                'warehouse' => $names['locations'][(string) $row->location_id] ?? '—',
                'supply' => $supply['name'],
                'category' => $supply['category'],
                'unit' => $supply['unit'],
                'opening' => $opening,
                'in' => $movedIn,
                'out' => $movedOut,
                'adjust' => $adjusted,
                'closing' => $closing,
                'minimum' => $minimum,
                'low' => $minimum !== null && $closing <= $minimum,
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['organization'], $a['warehouse'], $a['supply']] <=> [$b['organization'], $b['warehouse'], $b['supply']]);

        return [
            'rows' => $rows,
            'totals' => ['in' => array_sum(array_column($rows, 'in')), 'out' => array_sum(array_column($rows, 'out')), 'adjust' => array_sum(array_column($rows, 'adjust'))],
            'usage' => $this->usage($tenantId, $organizations, $filters, $from, $to),
            'movements' => $this->detail($tenantId, $organizations, $filters, $from, $to, $movementLimit),
            'movement_count' => $this->movements($tenantId, $organizations, $filters)->whereBetween('m.happened_on', [$from, $to])->count(),
        ];
    }

    /**
     * Gudang tempat stok lembaga dalam cakupan (pilihan saringan).
     *
     * @param  list<string>  $organizations
     * @return list<array{value: string, label: string}>
     */
    public function warehouseOptions(string $tenantId, array $organizations): array
    {
        $ids = DB::table('inv_stock_movements')->where('tenant_id', $tenantId)->whereIn('organization_id', self::nonEmpty($organizations))->distinct()->pluck('location_id')->all();

        return array_values(DB::table('inv_locations')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all());
    }

    /** @return list<array{value: string, label: string}> */
    public function categoryOptions(string $tenantId): array
    {
        return array_values(DB::table('inv_categories')->where('tenant_id', $tenantId)->where('kind', 'HABIS_PAKAI')->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all());
    }

    /**
     * @param  list<string>  $organizations
     * @param  SupplyFilters  $filters
     */
    private function movements(string $tenantId, array $organizations, array $filters): Builder
    {
        $query = DB::table('inv_stock_movements as m')->where('m.tenant_id', $tenantId)->whereIn('m.organization_id', self::nonEmpty($organizations));

        if ($filters['gudang'] !== null) {
            $query->where('m.location_id', $filters['gudang']);
        }

        if ($filters['kategori'] !== null) {
            $query->whereIn('m.supply_id', DB::table('inv_supplies')->where('category_id', $filters['kategori'])->select('id'));
        }

        return $query;
    }

    /**
     * Pemakaian: barang keluar per penerima (barang keluar yang tidak dibatalkan; nama penerima tanpa keperluan).
     *
     * @param  list<string>  $organizations
     * @param  SupplyFilters  $filters
     * @return list<UsageRow>
     */
    private function usage(string $tenantId, array $organizations, array $filters, string $from, string $to): array
    {
        $rows = $this->movements($tenantId, $organizations, $filters)
            ->join('inv_stock_issues as i', 'i.id', '=', 'm.issue_id')
            ->leftJoin('memberships as ms', 'ms.id', '=', 'i.recipient_id')
            ->leftJoin('persons as p', 'p.id', '=', 'ms.person_id')
            ->whereNull('i.voided_at')
            ->whereIn('m.type', [StockMovementType::Out->value, StockMovementType::Handed->value])
            ->whereBetween('i.issued_on', [$from, $to])
            ->groupBy('m.organization_id', 'm.supply_id', DB::raw('coalesce(p.name, i.recipient_name)'))
            ->selectRaw('m.organization_id, m.supply_id, coalesce(p.name, i.recipient_name) as recipient, -sum(m.quantity) as quantity, count(distinct i.id) as issues')
            ->get();

        $names = $this->names($rows->pluck('organization_id')->all(), [], $rows->pluck('supply_id')->all());
        $result = [];

        foreach ($rows as $row) {
            $supply = $names['supplies'][(string) $row->supply_id] ?? ['name' => '—', 'unit' => '', 'category' => '—'];
            $result[] = [
                'organization' => $names['organizations'][(string) $row->organization_id] ?? '—',
                'recipient' => (string) ($row->recipient ?? '—'),
                'supply' => $supply['name'],
                'unit' => $supply['unit'],
                'quantity' => (int) $row->quantity,
                'issues' => (int) $row->issues,
            ];
        }

        usort($result, fn (array $a, array $b): int => [$a['organization'], $a['recipient'], $a['supply']] <=> [$b['organization'], $b['recipient'], $b['supply']]);

        return $result;
    }

    /**
     * Rincian gerakan periode, terlama dulu.
     *
     * @param  list<string>  $organizations
     * @param  SupplyFilters  $filters
     * @return list<MovementRow>
     */
    private function detail(string $tenantId, array $organizations, array $filters, string $from, string $to, ?int $limit): array
    {
        $query = $this->movements($tenantId, $organizations, $filters)
            ->leftJoin('inv_receipts as r', 'r.id', '=', 'm.receipt_id')
            ->leftJoin('inv_stock_issues as i', 'i.id', '=', 'm.issue_id')
            ->leftJoin('memberships as ms', 'ms.id', '=', 'i.recipient_id')
            ->leftJoin('persons as p', 'p.id', '=', 'ms.person_id')
            ->whereBetween('m.happened_on', [$from, $to])
            ->orderBy('m.happened_on')->orderBy('m.created_at')
            ->select(['m.happened_on', 'm.organization_id', 'm.location_id', 'm.supply_id', 'm.type', 'm.quantity', 'm.balance_after', 'r.document_number', DB::raw('coalesce(p.name, i.recipient_name) as recipient')]);

        if ($limit !== null) {
            $query->limit($limit);
        }

        $rows = $query->get();
        $names = $this->names($rows->pluck('organization_id')->all(), $rows->pluck('location_id')->all(), $rows->pluck('supply_id')->all());
        $result = [];

        foreach ($rows as $row) {
            $supply = $names['supplies'][(string) $row->supply_id] ?? ['name' => '—', 'unit' => '', 'category' => '—'];
            $result[] = [
                'date' => (string) $row->happened_on,
                'organization' => $names['organizations'][(string) $row->organization_id] ?? '—',
                'warehouse' => $names['locations'][(string) $row->location_id] ?? '—',
                'supply' => $supply['name'],
                'unit' => $supply['unit'],
                'type' => StockMovementType::tryFrom((string) $row->type)?->label() ?? (string) $row->type,
                'quantity' => (int) $row->quantity,
                'balance_after' => (int) $row->balance_after,
                'document' => $row->document_number !== null ? 'Nota '.$row->document_number : ($row->recipient !== null ? 'Penerima: '.$row->recipient : ''),
            ];
        }

        return $result;
    }

    /**
     * @param  array<mixed>  $organizationIds
     * @param  array<mixed>  $locationIds
     * @param  array<mixed>  $supplyIds
     * @return array{organizations: array<string, string>, locations: array<string, string>, supplies: array<string, array{name: string, unit: string, category: string}>}
     */
    private function names(array $organizationIds, array $locationIds, array $supplyIds): array
    {
        $supplies = [];

        foreach (DB::table('inv_supplies as s')->leftJoin('inv_categories as c', 'c.id', '=', 's.category_id')
            ->whereIn('s.id', array_unique($supplyIds))->get(['s.id', 's.name', 's.unit', 'c.name as category']) as $row) {
            $supplies[(string) $row->id] = ['name' => (string) $row->name, 'unit' => (string) $row->unit, 'category' => (string) ($row->category ?? '—')];
        }

        return [
            'organizations' => array_map('strval', DB::table('organizations')->whereIn('id', array_unique($organizationIds))->pluck('name', 'id')->all()),
            'locations' => array_map('strval', DB::table('inv_locations')->whereIn('id', array_unique($locationIds))->pluck('name', 'id')->all()),
            'supplies' => $supplies,
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private static function nonEmpty(array $ids): array
    {
        return $ids === [] ? ['00000000-0000-0000-0000-000000000000'] : $ids;
    }
}
