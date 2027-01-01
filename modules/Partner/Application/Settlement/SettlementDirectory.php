<?php

namespace Modules\Partner\Application\Settlement;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementOrigin;
use Modules\Partner\Domain\Settlement\SettlementStatus;

/**
 * Bacaan hak mitra & settlement (PRD-015 §7, §9). Pemanggil selalu menyebut batasnya: daftar lembaga dalam cakupan
 * (petugas) atau id mitra dari akun yang login (Usaha saya).
 *
 * @phpstan-type ReadyRow array{partner_id: string, partner: string, organization_id: string, organization: string, ready_count: int, ready: int, later: int}
 * @phpstan-type SettlementRow array{id: string, number: string, partner_id: string, partner: string, organization_id: string, organization: string, cutoff_on: string, total: int, item_count: int, status: string, status_label: string, paid_on: string|null, created_on: string, origin: string, requested_total: int|null, requested_count: int|null, checked_on: string|null, checked_by: string|null, receipt: string|null, receipt_on: string|null, receipt_note: string|null}
 */
final class SettlementDirectory
{
    public const PER_PAGE = 30;

    /**
     * Hak yang belum masuk settlement per mitra × lembaga: siap dibayarkan hari ini, dan yang bulannya belum tiba.
     *
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @return list<ReadyRow>
     */
    public function ready(string $tenantId, ?array $organizationIds, ?string $partnerId = null): array
    {
        $today = BusinessClock::todayString();
        $rows = [];

        foreach (DB::table('pt_entitlements as e')
            ->join('pt_partners as p', 'p.id', '=', 'e.partner_id')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->where('e.tenant_id', $tenantId)
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('e.organization_id', $organizationIds ?? []))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('e.partner_id', $partnerId))
            ->whereNull('e.settlement_id')->whereNull('e.withdrawn_at')
            ->groupBy('e.partner_id', 'p.name', 'e.organization_id', 'o.name')
            ->orderBy('p.name')->orderBy('o.name')
            ->select(['e.partner_id', 'p.name as partner', 'e.organization_id', 'o.name as organization'])
            ->selectRaw('count(*) filter (where e.available_on <= ?) as ready_count', [$today])
            ->selectRaw('coalesce(sum(e.net) filter (where e.available_on <= ?), 0) as ready', [$today])
            ->selectRaw('coalesce(sum(e.net) filter (where e.available_on > ?), 0) as later', [$today])
            ->get() as $row) {
            $rows[] = [
                'partner_id' => (string) $row->partner_id, 'partner' => (string) $row->partner,
                'organization_id' => (string) $row->organization_id, 'organization' => (string) $row->organization,
                'ready_count' => (int) $row->ready_count, 'ready' => (int) $row->ready, 'later' => (int) $row->later,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @param  bool  $requestedOnly  hanya yang diajukan mitra; yang menunggu diperiksa di atas (halaman kasir)
     * @return array{rows: list<SettlementRow>, total: int, page: int, last_page: int}
     */
    public function list(string $tenantId, ?array $organizationIds, ?string $partnerId, ?SettlementStatus $status, int $page, bool $requestedOnly = false): array
    {
        $query = $this->base($tenantId)
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('s.organization_id', $organizationIds ?? []))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('s.partner_id', $partnerId))
            ->when($status !== null, fn (Builder $query) => $query->where('s.status', $status?->value))
            ->when($requestedOnly, fn (Builder $query) => $query->where('s.origin', SettlementOrigin::Partner->value)->orderByRaw("CASE WHEN s.status = 'DIAJUKAN' THEN 0 ELSE 1 END"));
        $total = (clone $query)->reorder()->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);
        $rows = [];

        foreach ($query->orderByDesc('s.created_at')->orderByDesc('s.id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get() as $row) {
            $rows[] = self::row($row);
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $last];
    }

    public function find(string $tenantId, string $id): ?Settlement
    {
        return Str::isUuid($id) ? Settlement::query()->where('tenant_id', $tenantId)->whereKey($id)->first() : null;
    }

    /**
     * @return SettlementRow
     */
    public function describe(Settlement $settlement): array
    {
        return self::row($this->base($settlement->tenant_id)->where('s.id', $settlement->id)->sole());
    }

    /**
     * Yang tidak lolos pemeriksaan punya `reject_reason` dan tidak ikut total.
     *
     * @return list<array{id: string, kind_label: string, description: string, gross: int, fee: int, net: int, reject_reason: string|null}>
     */
    public function items(Settlement $settlement): array
    {
        $rows = [];

        foreach (DB::table('pt_settlement_items')->where('settlement_id', $settlement->id)
            // Bulan-bulan satu santri berdampingan, urut waktu.
            ->orderBy('kind')->orderByRaw("split_part(description, ' — ', 1)")->orderBy('id')->get() as $row) {
            $rows[] = ['id' => (string) $row->id, 'kind_label' => BusinessKind::from((string) $row->kind)->label(), 'description' => (string) $row->description, 'gross' => (int) $row->gross, 'fee' => (int) $row->fee, 'net' => (int) $row->net, 'reject_reason' => $row->reject_reason === null ? null : (string) $row->reject_reason];
        }

        return $rows;
    }

    /**
     * Penarikan mitra yang menunggu diperiksa kasir (kartu Beranda).
     *
     * @param  list<string>  $organizationIds
     */
    public function countRequested(string $tenantId, array $organizationIds): int
    {
        return DB::table('pt_settlements')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)->where('status', SettlementStatus::Requested->value)->count();
    }

    /**
     * Penarikan yang diajukan mitra dan belum selesai, per lembaga.
     *
     * @return array<string, string> id lembaga → nomor
     */
    public function openWithdrawals(string $tenantId, string $partnerId): array
    {
        $numbers = [];

        foreach (DB::table('pt_settlements')->where('tenant_id', $tenantId)->where('partner_id', $partnerId)->where('origin', SettlementOrigin::Partner->value)
            ->whereIn('status', SettlementStatus::UNFINISHED)->pluck('number', 'organization_id') as $organizationId => $number) {
            $numbers[(string) $organizationId] = is_string($number) ? $number : '';
        }

        return $numbers;
    }

    private static function day(string $timestamp): string
    {
        return CarbonImmutable::parse($timestamp)->setTimezone(BusinessClock::timezone())->toDateString();
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('pt_settlements as s')
            ->join('pt_partners as p', 'p.id', '=', 's.partner_id')
            ->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->where('s.tenant_id', $tenantId)
            ->leftJoin('memberships as cm', 'cm.id', '=', 's.checked_by')
            ->leftJoin('persons as cp', 'cp.id', '=', 'cm.person_id')
            ->select(['s.*', 'p.name as partner', 'o.name as organization', 'cp.name as checked_by_name']);
    }

    /**
     * @return SettlementRow
     */
    private static function row(\stdClass $row): array
    {
        $status = SettlementStatus::from((string) $row->status);

        return [
            'id' => (string) $row->id, 'number' => (string) $row->number,
            'partner_id' => (string) $row->partner_id, 'partner' => (string) $row->partner,
            'organization_id' => (string) $row->organization_id, 'organization' => (string) $row->organization,
            'cutoff_on' => substr((string) $row->cutoff_on, 0, 10), 'total' => (int) $row->total, 'item_count' => (int) $row->item_count,
            'status' => $status->value, 'status_label' => $status->label(),
            'paid_on' => $row->paid_on === null ? null : substr((string) $row->paid_on, 0, 10),
            'created_on' => self::day((string) $row->created_at),
            'origin' => (string) $row->origin,
            'requested_total' => $row->requested_total === null ? null : (int) $row->requested_total,
            'requested_count' => $row->requested_count === null ? null : (int) $row->requested_count,
            'checked_on' => $row->checked_at === null ? null : self::day((string) $row->checked_at),
            'checked_by' => $row->checked_by_name === null ? null : (string) $row->checked_by_name,
            'receipt' => $row->receipt_status === null ? null : (string) $row->receipt_status,
            'receipt_on' => $row->receipt_at === null ? null : self::day((string) $row->receipt_at),
            'receipt_note' => $row->receipt_note === null ? null : (string) $row->receipt_note,
        ];
    }
}
