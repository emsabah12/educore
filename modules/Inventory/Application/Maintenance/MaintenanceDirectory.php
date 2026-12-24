<?php

namespace Modules\Inventory\Application\Maintenance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Maintenance\Maintenance;
use Modules\Inventory\Domain\Maintenance\MaintenanceHandler;
use Modules\Inventory\Domain\Maintenance\MaintenanceKind;
use Modules\Inventory\Domain\Maintenance\MaintenanceStatus;

/**
 * Daftar & detail perawatan (PRD-013 §10.3–10.4, IV-6b). Lihat: izin lihat di lembaga pemilik atau PIC ruangan tempat
 * barang berada. **Biaya & nota hanya untuk pemegang izin lihat** (§10.4), bukan PIC.
 *
 * @phpstan-type MaintenanceRow array{id: string, code: string, asset: string, tracking: string, organization: string, location: string, kind: string, kind_label: string, quantity: int, handled_by: string, status: string, status_label: string, started_on: string, finished_on: string|null}
 */
final class MaintenanceDirectory
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    public function canView(Maintenance $maintenance): bool
    {
        if ($this->authorization->allows(InventoryAccess::VIEW, $maintenance->organization_id)) {
            return true;
        }

        $rooms = $this->assets->picRoomIds();

        return $rooms !== [] && DB::table('inv_assets')->where('id', $maintenance->asset_id)->whereIn('location_id', $rooms)->exists();
    }

    public function canSeeCost(Maintenance $maintenance): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, $maintenance->organization_id);
    }

    /**
     * Jumlah aset yang sedang dirawat di lembaga-lembaga ini (kartu Beranda §10.5).
     *
     * @param  list<string>  $organizationIds
     */
    public function assetsInRepair(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : (int) DB::table('inv_maintenances')
            ->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)
            ->where('status', MaintenanceStatus::Running->value)->distinct()->count('asset_id');
    }

    /**
     * @param  array{running: bool, q: string, lembaga: string|null}  $filters
     * @return array{rows: list<MaintenanceRow>, page: array{current: int, last: int, total: int}, running: int}
     */
    public function list(string $tenantId, array $filters, int $page): array
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->assets->picRoomIds();

        if ($organizations === [] && $rooms === []) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0], 'running' => 0];
        }

        $scoped = fn (): Builder => $this->base($tenantId)->where(fn (Builder $scope) => $scope
            ->whereIn('m.organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
            ->when($rooms !== [], fn (Builder $pic) => $pic->orWhereIn('a.location_id', $rooms)));
        $running = $scoped()->where('m.status', MaintenanceStatus::Running->value)->count();

        $query = $scoped();
        $filters['running']
            ? $query->where('m.status', MaintenanceStatus::Running->value)
            : $query->where('m.status', '<>', MaintenanceStatus::Running->value);

        if ($filters['lembaga'] !== null) {
            $query->where('m.organization_id', $filters['lembaga']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->where(fn (Builder $match) => $match
                ->whereRaw('lower(a.code) like ?', [$term])
                ->orWhereRaw('lower(a.name) like ?', [$term])
                ->orWhereRaw("lower(coalesce(m.vendor_name, '')) like ?", [$term]));
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $filters['running']
            ? $query->orderBy('m.started_on')->orderBy('m.id')
            : $query->orderByDesc('m.updated_at')->orderByDesc('m.id');

        return [
            'rows' => $this->map($query->forPage($current, self::PER_PAGE)->get()),
            'page' => ['current' => $current, 'last' => $last, 'total' => $total],
            'running' => $running,
        ];
    }

    /**
     * Perawatan yang masih Berjalan untuk satu aset (kotak "Sedang diperbaiki" di detail aset).
     *
     * @return list<MaintenanceRow>
     */
    public function runningForAsset(string $tenantId, string $assetId): array
    {
        return $this->map($this->base($tenantId)->where('m.asset_id', $assetId)->where('m.status', MaintenanceStatus::Running->value)->orderBy('m.started_on')->get());
    }

    /**
     * Perawatan (belum dibatalkan) yang menindaklanjuti laporan ini, bila ada.
     */
    public function forReport(string $reportId): ?string
    {
        $id = DB::table('inv_maintenances')->where('report_id', $reportId)->where('status', '<>', MaintenanceStatus::Cancelled->value)->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Maintenance $maintenance, bool $withCost): array
    {
        $row = $this->base($maintenance->tenant_id)->where('m.id', $maintenance->id)
            ->leftJoin('memberships as mc', 'mc.id', '=', 'm.created_by')->leftJoin('persons as pc', 'pc.id', '=', 'mc.person_id')
            ->leftJoin('memberships as mf', 'mf.id', '=', 'm.finished_by')->leftJoin('persons as pf', 'pf.id', '=', 'mf.person_id')
            ->addSelect(['m.asset_id', 'm.report_id', 'm.qty_good', 'm.qty_minor', 'm.qty_major', 'm.result_good', 'm.result_minor', 'm.result_major', 'm.cost', 'm.document_number', 'm.invoice_path', 'm.note', 'm.cancel_reason', 'pc.name as creator', 'pf.name as finisher'])
            ->first();

        if ($row === null) {
            abort(404);
        }

        return $this->map([$row])[0] + [
            'asset_id' => (string) $row->asset_id,
            'report_id' => $row->report_id === null ? null : (string) $row->report_id,
            'qty' => ['good' => (int) $row->qty_good, 'minor' => (int) $row->qty_minor, 'major' => (int) $row->qty_major],
            'result' => $row->result_good === null ? null : ['good' => (int) $row->result_good, 'minor' => (int) $row->result_minor, 'major' => (int) $row->result_major],
            'cost' => $withCost && $row->cost !== null ? (int) $row->cost : null,
            'document_number' => $withCost && $row->document_number !== null ? (string) $row->document_number : null,
            'has_invoice' => $withCost && $row->invoice_path !== null,
            'note' => $row->note === null ? null : (string) $row->note,
            'cancel_reason' => $row->cancel_reason === null ? null : (string) $row->cancel_reason,
            'creator' => $row->creator === null ? null : (string) $row->creator,
            'finisher' => $row->finisher === null ? null : (string) $row->finisher,
        ];
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_maintenances as m')
            ->join('inv_assets as a', 'a.id', '=', 'm.asset_id')
            ->join('organizations as o', 'o.id', '=', 'm.organization_id')
            ->where('m.tenant_id', $tenantId)
            ->select(['m.id', 'm.kind', 'm.qty_good', 'm.qty_minor', 'm.qty_major', 'm.handled_by', 'm.vendor_name', 'm.status', 'm.started_on', 'm.finished_on', 'a.code', 'a.name as asset', 'a.tracking', 'a.location_id', 'o.name as organization']);
    }

    /**
     * @param  iterable<\stdClass|null>  $rows
     * @return list<MaintenanceRow>
     */
    private function map($rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }

            $kind = MaintenanceKind::from((string) $row->kind);
            $status = MaintenanceStatus::from((string) $row->status);
            $result[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'asset' => (string) $row->asset,
                'tracking' => (string) $row->tracking,
                'organization' => (string) $row->organization,
                'location' => $this->assets->path((string) $row->location_id),
                'kind' => $kind->value,
                'kind_label' => $kind->label(),
                'quantity' => (int) $row->qty_good + (int) $row->qty_minor + (int) $row->qty_major,
                'handled_by' => (string) $row->handled_by === MaintenanceHandler::Vendor->value ? 'Vendor '.(string) $row->vendor_name : 'Internal',
                'status' => $status->value,
                'status_label' => $status->label(),
                'started_on' => substr((string) $row->started_on, 0, 10),
                'finished_on' => $row->finished_on === null ? null : substr((string) $row->finished_on, 0, 10),
            ];
        }

        return $result;
    }
}
