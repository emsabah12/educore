<?php

namespace Modules\Inventory\Application\OwnershipTransfer;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransfer;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;

/**
 * Bacaan pindah kepemilikan (PRD-013 §16.4–16.5): daftar & detail untuk pemegang izin lihat di lembaga asal atau
 * tujuan, lencana "menunggu diterima lembaga saya", dan pilihan lembaga/ruangan untuk pop-up.
 */
final class OwnershipTransferDirectory
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly OrganizationTree $tree,
        private readonly LocationDirectory $locations,
    ) {}

    /** Boleh melihat: izin lihat di lembaga asal atau tujuan. */
    public function canView(OwnershipTransfer $transfer): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, $transfer->from_organization_id)
            || $this->authorization->allows(InventoryAccess::VIEW, $transfer->to_organization_id);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, page: array{current: int, last: int, total: int}}
     */
    public function list(string $tenantId, ?string $status, int $page): array
    {
        $ids = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);

        if ($ids === []) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0]];
        }

        $query = $this->base($tenantId)
            ->where(fn (Builder $inner) => $inner->whereIn('t.from_organization_id', $ids)->orWhereIn('t.to_organization_id', $ids))
            ->when($status !== null, fn (Builder $inner) => $inner->where('t.status', $status));
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $managed = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);
        $rows = [];

        foreach ($query->orderByDesc('t.created_at')->offset(($current - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get() as $row) {
            $rows[] = $this->summary($row, $managed);
        }

        return ['rows' => $rows, 'page' => ['current' => $current, 'last' => $last, 'total' => $total]];
    }

    /** Lencana tab: pengajuan menunggu diterima lembaga yang saya kelola. */
    public function pendingIncoming(string $tenantId): int
    {
        $managed = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        return $managed === [] ? 0 : DB::table('inv_ownership_transfers')->where('tenant_id', $tenantId)
            ->where('status', OwnershipTransferStatus::Submitted->value)->whereIn('to_organization_id', $managed)->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(OwnershipTransfer $transfer, string $membershipId): array
    {
        $row = $this->base($transfer->tenant_id)->where('t.id', $transfer->id)
            ->leftJoin('memberships as md', 'md.id', '=', 't.decided_by')->leftJoin('persons as pd', 'pd.id', '=', 'md.person_id')
            ->leftJoin('inv_locations as l', 'l.id', '=', 't.to_location_id')
            ->addSelect(['t.reason', 't.reject_reason', 't.decided_at', 't.received_on', 't.submitted_by', 'pd.name as decider', 'l.name as to_location'])
            ->first();

        $open = $transfer->status === OwnershipTransferStatus::Submitted;
        $manageFrom = $this->authorization->allows(InventoryAccess::MANAGE, $transfer->from_organization_id);
        $manageTo = $this->authorization->allows(InventoryAccess::MANAGE, $transfer->to_organization_id);
        $items = [];

        foreach (DB::table('inv_ownership_transfer_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.transfer_id', $transfer->id)->orderBy('i.old_code')
            ->get(['i.asset_id', 'i.old_code', 'i.qty_good', 'i.qty_minor', 'i.qty_major', 'i.unit_value', 'i.new_asset_id', 'i.new_code', 'a.name', 'a.tracking']) as $item) {
            $quantity = (int) $item->qty_good + (int) $item->qty_minor + (int) $item->qty_major;
            $items[] = [
                'asset_id' => (string) $item->asset_id,
                'old_code' => (string) $item->old_code,
                'name' => (string) $item->name,
                'tracking' => (string) $item->tracking,
                'qty' => ['good' => (int) $item->qty_good, 'minor' => (int) $item->qty_minor, 'major' => (int) $item->qty_major],
                'quantity' => $quantity,
                'value' => $item->unit_value === null ? null : (int) $item->unit_value * $quantity,
                'new_asset_id' => $item->new_asset_id === null ? null : (string) $item->new_asset_id,
                'new_code' => $item->new_code === null ? null : (string) $item->new_code,
            ];
        }

        return [
            'transfer' => $this->summary($row, []) + [
                'reason' => (string) $row->reason,
                'reject_reason' => $row->reject_reason === null ? null : (string) $row->reject_reason,
                'decider' => $row->decider === null ? null : (string) $row->decider,
                'decided_at' => $row->decided_at === null ? null : (string) $row->decided_at,
                'received_on' => $row->received_on === null ? null : (string) $row->received_on,
                'to_location' => $row->to_location === null ? null : (string) $row->to_location,
            ],
            'items' => $items,
            // IV-12b: Cetak label kode baru (aset hasil yang masih Aktif & dikelola pengguna) & berita acara.
            'labelAssetIds' => $transfer->status === OwnershipTransferStatus::Accepted && $manageTo
                ? array_values(array_unique(array_filter(array_column($items, 'new_asset_id'))))
                : [],
            'canPrintReport' => $transfer->status === OwnershipTransferStatus::Accepted,
            'canAccept' => $open && $manageTo,
            'canCancel' => $open && $manageFrom && $row->submitted_by === $membershipId,
            'acceptRooms' => $open && $manageTo ? $this->hostRooms($transfer->tenant_id, $transfer->to_organization_id) : [],
        ];
    }

    /**
     * Pengajuan terbuka yang memuat aset ini (kotak "Diajukan pindah ke …" di detail aset).
     *
     * @return list<array{id: string, number: string, to: string, quantity: int}>
     */
    public function openForAsset(string $assetId): array
    {
        $result = [];

        foreach (DB::table('inv_ownership_transfer_items as i')->join('inv_ownership_transfers as t', 't.id', '=', 'i.transfer_id')
            ->join('organizations as o', 'o.id', '=', 't.to_organization_id')
            ->where('i.asset_id', $assetId)->where('t.status', OwnershipTransferStatus::Submitted->value)
            ->orderBy('t.created_at')->get(['t.id', 't.number', 'o.name', 'i.qty_good', 'i.qty_minor', 'i.qty_major']) as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'number' => (string) $row->number,
                'to' => (string) $row->name,
                'quantity' => (int) $row->qty_good + (int) $row->qty_minor + (int) $row->qty_major,
            ];
        }

        return $result;
    }

    /**
     * Lembaga tujuan: node aktif lain di yayasan yang sama (§16.1).
     *
     * @param  list<string>  $exclude
     * @return list<array{value: string, label: string}>
     */
    public function organizationOptions(string $tenantId, array $exclude): array
    {
        return array_values(DB::table('organizations')->where('tenant_id', $tenantId)->where('status', OrganizationStatus::Active->value)
            ->when($exclude !== [], fn (Builder $inner) => $inner->whereNotIn('id', $exclude))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all());
    }

    /**
     * Ruangan aktif yang boleh menampung barang lembaga ini (OD-IV-08): pohon lokasi lembaga itu atau induknya.
     *
     * @return list<array{value: string, label: string}>
     */
    public function hostRooms(string $tenantId, string $organizationId): array
    {
        $ancestors = array_map('strval', $this->tree->ancestorIds($tenantId, $organizationId));
        $rooms = [];

        foreach ($this->locations->roomOptions($tenantId) as $room) {
            if (in_array($room['owner'], $ancestors, true)) {
                $rooms[] = ['value' => $room['value'], 'label' => $room['label']];
            }
        }

        return $rooms;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function statusOptions(): array
    {
        return array_map(fn (OwnershipTransferStatus $case): array => ['value' => $case->value, 'label' => $case->label()], OwnershipTransferStatus::cases());
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_ownership_transfers as t')
            ->join('organizations as of', 'of.id', '=', 't.from_organization_id')
            ->join('organizations as ot', 'ot.id', '=', 't.to_organization_id')
            ->leftJoin('memberships as ms', 'ms.id', '=', 't.submitted_by')->leftJoin('persons as ps', 'ps.id', '=', 'ms.person_id')
            ->where('t.tenant_id', $tenantId)
            ->select([
                't.id', 't.number', 't.status', 't.created_at', 't.from_organization_id', 't.to_organization_id',
                'of.name as from_name', 'ot.name as to_name', 'ps.name as submitter',
            ])
            ->selectSub(fn (Builder $sub) => $sub->from('inv_ownership_transfer_items')->whereColumn('transfer_id', 't.id')->selectRaw('count(*)'), 'items')
            ->selectSub(fn (Builder $sub) => $sub->from('inv_ownership_transfer_items')->whereColumn('transfer_id', 't.id')->selectRaw('coalesce(sum(qty_good + qty_minor + qty_major), 0)'), 'quantity')
            ->selectSub(fn (Builder $sub) => $sub->from('inv_ownership_transfer_items')->whereColumn('transfer_id', 't.id')->selectRaw('coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0)'), 'total_value');
    }

    /**
     * @param  list<string>  $managed
     * @return array<string, mixed>
     */
    private function summary(\stdClass $row, array $managed): array
    {
        $status = OwnershipTransferStatus::from((string) $row->status);

        return [
            'id' => (string) $row->id,
            'number' => (string) $row->number,
            'from' => (string) $row->from_name,
            'to' => (string) $row->to_name,
            'items' => (int) $row->items,
            'quantity' => (int) $row->quantity,
            'total_value' => (int) $row->total_value,
            'status' => $status->value,
            'status_label' => $status->label(),
            'submitter' => $row->submitter === null ? null : (string) $row->submitter,
            'created_at' => (string) $row->created_at,
            // Menunggu keputusan lembaga yang saya kelola (sorotan di daftar).
            'awaiting_me' => $status === OwnershipTransferStatus::Submitted && in_array((string) $row->to_organization_id, $managed, true),
        ];
    }
}
