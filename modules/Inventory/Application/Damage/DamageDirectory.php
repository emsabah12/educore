<?php

namespace Modules\Inventory\Application\Damage;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;

/**
 * Daftar & detail laporan kerusakan (PRD-013 §10.3–10.4, IV-6a).
 *
 * Lihat: pemegang `inventory.items.view` di lembaga pemilik, PIC ruangan tempat barang berada, dan pelapornya sendiri
 * (lewat menu Untuk saya). Foto ikut aturan yang sama.
 *
 * @phpstan-type DamageRow array{id: string, code: string, asset: string, tracking: string, organization: string, location: string, reporter: string, severity: string, severity_label: string, quantity: int, status: string, status_label: string, created_at: string, decided_at: string|null}
 */
final class DamageDirectory
{
    public const PER_PAGE = 25;

    public const TABS = ['masuk', 'riwayat'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    /** Menu Sarpras → Kerusakan & perawatan: pemegang izin lihat atau PIC ruangan aktif. */
    public function canBrowse(): bool
    {
        return $this->authorization->visibleNodeIds(InventoryAccess::VIEW) !== [] || $this->assets->picRoomIds() !== [];
    }

    public function canView(DamageReport $report, string $membershipId): bool
    {
        if ($report->reporter_id === $membershipId || $this->authorization->allows(InventoryAccess::VIEW, $report->organization_id)) {
            return true;
        }

        $rooms = $this->assets->picRoomIds();

        return $rooms !== [] && DB::table('inv_assets')->where('id', $report->asset_id)->whereIn('location_id', $rooms)->exists();
    }

    /**
     * @param  list<string>  $organizationIds
     */
    public function pendingCount(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : DB::table('inv_damage_reports')
            ->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)
            ->where('status', DamageStatus::Reported->value)->count();
    }

    /**
     * @param  array{tab: string, q: string, lembaga: string|null}  $filters
     * @return array{rows: list<DamageRow>, page: array{current: int, last: int, total: int}, pending: int}
     */
    public function list(string $tenantId, array $filters, int $page): array
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->assets->picRoomIds();

