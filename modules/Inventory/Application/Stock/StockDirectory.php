<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Daftar stok & kartu stok barang habis pakai (PRD-013 §8.2). Hak lihat: `inventory.items.view` di lembaga pemilik
 * stok, atau PIC aktif ruangan Gudang tempat stok itu (aturan PIC §6.4).
 */
final class StockDirectory
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    /** Ada stok yang boleh dilihat pengguna ini (izin lihat di lembaga mana pun, atau PIC). */
    public function canBrowse(): bool
    {
        return $this->authorization->visibleNodeIds(InventoryAccess::VIEW) !== [] || $this->assets->picRoomIds() !== [];
    }

    /**
     * @param  array{q: string, gudang: string|null, kategori: string|null, lembaga: string|null, menipis: bool}  $filters
     * @return array{rows: list<array{id: string, supply: string, unit: string, category: string, warehouse: string, organization: string, quantity: int, minimum: int|null, low: bool, updated_at: string|null}>, page: array{current: int, last: int, total: int}}
     */
    public function list(string $tenantId, array $filters, int $page): array
    {
        $query = $this->visible($tenantId)
            ->join('inv_supplies as s', 's.id', '=', 'b.supply_id')
            ->join('inv_categories as c', 'c.id', '=', 's.category_id')
            ->join('inv_locations as l', 'l.id', '=', 'b.location_id')
            ->join('organizations as o', 'o.id', '=', 'b.organization_id');

        if ($filters['q'] !== '') {
            $query->whereRaw('s.name ILIKE ?', ['%'.addcslashes($filters['q'], '%_\\').'%']);
        }

        foreach (['gudang' => 'b.location_id', 'kategori' => 's.category_id', 'lembaga' => 'b.organization_id'] as $key => $column) {
            if ($filters[$key] !== null) {
                $query->where($column, $filters[$key]);
            }
        }

        // IV-4c: hanya yang menipis (saldo ≤ minimum).
        if ($filters['menipis']) {
            $query->whereNotNull('b.minimum')->whereColumn('b.quantity', '<=', 'b.minimum');
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $rows = $query
            ->orderBy('s.name')
            ->orderBy('l.name')
            ->forPage($current, self::PER_PAGE)
            ->get(['b.id', 's.name as supply', 's.unit', 'c.name as category', 'l.name as warehouse', 'o.name as organization', 'b.quantity', 'b.minimum', 'b.updated_at']);

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'supply' => (string) $row->supply,
                'unit' => (string) $row->unit,
                'category' => (string) $row->category,
                'warehouse' => (string) $row->warehouse,
                'organization' => (string) $row->organization,
                'quantity' => (int) $row->quantity,
                'minimum' => $row->minimum === null ? null : (int) $row->minimum,
                'low' => $row->minimum !== null && (int) $row->quantity <= (int) $row->minimum,
                'updated_at' => $row->updated_at === null ? null : (string) $row->updated_at,
            ];
        }

        return ['rows' => $result, 'page' => ['current' => $current, 'last' => $last, 'total' => $total]];
    }

    /**
     * Pilihan saringan: gudang & lembaga yang punya stok terlihat.
     *
     * @return array{warehouses: list<array{value: string, label: string}>, organizations: list<array{value: string, label: string}>}
     */
    public function filterOptions(string $tenantId): array
    {
        $warehouses = $this->visible($tenantId)->join('inv_locations as l', 'l.id', '=', 'b.location_id')
            ->distinct()->orderBy('l.name')->get(['l.id', 'l.name']);
        $organizations = $this->visible($tenantId)->join('organizations as o', 'o.id', '=', 'b.organization_id')
            ->distinct()->orderBy('o.name')->get(['o.id', 'o.name']);

        return [
            'warehouses' => array_values($warehouses->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all()),
            'organizations' => array_values($organizations->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all()),
        ];
    }

    /**
     * Kartu stok satu barang di satu gudang: riwayat terbaru dulu dengan saldo sesudahnya. Null bila tidak boleh
     * dilihat (controller → 404).
     *
     * @return array{balance: array{id: string, supply: string, unit: string, category: string, warehouse: string, organization: string, organization_id: string, quantity: int, minimum: int|null, low: bool}, movements: list<array{id: string, type: string, type_label: string, quantity: int, balance_after: int, happened_on: string, unit_price: int|null, receipt: array{id: string, document_number: string|null}|null, issue_id: string|null, actor: string|null}>}|null
     */
    public function card(string $tenantId, string $balanceId): ?array
    {
        $balance = $this->visible($tenantId)
            ->join('inv_supplies as s', 's.id', '=', 'b.supply_id')
            ->join('inv_categories as c', 'c.id', '=', 's.category_id')
            ->join('inv_locations as l', 'l.id', '=', 'b.location_id')
            ->join('organizations as o', 'o.id', '=', 'b.organization_id')
            ->where('b.id', $balanceId)
            ->first(['b.id', 'b.organization_id', 'b.location_id', 'b.supply_id', 'b.quantity', 'b.minimum', 's.name as supply', 's.unit', 'c.name as category', 'l.name as warehouse', 'o.name as organization']);

        if ($balance === null) {
            return null;
        }

        $rows = DB::table('inv_stock_movements as m')
            ->leftJoin('inv_receipts as r', 'r.id', '=', 'm.receipt_id')
            ->leftJoin('inv_supply_counts as sc', 'sc.id', '=', 'm.supply_count_id')
            ->leftJoin('memberships as mb', 'mb.id', '=', 'm.created_by')
            ->leftJoin('persons as p', 'p.id', '=', 'mb.person_id')
            ->where('m.organization_id', $balance->organization_id)
            ->where('m.location_id', $balance->location_id)
            ->where('m.supply_id', $balance->supply_id)
            ->orderByDesc('m.happened_on')
            ->orderByDesc('m.id')
            ->limit(200)
            ->get(['m.id', 'm.type', 'm.quantity', 'm.balance_after', 'm.happened_on', 'm.unit_price', 'r.id as receipt_id', 'r.document_number', 'm.issue_id', 'p.name as actor', 'sc.id as count_id', 'sc.number as count_number']);

        $movements = [];

        foreach ($rows as $row) {
            $type = StockMovementType::from((string) $row->type);
            $movements[] = [
                'id' => (string) $row->id,
                'type' => $type->value,
                'type_label' => $type->label(),
                'quantity' => (int) $row->quantity,
                'balance_after' => (int) $row->balance_after,
                'happened_on' => (string) $row->happened_on,
                'unit_price' => $row->unit_price === null ? null : (int) $row->unit_price,
                'receipt' => $row->receipt_id === null ? null : ['id' => (string) $row->receipt_id, 'document_number' => $row->document_number === null ? null : (string) $row->document_number],
                'issue_id' => $row->issue_id === null ? null : (string) $row->issue_id,
                // IV-11: penyesuaian dari sesi hitung stok.
                'supply_count' => $row->count_id === null ? null : ['id' => (string) $row->count_id, 'number' => (string) $row->count_number],
                'actor' => $row->actor === null ? null : (string) $row->actor,
            ];
        }

        return [
            'balance' => [
                'id' => (string) $balance->id,
                'supply' => (string) $balance->supply,
                'unit' => (string) $balance->unit,
                'category' => (string) $balance->category,
                'warehouse' => (string) $balance->warehouse,
                'organization' => (string) $balance->organization,
                'organization_id' => (string) $balance->organization_id,
                'quantity' => (int) $balance->quantity,
                'minimum' => $balance->minimum === null ? null : (int) $balance->minimum,
                'low' => $balance->minimum !== null && (int) $balance->quantity <= (int) $balance->minimum,
            ],
            'movements' => $movements,
        ];
    }

    /**
     * Jumlah baris stok menipis (saldo ≤ minimum) di lembaga-lembaga ini, untuk kartu Beranda (IV-4c).
     *
     * @param  list<string>  $organizationIds
     */
    public function lowCount(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : DB::table('inv_stock_balances')
            ->where('tenant_id', $tenantId)
            ->whereIn('organization_id', $organizationIds)
            ->whereNotNull('minimum')
            ->whereColumn('quantity', '<=', 'minimum')
            ->count();
    }

    /** Saldo yang boleh dilihat: lembaga pemilik dalam cakupan izin lihat, atau gudang yang di-PIC-i. */
    private function visible(string $tenantId): Builder
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->assets->picRoomIds();

        return DB::table('inv_stock_balances as b')
            ->where('b.tenant_id', $tenantId)
            ->where(function (Builder $where) use ($organizations, $rooms): void {
                $where->whereRaw('false');

                if ($organizations !== []) {
                    $where->orWhereIn('b.organization_id', $organizations);
                }

                if ($rooms !== []) {
                    $where->orWhereIn('b.location_id', $rooms);
                }
            });
    }
}
