<?php

namespace Modules\Finance\Application\Ledger;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Contracts\PartnerPayables;

/**
 * Isi kontrak PartnerPayables (PRD-007 §20, PRD-015 §7.2).
 */
final class PartnerPayableBalances implements PartnerPayables
{
    public function __construct(
        private readonly LedgerSetup $setup,
        private readonly ChartOfAccounts $accounts,
        private readonly JournalProjector $projector,
    ) {}

    public function balances(string $tenantId, ?array $organizationIds, string $asOf): array
    {
        $settings = $this->setup->settings($tenantId);

        if (! $settings['active']) {
            return ['state' => self::NOT_STARTED, 'balances' => []];
        }

        // Transaksi yang baru saja dicatat dijurnal dulu, sama seperti halaman Neraca & Jurnal.
        if ($settings['needs_rebuild'] || $settings['rebuilding'] || $this->projector->processQueue($tenantId) > 0) {
            return ['state' => self::PENDING, 'balances' => []];
        }

        $balances = [];
        $accountId = $this->accounts->keyed($tenantId)[ChartOfAccounts::KEY_PARTNER_PAYABLE] ?? null;

        if ($accountId === null) {
            return ['state' => self::READY, 'balances' => []];
        }

        foreach (LedgerQuery::validLines($tenantId)
            ->where('l.account_id', $accountId)
            ->whereNotNull('l.organization_id')
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('l.organization_id', $organizationIds ?? []))
            ->where('j.journal_date', '<=', $asOf)
            ->groupBy('l.organization_id')
            ->get(['l.organization_id', DB::raw('SUM(l.credit - l.debit) AS total')]) as $row) {
            if ((int) $row->total !== 0) {
                $balances[(string) $row->organization_id] = (int) $row->total;
            }
        }

        return ['state' => self::READY, 'balances' => $balances];
    }
}
