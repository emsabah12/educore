<?php

namespace Modules\Inventory\Application\Writeoff;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Modules\Inventory\Domain\Writeoff\WriteoffMethod;
use Modules\Inventory\Domain\Writeoff\WriteoffReason;
use Modules\Inventory\Domain\Writeoff\WriteoffStatus;

/**
 * Daftar & detail pengajuan penghapusan (PRD-013 §11.3–11.4, IV-7a). Lihat: izin lihat atau izin setujui penghapusan
 * di lembaga pemilik. PIC ruangan tidak mendapat menu ini.
 *
 * @phpstan-type WriteoffRow array{id: string, number: string, organization: string, reason: string, reason_label: string, items: int, first_item: string, total_value: int, status: string, status_label: string, submitter: string|null, created_at: string, can_decide: bool}
 */
final class WriteoffDirectory
{
    public const PER_PAGE = 25;

    public const TABS = ['menunggu', 'selesai'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    /** Penyetuju tingkat Yayasan (pola KS-5: izin pada target Yayasan). */
    public function foundationApprover(): bool
    {
        return $this->authorization->inspectTarget(InventoryAccess::WRITEOFF_APPROVE, null, null)->allowed();
    }

    public function canBrowse(): bool
    {
        return $this->visibleOrganizations() !== [];
    }

    public function canView(Writeoff $writeoff): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, $writeoff->organization_id)
            || $this->authorization->allows(InventoryAccess::WRITEOFF_APPROVE, $writeoff->organization_id);
    }

    /**
     * Pengguna ini boleh memutuskan pengajuan pada tahapnya sekarang? (Tanpa pengecekan lembaga di tahap Yayasan,
     * karena penyetuju tingkat Yayasan mencakup semua lembaga.)
     */
    public function canDecide(Writeoff $writeoff, string $membershipId): bool
    {
        if (! $writeoff->status->isOpen() || $writeoff->submitted_by === $membershipId) {
            return false;
        }

        return $writeoff->status === WriteoffStatus::AwaitingFoundation
            ? $this->foundationApprover() && $writeoff->first_decided_by !== $membershipId
            : $this->authorization->allows(InventoryAccess::WRITEOFF_APPROVE, $writeoff->organization_id);
    }

    /**
     * @param  array{tab: string, q: string, lembaga: string|null}  $filters
     * @return array{rows: list<WriteoffRow>, page: array{current: int, last: int, total: int}, decidable: int}
     */
    public function list(string $tenantId, string $membershipId, array $filters, int $page): array
    {
        $organizations = $this->visibleOrganizations();

        if ($organizations === []) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0], 'decidable' => 0];
        }

        $query = $this->base($tenantId)->whereIn('w.organization_id', $organizations);
        $open = [WriteoffStatus::Submitted->value, WriteoffStatus::AwaitingFoundation->value];
        $filters['tab'] === 'selesai' ? $query->whereNotIn('w.status', $open) : $query->whereIn('w.status', $open);

        if ($filters['lembaga'] !== null) {
            $query->where('w.organization_id', $filters['lembaga']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->where(fn (Builder $match) => $match
                ->whereRaw('lower(w.number) like ?', [$term])
                ->orWhereExists(fn (Builder $items) => $items->from('inv_writeoff_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
                    ->whereColumn('i.writeoff_id', 'w.id')
                    ->where(fn (Builder $asset) => $asset->whereRaw('lower(a.code) like ?', [$term])->orWhereRaw('lower(a.name) like ?', [$term]))));
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $filters['tab'] === 'selesai' ? $query->orderByDesc('w.decided_at')->orderByDesc('w.id') : $query->orderBy('w.created_at')->orderBy('w.id');

        return [
            'rows' => $this->map($query->forPage($current, self::PER_PAGE)->get(), $membershipId),
            'page' => ['current' => $current, 'last' => $last, 'total' => $total],
            'decidable' => $this->decidableCount($tenantId, $membershipId),
        ];
    }

    /** Jumlah pengajuan terbuka yang bisa diputuskan pengguna ini (lencana tab; kartu Beranda di IV-7b). */
    /**
     * Lampiran milik pengajuan ini (path, jenis, nama), atau null.
     *
     * @return object{path: string, mime: string, name: string}|null
     */
    public function file(string $writeoffId, string $fileId): ?object
    {
        /** @var object{path: string, mime: string, name: string}|null $row */
        $row = DB::table('inv_writeoff_files')->where('writeoff_id', $writeoffId)->where('id', $fileId)->first(['path', 'mime', 'name']);

        return $row;
    }

    public function decidableCount(string $tenantId, string $membershipId): int
    {
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::WRITEOFF_APPROVE);

        if ($nodes === []) {
            return 0;
        }

        $foundation = $this->foundationApprover();

        return DB::table('inv_writeoffs')->where('tenant_id', $tenantId)
            ->where(fn (Builder $who) => $who->whereNull('submitted_by')->orWhere('submitted_by', '<>', $membershipId))
            ->where(fn (Builder $stage) => $stage
                ->where(fn (Builder $first) => $first->where('status', WriteoffStatus::Submitted->value)->whereIn('organization_id', $nodes))
                ->when($foundation, fn (Builder $q) => $q->orWhere(fn (Builder $second) => $second
                    ->where('status', WriteoffStatus::AwaitingFoundation->value)
                    ->where(fn (Builder $who) => $who->whereNull('first_decided_by')->orWhere('first_decided_by', '<>', $membershipId)))))
            ->count();
    }

    /**
     * Pengajuan terbuka yang memuat aset ini (kotak "Diajukan dihapus" di detail aset).
     *
     * @return list<array{id: string, number: string, status_label: string, quantity: int}>
     */
    public function openForAsset(string $assetId): array
    {
        $result = [];

        foreach (DB::table('inv_writeoff_items as i')->join('inv_writeoffs as w', 'w.id', '=', 'i.writeoff_id')
            ->where('i.asset_id', $assetId)->whereIn('w.status', [WriteoffStatus::Submitted->value, WriteoffStatus::AwaitingFoundation->value])
            ->orderBy('w.created_at')->get(['w.id', 'w.number', 'w.status', 'i.qty_good', 'i.qty_minor', 'i.qty_major']) as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'number' => (string) $row->number,
                'status_label' => WriteoffStatus::from((string) $row->status)->label(),
                'quantity' => (int) $row->qty_good + (int) $row->qty_minor + (int) $row->qty_major,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Writeoff $writeoff, string $membershipId): array
    {
        $row = $this->base($writeoff->tenant_id)->where('w.id', $writeoff->id)
            ->leftJoin('memberships as m1', 'm1.id', '=', 'w.first_decided_by')->leftJoin('persons as p1', 'p1.id', '=', 'm1.person_id')
            ->leftJoin('memberships as m2', 'm2.id', '=', 'w.decided_by')->leftJoin('persons as p2', 'p2.id', '=', 'm2.person_id')
            ->addSelect(['w.explanation', 'w.method', 'w.proceeds', 'w.first_decided_at', 'w.first_note', 'w.limit_applied', 'w.decided_at', 'w.decision_note', 'w.submitted_by', 'p1.name as first_decider', 'p2.name as decider'])
            ->first();

        if ($row === null) {
            abort(404);
        }

        $items = [];

        foreach (DB::table('inv_writeoff_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.writeoff_id', $writeoff->id)->orderBy('a.code')
            ->get(['a.id', 'a.code', 'a.name', 'a.tracking', 'a.location_id', 'a.status', 'i.qty_good', 'i.qty_minor', 'i.qty_major', 'i.unit_value']) as $item) {
            $quantity = (int) $item->qty_good + (int) $item->qty_minor + (int) $item->qty_major;
            $items[] = [
                'asset_id' => (string) $item->id,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'tracking' => (string) $item->tracking,
                'location' => $this->assets->path((string) $item->location_id),
                'asset_status_label' => AssetStatus::from((string) $item->status)->label(),
                'qty' => ['good' => (int) $item->qty_good, 'minor' => (int) $item->qty_minor, 'major' => (int) $item->qty_major],
                'quantity' => $quantity,
                'unit_value' => $item->unit_value === null ? null : (int) $item->unit_value,
                'value' => (int) ($item->unit_value ?? 0) * $quantity,
            ];
        }

        $method = $row->method === null ? null : WriteoffMethod::from((string) $row->method);

        return $this->map([$row], $membershipId)[0] + [
            'explanation' => (string) $row->explanation,
            'method_label' => $method?->label(),
            'proceeds' => $row->proceeds === null ? null : (int) $row->proceeds,
            'first_decider' => $row->first_decider === null ? null : (string) $row->first_decider,
            'first_decided_at' => $row->first_decided_at === null ? null : CarbonImmutable::parse((string) $row->first_decided_at)->toIso8601String(),
            'first_note' => $row->first_note === null ? null : (string) $row->first_note,
            'limit_applied' => $row->limit_applied === null ? null : (int) $row->limit_applied,
            'decider' => $row->decider === null ? null : (string) $row->decider,
            'decided_at' => $row->decided_at === null ? null : CarbonImmutable::parse((string) $row->decided_at)->toIso8601String(),
            'decision_note' => $row->decision_note === null ? null : (string) $row->decision_note,
            'item_list' => $items,
            // IV-7b: lampiran (nama & jenis saja; isinya lewat controller).
            'files' => array_values(DB::table('inv_writeoff_files')->where('writeoff_id', $writeoff->id)->orderBy('position')->get(['id', 'name', 'mime', 'size_bytes'])
                ->map(fn (object $file): array => ['id' => (string) $file->id, 'name' => (string) $file->name, 'is_pdf' => (string) $file->mime === 'application/pdf', 'size' => (int) $file->size_bytes])->all()),
        ];
    }

    /**
     * Calon barang di form: aset Aktif milik lembaga yang dikelola, cocok kode/nama, dengan jumlah bebas per kondisi.
     *
     * @param  list<string>  $organizationIds
     * @return list<array{id: string, code: string, name: string, tracking: string, organization_id: string, location: string, unit_value: int|null, free: array{good: int, minor: int, major: int}, total: int}>
     */
    public function candidates(string $tenantId, array $organizationIds, string $query, int $limit = 20): array
    {
        if ($organizationIds === [] || mb_strlen($query) < 2) {
            return [];
        }

        $term = '%'.addcslashes(mb_strtolower($query), '%_\\').'%';

        return $this->candidateRows(DB::table('inv_assets')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)
            ->where('status', AssetStatus::Active->value)
            ->where(fn (Builder $match) => $match->whereRaw('lower(code) like ?', [$term])->orWhereRaw('lower(name) like ?', [$term]))
            ->orderBy('code')->limit($limit));
    }

    /**
     * Barang terpilih lewat alamat (`?aset[]=`), dengan bentuk yang sama dengan calon barang.
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, code: string, name: string, tracking: string, organization_id: string, location: string, unit_value: int|null, free: array{good: int, minor: int, major: int}, total: int}>
     */
    public function preselected(string $tenantId, array $ids): array
    {
        return $ids === [] ? [] : $this->candidateRows(DB::table('inv_assets')->where('tenant_id', $tenantId)->whereIn('id', $ids)->orderBy('code'));
    }

    /**
     * @return list<array{id: string, code: string, name: string, tracking: string, organization_id: string, location: string, unit_value: int|null, free: array{good: int, minor: int, major: int}, total: int}>
     */
    private function candidateRows(Builder $query): array
    {
        $result = [];

        foreach ($query->get() as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'tracking' => (string) $row->tracking,
                'organization_id' => (string) $row->organization_id,
                'location' => $this->assets->path((string) $row->location_id),
                'unit_value' => $row->unit_value === null ? null : (int) $row->unit_value,
                'free' => [
                    'good' => (int) $row->qty_good - (int) $row->qty_loaned - (int) $row->qty_repair_good - (int) $row->qty_writeoff_good - (int) $row->qty_transfer_good,
                    'minor' => (int) $row->qty_minor - (int) $row->qty_repair_minor - (int) $row->qty_writeoff_minor - (int) $row->qty_transfer_minor,
                    'major' => (int) $row->qty_major - (int) $row->qty_repair_major - (int) $row->qty_writeoff_major - (int) $row->qty_transfer_major,
                ],
                'total' => (int) $row->qty_good + (int) $row->qty_minor + (int) $row->qty_major,
            ];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function visibleOrganizations(): array
    {
        return array_values(array_unique(array_map('strval', [
            ...$this->authorization->visibleNodeIds(InventoryAccess::VIEW),
            ...$this->authorization->visibleNodeIds(InventoryAccess::WRITEOFF_APPROVE),
        ])));
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_writeoffs as w')
            ->join('organizations as o', 'o.id', '=', 'w.organization_id')
            ->leftJoin('memberships as ms', 'ms.id', '=', 'w.submitted_by')
            ->leftJoin('persons as ps', 'ps.id', '=', 'ms.person_id')
            ->where('w.tenant_id', $tenantId)
            ->select(['w.id', 'w.number', 'w.reason', 'w.total_value', 'w.status', 'w.created_at', 'w.organization_id', 'w.submitted_by', 'w.first_decided_by', 'o.name as organization', 'ps.name as submitter'])
            ->selectSub(fn (Builder $count) => $count->from('inv_writeoff_items')->whereColumn('writeoff_id', 'w.id')->selectRaw('count(*)'), 'item_count')
            ->selectSub(fn (Builder $first) => $first->from('inv_writeoff_items as fi')->join('inv_assets as fa', 'fa.id', '=', 'fi.asset_id')
                ->whereColumn('fi.writeoff_id', 'w.id')->orderBy('fa.code')->limit(1)->selectRaw("fa.code || ' · ' || fa.name"), 'first_item');
    }

    /**
     * @param  iterable<\stdClass|null>  $rows
     * @return list<WriteoffRow>
     */
    private function map($rows, string $membershipId): array
    {
        $result = [];
        $foundation = null;

        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }

            $status = WriteoffStatus::from((string) $row->status);
            $reason = WriteoffReason::from((string) $row->reason);
            $canDecide = false;

            if ($status->isOpen() && $row->submitted_by !== $membershipId) {
                $foundation ??= $this->foundationApprover();
                $canDecide = $status === WriteoffStatus::AwaitingFoundation
                    ? $foundation && $row->first_decided_by !== $membershipId
                    : $this->authorization->allows(InventoryAccess::WRITEOFF_APPROVE, (string) $row->organization_id);
            }

            $result[] = [
                'id' => (string) $row->id,
                'number' => (string) $row->number,
                'organization' => (string) $row->organization,
                'reason' => $reason->value,
                'reason_label' => $reason->label(),
                'items' => (int) $row->item_count,
                'first_item' => (string) $row->first_item,
                'total_value' => (int) $row->total_value,
                'status' => $status->value,
                'status_label' => $status->label(),
                'submitter' => $row->submitter === null ? null : (string) $row->submitter,
                'created_at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
                'can_decide' => $canDecide,
            ];
        }

        return $result;
    }
}
