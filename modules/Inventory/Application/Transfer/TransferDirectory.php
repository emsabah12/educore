<?php

namespace Modules\Inventory\Application\Transfer;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Transfer\Transfer;

/**
 * Halaman Sarpras → Mutasi (PRD-013 §7.4): mutasi yang memuat minimal satu barang milik lembaga yang boleh dilihat
 * pengguna (`inventory.items.view`). Di detail, hanya barang lembaga itu yang tampil.
 */
final class TransferDirectory
{
    public const PER_PAGE = 25;

    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * @param  array{bulan: string|null, ruangan: string|null}  $filters
     * @return array{transfers: list<array{id: string, moved_on: string, to_location: string, items: int, actor: string|null, reason: string}>, page: array{current: int, last: int, total: int}}
     */
    public function list(string $tenantId, array $filters, int $page): array
    {
        $organizationIds = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);

        if ($organizationIds === []) {
            return ['transfers' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0]];
        }

        $query = DB::table('inv_transfers as t')
            ->join('inv_locations as l', 'l.id', '=', 't.to_location_id')
            ->leftJoin('memberships as m', 'm.id', '=', 't.created_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('t.tenant_id', $tenantId)
            ->whereExists(fn (Builder $items) => $this->visibleItems($items->selectRaw('1'), $organizationIds));

        if ($filters['bulan'] !== null) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $filters['bulan']);

            if ($month instanceof CarbonImmutable) {
                $query->whereBetween('t.moved_on', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);
            }
        }

        if ($filters['ruangan'] !== null) {
            $room = $filters['ruangan'];
            $query->where(fn (Builder $where) => $where
                ->where('t.to_location_id', $room)
                ->orWhereExists(fn (Builder $items) => $items->selectRaw('1')->from('inv_transfer_items as f')->whereColumn('f.transfer_id', 't.id')->where('f.from_location_id', $room)));
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);

        $rows = $query
            ->select(['t.id', 't.moved_on', 't.reason', 'l.name as to_location', 'p.name as actor'])
            ->selectSub(fn (Builder $items) => $this->visibleItems($items, $organizationIds)->selectRaw('count(*)'), 'items')
            ->orderByDesc('t.moved_on')
            ->orderByDesc('t.id')
            ->forPage($current, self::PER_PAGE)
            ->get();

        $transfers = [];

        foreach ($rows as $row) {
            $transfers[] = [
                'id' => (string) $row->id,
                'moved_on' => (string) $row->moved_on,
                'to_location' => (string) $row->to_location,
                'items' => (int) $row->items,
                'actor' => $row->actor === null ? null : (string) $row->actor,
                'reason' => (string) $row->reason,
            ];
        }

        return ['transfers' => $transfers, 'page' => ['current' => $current, 'last' => $last, 'total' => $total]];
    }

    /**
     * Detail mutasi; null bila tidak ada barangnya yang boleh dilihat (controller → 404).
     *
     * @return array{transfer: array{id: string, moved_on: string, to_location: string, reason: string, actor: string|null, created_at: string|null}, items: list<array{asset_id: string, code: string, name: string, tracking: string, organization: string, from_location: string, qty: array{good: int, minor: int, major: int}, new_asset: array{id: string, code: string}|null}>}|null
     */
    public function show(Transfer $transfer): ?array
    {
        $organizationIds = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);

        if ($organizationIds === []) {
            return null;
        }

        $rows = DB::table('inv_transfer_items as i')
            ->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->join('organizations as o', 'o.id', '=', 'a.organization_id')
            ->join('inv_locations as f', 'f.id', '=', 'i.from_location_id')
            ->leftJoin('inv_assets as n', 'n.id', '=', 'i.new_asset_id')
            ->where('i.transfer_id', $transfer->id)
            ->whereIn('a.organization_id', $organizationIds)
            ->orderBy('a.code')
            ->get(['i.asset_id', 'a.code', 'a.name', 'a.tracking', 'o.name as organization', 'f.name as from_location', 'i.qty_good', 'i.qty_minor', 'i.qty_major', 'n.id as new_id', 'n.code as new_code']);

        if ($rows->isEmpty()) {
            return null;
        }

        $meta = DB::table('inv_transfers as t')
            ->join('inv_locations as l', 'l.id', '=', 't.to_location_id')
            ->leftJoin('memberships as m', 'm.id', '=', 't.created_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('t.id', $transfer->id)
            ->first(['l.name as to_location', 'p.name as actor']);

        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'asset_id' => (string) $row->asset_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'tracking' => (string) $row->tracking,
                'organization' => (string) $row->organization,
                'from_location' => (string) $row->from_location,
                'qty' => ['good' => (int) $row->qty_good, 'minor' => (int) $row->qty_minor, 'major' => (int) $row->qty_major],
                'new_asset' => $row->new_id === null ? null : ['id' => (string) $row->new_id, 'code' => (string) $row->new_code],
            ];
        }

        return [
            'transfer' => [
                'id' => $transfer->id,
                'moved_on' => $transfer->moved_on->toDateString(),
                'to_location' => (string) ($meta->to_location ?? '-'),
                'reason' => $transfer->reason,
                'actor' => isset($meta->actor) ? (string) $meta->actor : null,
                'created_at' => $transfer->created_at?->toIso8601String(),
            ],
            'items' => $items,
        ];
    }

    /**
     * Berita acara mutasi ruangan (IV-12b, PRD-013 §16.3): isi detail + jalur ruangan tujuan & PIC-nya pada tanggal
     * pindah. Tanpa nilai rupiah. Null bila tidak boleh dilihat.
     *
     * @return array<string, mixed>|null
     */
    public function report(Transfer $transfer, AssetDirectory $assets): ?array
    {
        $data = $this->show($transfer);

        if ($data === null) {
            return null;
        }

        $movedOn = $transfer->moved_on->toDateString();
        $pic = DB::table('inv_room_pics as r')->join('memberships as m', 'm.id', '=', 'r.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('r.location_id', $transfer->to_location_id)->where('r.start_on', '<=', $movedOn)
            ->where(fn ($inner) => $inner->whereNull('r.end_on')->orWhere('r.end_on', '>=', $movedOn))
            ->orderByDesc('r.start_on')->value('p.name');
        $data['transfer']['to_path'] = $assets->path($transfer->to_location_id);
        $data['transfer']['to_pic'] = $pic === null ? null : (string) $pic;

        return $data;
    }

    /**
     * Ruangan yang pernah menjadi asal/tujuan mutasi, untuk saringan.
     *
     * @return list<array{value: string, label: string}>
     */
    public function roomOptions(string $tenantId): array
    {
        $rows = DB::table('inv_locations')
            ->where('tenant_id', $tenantId)
            ->where(fn (Builder $where) => $where
                ->whereIn('id', DB::table('inv_transfers')->where('tenant_id', $tenantId)->select('to_location_id'))
                ->orWhereIn('id', DB::table('inv_transfer_items')->where('tenant_id', $tenantId)->select('from_location_id')))
            ->orderBy('name')
            ->get(['id', 'name']);

        $options = [];

        foreach ($rows as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $options;
    }

    /**
     * @param  list<string>  $organizationIds
     */
    private function visibleItems(Builder $items, array $organizationIds): Builder
    {
        return $items
            ->from('inv_transfer_items as vi')
            ->join('inv_assets as va', 'va.id', '=', 'vi.asset_id')
            ->whereColumn('vi.transfer_id', 't.id')
            ->whereIn('va.organization_id', $organizationIds);
    }
}