        if ($organizations === [] && $rooms === []) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0], 'pending' => 0];
        }

        $scoped = fn (): Builder => $this->base($tenantId)->where(fn (Builder $scope) => $scope
            ->whereIn('r.organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
            ->when($rooms !== [], fn (Builder $pic) => $pic->orWhereIn('a.location_id', $rooms)));
        $pending = $scoped()->where('r.status', DamageStatus::Reported->value)->count();

        $query = $scoped();
        $filters['tab'] === 'riwayat'
            ? $query->where('r.status', '<>', DamageStatus::Reported->value)
            : $query->where('r.status', DamageStatus::Reported->value);

        if ($filters['lembaga'] !== null) {
            $query->where('r.organization_id', $filters['lembaga']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->where(fn (Builder $match) => $match
                ->whereRaw('lower(a.code) like ?', [$term])
                ->orWhereRaw('lower(a.name) like ?', [$term])
                ->orWhereRaw('lower(p.name) like ?', [$term]));
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $filters['tab'] === 'riwayat'
            ? $query->orderByDesc('r.decided_at')->orderByDesc('r.id')
            : $query->orderBy('r.created_at')->orderBy('r.id');

        return [
            'rows' => $this->map($query->forPage($current, self::PER_PAGE)->get()),
            'page' => ['current' => $current, 'last' => $last, 'total' => $total],
            'pending' => $pending,
        ];
    }

    /**
     * Laporan milik pelapor, terbaru dulu (maks. 100).
     *
     * @return list<DamageRow>
     */
    public function mine(string $tenantId, string $membershipId): array
    {
        return $this->map($this->base($tenantId)->where('r.reporter_id', $membershipId)->orderByDesc('r.created_at')->orderByDesc('r.id')->limit(100)->get());
    }

    /**
     * Laporan yang masih Dilaporkan untuk satu aset (kotak di detail aset).
     *
     * @return list<DamageRow>
     */
    public function pendingForAsset(string $tenantId, string $assetId): array
    {
        return $this->map($this->base($tenantId)->where('r.asset_id', $assetId)->where('r.status', DamageStatus::Reported->value)->orderBy('r.created_at')->get());
    }

    /**
     * @return array{report: array<string, mixed>, photos: list<array{id: string, position: int}>}
     */
    public function show(DamageReport $report): array
    {
        $row = $this->base($report->tenant_id)->where('r.id', $report->id)
            ->leftJoin('memberships as md', 'md.id', '=', 'r.decided_by')->leftJoin('persons as pd', 'pd.id', '=', 'md.person_id')
            ->addSelect(['r.description', 'r.reject_reason', 'r.reporter_id', 'r.asset_id', 'r.organization_id', 'r.accepted_severity', 'r.accepted_quantity', 'pd.name as decider', 'a.qty_good', 'a.qty_minor', 'a.qty_major', 'a.qty_loaned', 'a.qty_repair_good', 'a.qty_writeoff_good', 'a.qty_transfer_good', 'a.status as asset_status'])
            ->first();

        if ($row === null) {
            abort(404);
        }

        $mapped = $this->map([$row])[0];
        $accepted = $row->accepted_severity === null ? null : AssetCondition::from((string) $row->accepted_severity);
        $assetStatus = AssetStatus::from((string) $row->asset_status);

        return [
            'report' => $mapped + [
                'asset_id' => (string) $row->asset_id,
                'organization_id' => (string) $row->organization_id,
                'description' => (string) $row->description,
                'reject_reason' => $row->reject_reason === null ? null : (string) $row->reject_reason,
                'accepted_severity_label' => $accepted?->label(),
                'accepted_quantity' => $row->accepted_quantity === null ? null : (int) $row->accepted_quantity,
                'decider' => $row->decider === null ? null : (string) $row->decider,
                'asset_qty' => ['good' => (int) $row->qty_good, 'minor' => (int) $row->qty_minor, 'major' => (int) $row->qty_major],
                'asset_loaned' => (int) $row->qty_loaned + (int) $row->qty_repair_good + (int) $row->qty_writeoff_good + (int) $row->qty_transfer_good,
                'asset_status' => $assetStatus->value,
                'asset_status_label' => $assetStatus->label(),
            ],
            'photos' => array_values(DB::table('inv_damage_photos')->where('report_id', $report->id)->orderBy('position')->get(['id', 'position'])
                ->map(fn (object $photo): array => ['id' => (string) $photo->id, 'position' => (int) $photo->position])->all()),
        ];
    }

    /**
     * Foto milik laporan ini (path & jenis), atau null.
     *
     * @return object{path: string, mime: string}|null
     */
    public function photo(string $reportId, string $photoId): ?object
    {
        /** @var object{path: string, mime: string}|null $row */
        $row = DB::table('inv_damage_photos')->where('report_id', $reportId)->where('id', $photoId)->first(['path', 'mime']);

        return $row;
    }

    /**
     * Calon barang di form lapor: aset Aktif (termasuk per unit yang sedang dipinjam, supaya pesan jelas saat dipilih)
     * milik lembaga `$organizationIds`, cocok kode/nama. Yang tampil hanya kode, nama, ruangan (§10.1 butir 1).
     *
     * @param  list<string>  $organizationIds
     * @return list<array{id: string, code: string, name: string, tracking: string, location: string, available: int, condition: string|null, on_loan: bool}>
     */
    public function candidates(string $tenantId, array $organizationIds, string $query, int $limit = 20): array
    {
        if ($organizationIds === [] || mb_strlen($query) < 2) {
            return [];
        }

        $term = '%'.addcslashes(mb_strtolower($query), '%_\\').'%';
        $rows = DB::table('inv_assets')
            ->where('tenant_id', $tenantId)
            ->whereIn('organization_id', $organizationIds)
            ->whereIn('status', [AssetStatus::Active->value, AssetStatus::Loaned->value])
            ->where(fn (Builder $match) => $match->whereRaw('lower(code) like ?', [$term])->orWhereRaw('lower(name) like ?', [$term]))
            ->orderBy('code')
            ->limit($limit)
            ->get(['id', 'code', 'name', 'tracking', 'location_id', 'qty_good', 'qty_minor', 'qty_major', 'qty_loaned', 'qty_repair_good', 'qty_writeoff_good', 'qty_transfer_good', 'status']);

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'tracking' => (string) $row->tracking,
                'location' => $this->assets->path((string) $row->location_id),
                'available' => (int) $row->qty_good - (int) $row->qty_loaned - (int) $row->qty_repair_good - (int) $row->qty_writeoff_good - (int) $row->qty_transfer_good,
                // Per unit: kondisi sekarang (form menonaktifkan tingkat yang tidak lebih parah).
                'condition' => (string) $row->tracking === 'UNIT'
                    ? ((int) $row->qty_major > 0 ? AssetCondition::Major->value : ((int) $row->qty_minor > 0 ? AssetCondition::Minor->value : AssetCondition::Good->value))
                    : null,
                'on_loan' => (string) $row->status === AssetStatus::Loaned->value,
            ];
        }

        return $result;
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_damage_reports as r')
            ->join('inv_assets as a', 'a.id', '=', 'r.asset_id')
            ->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->join('memberships as m', 'm.id', '=', 'r.reporter_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('r.tenant_id', $tenantId)
            ->select(['r.id', 'r.severity', 'r.quantity', 'r.status', 'r.created_at', 'r.decided_at', 'a.code', 'a.name as asset', 'a.tracking', 'a.location_id', 'o.name as organization', 'p.name as reporter']);
    }

    /**
     * @param  iterable<\stdClass|null>  $rows
     * @return list<DamageRow>
     */
    private function map($rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }

            $status = DamageStatus::from((string) $row->status);
            $severity = AssetCondition::from((string) $row->severity);
            $result[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'asset' => (string) $row->asset,
                'tracking' => (string) $row->tracking,
                'organization' => (string) $row->organization,
                'location' => $this->assets->path((string) $row->location_id),
                'reporter' => (string) $row->reporter,
                'severity' => $severity->value,
                'severity_label' => $severity->label(),
                'quantity' => (int) $row->quantity,
                'status' => $status->value,
                'status_label' => $status->label(),
                'created_at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
                'decided_at' => $row->decided_at === null ? null : CarbonImmutable::parse((string) $row->decided_at)->toIso8601String(),
            ];
        }

        return $result;
    }
}
