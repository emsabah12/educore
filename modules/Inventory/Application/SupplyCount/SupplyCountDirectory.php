<?php

namespace Modules\Inventory\Application\SupplyCount;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use stdClass;

/**
 * Bacaan sesi hitung stok barang habis pakai (PRD-013 IV-11 §15).
 *
 * Hitung buta (OD-IV-51): `sheet()` untuk penghitung tidak memuat saldo sistem maupun selisih. `review()` (petugas,
 * sebelum ditutup) dan `result()` (sesudah ditutup) memuatnya.
 *
 * @phpstan-type CountRow array{id: string, number: string, organization_id: string, organization: string, warehouse_id: string, warehouse: string, status: string, started_on: string, note: string|null, items: int, counted: int, done: bool, closed_at: string|null, cancel_reason: string|null}
 * @phpstan-type SheetItem array{id: string, supply: string, unit: string, category: string, counted_qty: int|null, note: string|null, counted_by: string|null, added: bool}
 * @phpstan-type ReviewItem array{id: string, supply: string, unit: string, counted_qty: int|null, system_qty: int|null, difference: int|null, current: int, after: int, capped: bool, adjustment: int|null}
 */
final class SupplyCountDirectory
{
    public const RUNNING = 'BERJALAN';

    public const CLOSED = 'DITUTUP';

    public const CANCELLED = 'DIBATALKAN';

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    public function find(string $tenantId, string $id): ?stdClass
    {
        return Str::isUuid($id) ? DB::table('inv_supply_counts')->where('tenant_id', $tenantId)->where('id', $id)->first() : null;
    }

