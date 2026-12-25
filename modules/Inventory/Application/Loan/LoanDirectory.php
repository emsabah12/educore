<?php

namespace Modules\Inventory\Application\Loan;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Loan\BorrowerKind;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Loan\LoanStatus;

/**
 * Bacaan peminjaman aset (PRD-013 §9.4): daftar per tab (lembaga pemilik dalam cakupan izin lihat), detail, pilihan
 * barang yang bisa dipinjam, dan pinjaman berjalan per aset (untuk detail aset).
 *
 * @phpstan-type LoanRow array{id: string, borrower: string, borrower_kind: string, borrower_kind_label: string, responsible: string|null, organization: string, loaned_on: string|null, due_on: string, finished_on: string|null, status: string, status_label: string, late: bool, items: int, outstanding: int}
 * @phpstan-type LendableAsset array{id: string, code: string, name: string, tracking: string, available: int, location: string, organization_id: string}
 */
final class LoanDirectory
{
    public const PER_PAGE = 25;

    public const TABS = ['dipinjam', 'pengajuan', 'selesai'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
    ) {}

    /** Pemegang izin lihat, atau PIC ruangan aktif (IV-5b: pengajuannya & pinjaman barang ruangannya). */
    public function canBrowse(): bool
    {
        return $this->authorization->visibleNodeIds(InventoryAccess::VIEW) !== [] || $this->assets->picRoomIds() !== [];
    }

    /**
     * Boleh melihat satu peminjaman? Izin lihat di lembaga pemilik, pengajunya sendiri, atau PIC ruangan salah satu
     * barangnya (PRD-013 §9.3).
     */
    public function canView(Loan $loan, string $membershipId): bool
    {
        if ($this->authorization->allows(InventoryAccess::VIEW, $loan->organization_id) || $loan->requested_by === $membershipId) {
            return true;
        }

        $rooms = $this->assets->picRoomIds();

        return $rooms !== [] && DB::table('inv_loan_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.loan_id', $loan->id)->whereIn('a.location_id', $rooms)->exists();
    }

    /**
     * @param  list<string>  $organizationIds
     */
    public function lateCount(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : DB::table('inv_loans as l')
            ->where('l.tenant_id', $tenantId)->whereIn('l.organization_id', $organizationIds)
            ->where('l.status', LoanStatus::OnLoan->value)->where('l.due_on', '<', BusinessClock::todayString())
            ->whereExists(fn (Builder $sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->whereNull('i.returned_on'))
            ->count();
    }

    /**
     * @param  list<string>  $organizationIds
     */
    public function requestedCount(string $tenantId, array $organizationIds): int
    {
        return $organizationIds === [] ? 0 : DB::table('inv_loans')
            ->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)
            ->where('status', LoanStatus::Requested->value)->count();
    }

    /**
     * @param  array{tab: string, q: string, lembaga: string|null}  $filters
     * @return array{rows: list<LoanRow>, page: array{current: int, last: int, total: int}}
     */
    public function list(string $tenantId, array $filters, int $page, ?string $membershipId = null): array
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->assets->picRoomIds();

