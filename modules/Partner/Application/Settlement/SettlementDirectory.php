<?php

namespace Modules\Partner\Application\Settlement;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementStatus;

/**
 * Bacaan hak mitra & settlement (PRD-015 §7, §9). Pemanggil selalu menyebut batasnya: daftar lembaga dalam cakupan
 * (petugas) atau id mitra dari akun yang login (Usaha saya).
 *
 * @phpstan-type ReadyRow array{partner_id: string, partner: string, organization_id: string, organization: string, ready_count: int, ready: int, later: int}
 * @phpstan-type SettlementRow array{id: string, number: string, partner_id: string, partner: string, organization_id: string, organization: string, cutoff_on: string, total: int, item_count: int, status: string, status_label: string, paid_on: string|null, created_on: string}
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
     * @return array{rows: list<SettlementRow>, total: int, page: int, last_page: int}
     */
    public function list(string $tenantId, ?array $organizationIds, ?string $partnerId, ?SettlementStatus $status, int $page): array
    {
        $query = $this->base($tenantId)
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('s.organization_id', $organizationIds ?? []))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('s.partner_id', $partnerId))
            ->when($status !== null, fn (Builder $query) => $query->where('s.status', $status?->value));
        $total = (clone $query)->count();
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
     * @return list<array{id: string, kind_label: string, description: string, gross: int, fee: int, net: int}>
     */
    public function items(Settlement $settlement): array
    {
        $rows = [];

        foreach (DB::table('pt_settlement_items')->where('settlement_id', $settlement->id)->orderBy('kind')->orderBy('id')->get() as $row) {
            $rows[] = ['id' => (string) $row->id, 'kind_label' => BusinessKind::from((string) $row->kind)->label(), 'description' => (string) $row->description, 'gross' => (int) $row->gross, 'fee' => (int) $row->fee, 'net' => (int) $row->net];
        }

        return $rows;
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('pt_settlements as s')
            ->join('pt_partners as p', 'p.id', '=', 's.partner_id')
            ->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->where('s.tenant_id', $tenantId)
            ->select(['s.*', 'p.name as partner', 'o.name as organization']);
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
            'created_on' => CarbonImmutable::parse((string) $row->created_at)->setTimezone(BusinessClock::timezone())->toDateString(),
        ];
    }
}