    public function canView(stdClass $count): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, (string) $count->organization_id)
            || in_array((string) $count->warehouse_id, $this->assets->picRoomIds(), true);
    }

    public function canManage(stdClass $count): bool
    {
        return $this->authorization->allows(InventoryAccess::MANAGE, (string) $count->organization_id);
    }

    /** Petugas lembaga itu atau PIC aktif ruangan gudang (OD-IV-52). */
    public function canFill(stdClass $count): bool
    {
        return $this->canManage($count) || in_array((string) $count->warehouse_id, $this->assets->picRoomIds(), true);
    }

    /**
     * Sesi yang boleh dilihat: lembaga dengan izin lihat atau gudang yang di-PIC-i. Berjalan dulu, lalu 30 terakhir.
     *
     * @return list<CountRow>
     */
    public function list(string $tenantId): array
    {
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->assets->picRoomIds();

        if ($nodes === [] && $rooms === []) {
            return [];
        }

        $rows = $this->base($tenantId)
            ->where(function ($query) use ($nodes, $rooms): void {
                if ($nodes !== []) {
                    $query->whereIn('c.organization_id', $nodes);
                }

                if ($rooms !== []) {
                    $query->orWhereIn('c.warehouse_id', $rooms);
                }
            })
            ->orderByRaw("case when c.status = 'BERJALAN' then 0 else 1 end")->orderByDesc('c.created_at')
            ->limit(50)->get();

        return array_values(array_map(fn (stdClass $row): array => self::row($row), $rows->all()));
    }

    /**
     * @return CountRow
     */
    public function summary(stdClass $count): array
    {
        return self::row($this->base((string) $count->tenant_id)->where('c.id', $count->id)->firstOrFail());
    }

    /**
     * Lembar penghitung (tanpa saldo sistem).
     *
     * @return list<SheetItem>
     */
    public function sheet(stdClass $count): array
    {
        $result = [];

        foreach ($this->items((string) $count->id)->get() as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'supply' => (string) $row->supply,
                'unit' => (string) $row->unit,
                'category' => (string) $row->category,
                'counted_qty' => $row->counted_qty === null ? null : (int) $row->counted_qty,
                'note' => $row->note === null ? null : (string) $row->note,
                'counted_by' => $row->counter === null ? null : (string) $row->counter,
                'added' => (bool) $row->added,
            ];
        }

        return $result;
    }

    /**
     * @return SheetItem|null
     */
    public function sheetItem(stdClass $count, string $itemId): ?array
    {
        foreach ($this->sheet($count) as $item) {
            if ($item['id'] === $itemId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Tinjauan petugas sebelum ditutup, atau hasil sesudah ditutup. Selisih = jumlah fisik − saldo saat baris diisi;
     * saldo sesudah = saldo sekarang + selisih, dibatasi ≥ 0 (OD-IV-13).
     *
     * @return list<ReviewItem>
     */
    public function review(stdClass $count): array
    {
        $balances = DB::table('inv_stock_balances')->where('organization_id', $count->organization_id)->where('location_id', $count->warehouse_id)
            ->pluck('quantity', 'supply_id')->all();
        $result = [];

        foreach ($this->items((string) $count->id)->get() as $row) {
            $current = (int) ($balances[(string) $row->supply_id] ?? 0);
            $difference = $row->counted_qty === null ? null : (int) $row->counted_qty - (int) $row->system_qty;
            $after = $difference === null ? $current : max(0, $current + $difference);
            $result[] = [
                'id' => (string) $row->id,
                'supply' => (string) $row->supply,
                'unit' => (string) $row->unit,
                'counted_qty' => $row->counted_qty === null ? null : (int) $row->counted_qty,
                'system_qty' => $row->system_qty === null ? null : (int) $row->system_qty,
                'difference' => $difference,
                'current' => $current,
                'after' => $after,
                'capped' => $count->status === self::CLOSED ? (bool) $row->capped : ($difference !== null && $current + $difference < 0),
                'adjustment' => $row->adjustment === null ? null : (int) $row->adjustment,
            ];
        }

        return $result;
    }

    /**
     * Barang katalog aktif yang belum ada di lembar (untuk Tambah barang).
     *
     * @return list<array{value: string, label: string}>
     */
    public function addable(stdClass $count): array
    {
        return array_values(DB::table('inv_supplies')->where('tenant_id', $count->tenant_id)->where('is_active', true)
            ->whereNotIn('id', DB::table('inv_supply_count_items')->where('count_id', $count->id)->select('supply_id'))
            ->orderBy('name')->get(['id', 'name', 'unit'])
            ->map(fn (stdClass $row): array => ['value' => (string) $row->id, 'label' => "{$row->name} ({$row->unit})"])->all());
    }

    /**
     * Jumlah sesi berjalan di lembaga-lembaga ini (kartu Beranda petugas).
     *
     * @param  list<string>  $organizationIds
     */
    public function runningCount(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : DB::table('inv_supply_counts')->where('tenant_id', $tenantId)
            ->where('status', self::RUNNING)->whereIn('organization_id', $organizationIds)->count();
    }

    /**
     * Sesi berjalan di gudang yang di-PIC-i pengguna dan belum ditandai Selesai dihitung.
     *
     * @return list<string>
     */
    public function picPending(string $tenantId): array
    {
        $rooms = $this->assets->picRoomIds();

        return $rooms === [] ? [] : array_values(array_map('strval', DB::table('inv_supply_counts')->where('tenant_id', $tenantId)
            ->where('status', self::RUNNING)->whereIn('warehouse_id', $rooms)->whereNull('done_at')->orderBy('created_at')->pluck('id')->all()));
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_supply_counts as c')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->join('inv_locations as l', 'l.id', '=', 'c.warehouse_id')
            ->where('c.tenant_id', $tenantId)
            ->select(['c.*', 'o.name as organization', 'l.name as warehouse'])
            ->selectSub(fn ($sub) => $sub->from('inv_supply_count_items as i')->whereColumn('i.count_id', 'c.id')->selectRaw('count(*)'), 'item_total')
            ->selectSub(fn ($sub) => $sub->from('inv_supply_count_items as i')->whereColumn('i.count_id', 'c.id')->whereNotNull('i.counted_qty')->selectRaw('count(*)'), 'item_counted');
    }

    private function items(string $countId): Builder
    {
        return DB::table('inv_supply_count_items as i')
            ->join('inv_supplies as s', 's.id', '=', 'i.supply_id')
            ->join('inv_categories as k', 'k.id', '=', 's.category_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'i.counted_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.count_id', $countId)
            ->orderBy('s.name')
            ->select(['i.*', 's.name as supply', 's.unit', 'k.name as category', 'p.name as counter']);
    }

    /**
     * @return CountRow
     */
    private static function row(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'number' => (string) $row->number,
            'organization_id' => (string) $row->organization_id,
            'organization' => (string) $row->organization,
            'warehouse_id' => (string) $row->warehouse_id,
            'warehouse' => (string) $row->warehouse,
            'status' => (string) $row->status,
            'started_on' => (string) $row->started_on,
            'note' => $row->note === null ? null : (string) $row->note,
            'items' => (int) $row->item_total,
            'counted' => (int) $row->item_counted,
            'done' => $row->done_at !== null,
            'closed_at' => $row->closed_at === null ? null : (string) $row->closed_at,
            'cancel_reason' => $row->cancel_reason === null ? null : (string) $row->cancel_reason,
        ];
    }
}
