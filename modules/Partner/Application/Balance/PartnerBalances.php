<?php

namespace Modules\Partner\Application\Balance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Contracts\PartnerBillingRegistry;
use Modules\Partner\Domain\Settlement\SettlementStatus;

/**
 * Saldo mitra & daftar utang (PRD-015 §7.2, MT-4). Dihitung dari hak, settlement, dan tagihan; tidak disimpan, supaya
 * tidak pernah berbeda dari sumbernya. Pemanggil selalu menyebut batasnya: lembaga dalam cakupan, atau id mitra yang login.
 *
 * Utang ke mitra (`payable`) = siap + diproses + belum lunas + ditahan = Utang mitra di neraca. `later` di luar itu:
 * tagihannya bulan mendatang, jadi belum masuk neraca.
 *
 * @phpstan-type BalanceRow array{partner_id: string, partner: string, organization_id: string, organization: string, ready: int, in_process: int, unpaid: int, held: int, later: int, paid_out: int, payable: int}
 * @phpstan-type Move array{date: string, amount_in: int, amount_out: int, count: int, balance: int, settlement_id: string|null, settlement: string|null}
 */
final class PartnerBalances
{
    public const PER_PAGE = 20;

    public function __construct(private readonly PartnerBillingRegistry $billings) {}

    /**
     * Satu baris per mitra × lembaga; yang semua angkanya nol tidak ikut.
     *
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @return list<BalanceRow> urut lembaga lalu mitra
     */
    public function rows(string $tenantId, ?array $organizationIds, ?string $partnerId = null): array
    {
        $today = BusinessClock::todayString();
        $sums = [];
        $empty = ['ready' => 0, 'in_process' => 0, 'later' => 0, 'paid_out' => 0, 'due' => 0, 'issued' => 0, 'unpaid' => 0];

        foreach (DB::table('pt_entitlements as e')
            ->leftJoin('pt_settlements as s', 's.id', '=', 'e.settlement_id')
            ->where('e.tenant_id', $tenantId)->whereNull('e.withdrawn_at')
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('e.organization_id', $organizationIds ?? []))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('e.partner_id', $partnerId))
            ->groupBy('e.partner_id', 'e.organization_id')
            ->select(['e.partner_id', 'e.organization_id'])
            ->selectRaw('coalesce(sum(e.net) filter (where e.settlement_id is null and e.available_on <= ?), 0) as ready', [$today])
            ->selectRaw('coalesce(sum(e.net) filter (where e.settlement_id is null and e.available_on > ?), 0) as later', [$today])
            ->selectRaw('coalesce(sum(e.net) filter (where s.status = ?), 0) as paid_out', [SettlementStatus::Paid->value])
            ->selectRaw('coalesce(sum(e.net) filter (where e.settlement_id is not null and s.status <> ?), 0) as in_process', [SettlementStatus::Paid->value])
            ->selectRaw('coalesce(sum(e.net) filter (where e.available_on <= ?), 0) as due', [$today])
            ->get() as $row) {
            $sums["{$row->organization_id}:{$row->partner_id}"] = [
                'ready' => (int) $row->ready, 'in_process' => (int) $row->in_process, 'later' => (int) $row->later,
                'paid_out' => (int) $row->paid_out, 'due' => (int) $row->due,
            ] + $empty;
        }

        foreach ($this->billings->all() as $billing) {
            foreach ($billing->totals($tenantId, $organizationIds, $partnerId, $today) as $total) {
                $key = "{$total['organization_id']}:{$total['partner_id']}";
                $sums[$key] ??= $empty;
                $sums[$key]['issued'] += $total['issued'];
                $sums[$key]['unpaid'] += $total['unpaid'];
            }
        }

        $partners = DB::table('pt_partners')->where('tenant_id', $tenantId)->pluck('name', 'id');
        $organizations = DB::table('organizations')->where('tenant_id', $tenantId)->pluck('name', 'id');
        $rows = [];

        foreach ($sums as $key => $sum) {
            [$organizationId, $id] = explode(':', $key);
            // Sudah lunas dan bulannya tiba, tetapi tidak ada haknya: santrinya sudah berhenti (§7.1).
            $held = $sum['issued'] - $sum['unpaid'] - $sum['due'];
            $row = [
                'partner_id' => $id, 'partner' => (string) $partners[$id],
                'organization_id' => $organizationId, 'organization' => (string) $organizations[$organizationId],
                'ready' => $sum['ready'], 'in_process' => $sum['in_process'], 'unpaid' => $sum['unpaid'], 'held' => $held,
                'later' => $sum['later'], 'paid_out' => $sum['paid_out'],
                'payable' => $sum['ready'] + $sum['in_process'] + $sum['unpaid'] + $held,
            ];

            if ($row['payable'] !== 0 || $held !== 0 || $row['later'] !== 0 || $row['paid_out'] !== 0) {
                $rows[] = $row;
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['organization'], mb_strtolower($a['partner'])] <=> [$b['organization'], mb_strtolower($b['partner'])]);

        return $rows;
    }

    /**
     * Riwayat saldo seperti mutasi rekening, terbaru dulu: hak masuk (dijumlah per hari) dan pembayaran yang keluar.
     * Saldo berjalan = siap diambil + sedang diproses.
     *
     * @return array{rows: list<Move>, total: int, page: int, last_page: int}
     */
    public function history(string $tenantId, string $partnerId, int $page): array
    {
        $today = BusinessClock::todayString();
        $moves = DB::table('pt_entitlements')
            ->where('tenant_id', $tenantId)->where('partner_id', $partnerId)->whereNull('withdrawn_at')->where('available_on', '<=', $today)
            ->groupBy('available_on')
            // Hak dihitung sebelum pembayaran di hari yang sama, supaya saldo berjalan tidak pernah minus.
            ->selectRaw('available_on as moved_on, 0 as step, sum(net) as amount_in, 0 as amount_out, count(*) as items, null::uuid as settlement_id, null as settlement')
            ->unionAll(DB::table('pt_settlements')
                ->where('tenant_id', $tenantId)->where('partner_id', $partnerId)->where('status', SettlementStatus::Paid->value)
                ->selectRaw('paid_on, 1, 0, total, item_count, id, number'));
        $total = DB::query()->fromSub($moves, 'm')->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);
        $running = DB::query()->fromSub($moves, 'm')->selectRaw('m.*, sum(m.amount_in - m.amount_out) over (order by m.moved_on, m.step, m.settlement) as balance');
        $rows = [];

        foreach (DB::query()->fromSub($running, 'r')->orderByDesc('moved_on')->orderByDesc('step')->orderByDesc('settlement')
            ->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get() as $row) {
            $rows[] = [
                'date' => substr((string) $row->moved_on, 0, 10), 'amount_in' => (int) $row->amount_in, 'amount_out' => (int) $row->amount_out,
                'count' => (int) $row->items, 'balance' => (int) $row->balance,
                'settlement_id' => $row->settlement_id === null ? null : (string) $row->settlement_id,
                'settlement' => $row->settlement === null ? null : (string) $row->settlement,
            ];
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $last];
    }
}