        if ($organizations === [] && $rooms === [] && $membershipId === null) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0]];
        }

        // Cakupan: lembaga berizin lihat, pengajuan milik sendiri, dan pinjaman barang di ruangan yang di-PIC-i.
        $query = $this->base($tenantId)->where(fn (Builder $scope) => $scope
            ->whereIn('l.organization_id', $organizations)
            ->when($membershipId !== null, fn (Builder $own) => $own->orWhere('l.requested_by', $membershipId))
            ->when($rooms !== [], fn (Builder $pic) => $pic->orWhereExists(fn (Builder $sub) => $sub->from('inv_loan_items as ri')
                ->join('inv_assets as ra', 'ra.id', '=', 'ri.asset_id')->whereColumn('ri.loan_id', 'l.id')->whereIn('ra.location_id', $rooms))));
        $statuses = match ($filters['tab']) {
            'selesai' => [LoanStatus::Finished->value],
            'pengajuan' => [LoanStatus::Requested->value],
            default => [LoanStatus::OnLoan->value],
        };
        $query->whereIn('l.status', $statuses);

        if ($filters['lembaga'] !== null) {
            $query->where('l.organization_id', $filters['lembaga']);
        }

        if ($filters['q'] !== '') {
            $term = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner
                ->whereRaw('lower(pb.name) like ?', [$term])
                ->orWhereExists(fn (Builder $sub) => $sub->from('inv_loan_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
                    ->whereColumn('i.loan_id', 'l.id')
                    ->where(fn (Builder $match) => $match->whereRaw('lower(a.code) like ?', [$term])->orWhereRaw('lower(a.name) like ?', [$term]))));
        }

        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        match ($filters['tab']) {
            'selesai' => $query->orderByDesc('l.finished_on')->orderByDesc('l.id'),
            'pengajuan' => $query->orderBy('l.created_at')->orderBy('l.id'),
            default => $query->orderBy('l.due_on')->orderBy('l.id'),
        };

        return ['rows' => $this->map($query->forPage($current, self::PER_PAGE)->get()), 'page' => ['current' => $current, 'last' => $last, 'total' => $total]];
    }

    /**
     * @return array{loan: array<string, mixed>, items: list<array{id: string, asset_id: string, code: string, name: string, tracking: string, quantity: int, returned_on: string|null, returned: array{good: int, minor: int, major: int}|null, note: string|null}>}
     */
    public function show(Loan $loan): array
    {
        $row = $this->base($loan->tenant_id)->where('l.id', $loan->id)->addSelect(['l.purpose', 'l.reject_reason', 'l.requested_by', 'pc.name as creator', 'pq.name as requester'])
            ->leftJoin('memberships as mq', 'mq.id', '=', 'l.requested_by')->leftJoin('persons as pq', 'pq.id', '=', 'mq.person_id')
            ->leftJoin('memberships as mc', 'mc.id', '=', 'l.created_by')->leftJoin('persons as pc', 'pc.id', '=', 'mc.person_id')
            ->first();
        $mapped = $this->map(collect([$row]))[0];

        $items = DB::table('inv_loan_items as i')
            ->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.loan_id', $loan->id)
            ->orderBy('a.code')
            ->get(['i.id', 'a.id as asset_id', 'a.code', 'a.name', 'a.tracking', 'i.quantity', 'i.returned_on', 'i.returned_good', 'i.returned_minor', 'i.returned_major', 'i.return_note']);

        return [
            'loan' => $mapped + [
                'purpose' => (string) $row?->purpose,
                'created_by' => $row?->creator === null ? null : (string) $row->creator,
                'reject_reason' => $row?->reject_reason === null ? null : (string) $row->reject_reason,
                'requested_by' => $row?->requested_by === null ? null : (string) $row->requested_by,
                'requester' => $row?->requester === null ? null : (string) $row->requester,
            ],
            'items' => array_values($items->map(fn (object $item): array => [
                'id' => (string) $item->id,
                'asset_id' => (string) $item->asset_id,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'tracking' => (string) $item->tracking,
                'quantity' => (int) $item->quantity,
                'returned_on' => $item->returned_on === null ? null : (string) $item->returned_on,
                'returned' => $item->returned_on === null ? null : ['good' => (int) $item->returned_good, 'minor' => (int) $item->returned_minor, 'major' => (int) $item->returned_major],
                'note' => $item->return_note === null ? null : (string) $item->return_note,
            ])->all()),
        ];
    }

    /**
     * Barang yang bisa dipinjam dari satu lembaga: Aktif, kondisi Baik, belum dipinjam (cari kode/nama; atau id tertentu).
     *
     * @param  list<string>|null  $ids
     * @param  list<string>|null  $rooms
     * @return list<LendableAsset>
     */
    public function lendable(string $tenantId, ?string $organizationId, string $query, ?array $ids = null, int $limit = 20, ?array $rooms = null): array
    {
        $builder = DB::table('inv_assets as a')
            ->join('inv_locations as r', 'r.id', '=', 'a.location_id')
            ->where('a.tenant_id', $tenantId)
            ->when($organizationId !== null, fn (Builder $inner) => $inner->where('a.organization_id', $organizationId))
            // PIC (IV-5b): hanya barang di ruangan yang di-PIC-i.
            ->when($rooms !== null, fn (Builder $inner) => $inner->whereIn('a.location_id', $rooms ?? []))
            ->where('a.status', 'AKTIF')
            ->whereRaw('a.qty_good - a.qty_loaned - a.qty_repair_good - a.qty_writeoff_good - a.qty_transfer_good > 0');

        if ($ids !== null) {
            $builder->whereIn('a.id', $ids);
        } elseif ($query !== '') {
            $term = '%'.addcslashes(mb_strtolower($query), '%_\\').'%';
            $builder->where(fn (Builder $inner) => $inner->whereRaw('lower(a.code) like ?', [$term])->orWhereRaw('lower(a.name) like ?', [$term]));
        }

        return array_values($builder->orderBy('a.code')->limit($ids === null ? $limit : 50)
            ->get(['a.id', 'a.code', 'a.name', 'a.tracking', 'a.qty_good', 'a.qty_loaned', 'a.qty_repair_good', 'a.qty_writeoff_good', 'a.qty_transfer_good', 'a.organization_id', 'r.name as location'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'tracking' => (string) $row->tracking,
                'available' => (string) $row->tracking === AssetTracking::Unit->value ? 1 : (int) $row->qty_good - (int) $row->qty_loaned - (int) $row->qty_repair_good - (int) $row->qty_writeoff_good - (int) $row->qty_transfer_good,
                'location' => (string) $row->location,
                'organization_id' => (string) $row->organization_id,
            ])->all());
    }

    /**
     * Pinjaman berjalan untuk satu aset (detail aset).
     *
     * @return list<array{id: string, borrower: string, quantity: int, due_on: string, late: bool}>
     */
    public function activeForAsset(string $assetId): array
    {
        $today = BusinessClock::todayString();

        return array_values(DB::table('inv_loan_items as i')
            ->join('inv_loans as l', 'l.id', '=', 'i.loan_id')
            ->join('memberships as m', 'm.id', '=', 'l.borrower_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.asset_id', $assetId)
            ->whereNull('i.returned_on')
            ->where('l.status', LoanStatus::OnLoan->value)
            ->orderBy('l.due_on')
            ->get(['l.id', 'p.name', 'i.quantity', 'l.due_on'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'borrower' => (string) $row->name,
                'quantity' => (int) $row->quantity,
                'due_on' => (string) $row->due_on,
                'late' => (string) $row->due_on < $today,
            ])->all());
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_loans as l')
            ->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->join('memberships as mb', 'mb.id', '=', 'l.borrower_id')
            ->join('persons as pb', 'pb.id', '=', 'mb.person_id')
            ->join('memberships as mr', 'mr.id', '=', 'l.responsible_id')
            ->join('persons as pr', 'pr.id', '=', 'mr.person_id')
            ->where('l.tenant_id', $tenantId)
            ->select(['l.id', 'l.borrower_kind', 'l.loaned_on', 'l.due_on', 'l.finished_on', 'l.status', 'l.borrower_id', 'l.responsible_id', 'o.name as organization', 'pb.name as borrower', 'pr.name as responsible'])
            ->selectSub(fn (Builder $sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->selectRaw('count(*)'), 'items')
            ->selectSub(fn (Builder $sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->whereNull('i.returned_on')->selectRaw('count(*)'), 'outstanding');
    }

    /**
     * @param  iterable<\stdClass|null>  $rows
     * @return list<LoanRow>
     */
    private function map($rows): array
    {
        $today = BusinessClock::todayString();
        $result = [];

        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }

            $status = LoanStatus::from((string) $row->status);
            $kind = BorrowerKind::from((string) $row->borrower_kind);
            $result[] = [
                'id' => (string) $row->id,
                'borrower' => (string) $row->borrower,
                'borrower_kind' => $kind->value,
                'borrower_kind_label' => $kind->label(),
                'responsible' => $row->responsible_id === $row->borrower_id ? null : (string) $row->responsible,
                'organization' => (string) $row->organization,
                'loaned_on' => $row->loaned_on === null ? null : (string) $row->loaned_on,
                'due_on' => (string) $row->due_on,
                'finished_on' => $row->finished_on === null ? null : (string) $row->finished_on,
                'status' => $status->value,
                'status_label' => $status->label(),
                'late' => $status === LoanStatus::OnLoan && (string) $row->due_on < $today,
                'items' => (int) $row->items,
                'outstanding' => (int) $row->outstanding,
            ];
        }

        return $result;
    }
}
