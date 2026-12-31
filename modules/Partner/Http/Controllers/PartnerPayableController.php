<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\PartnerPayables;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Balance\PartnerBalances;
use Modules\Partner\Application\Partner\PartnerDirectory;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Daftar utang mitra (PRD-015 §7.2, MT-4): rincian akun Utang mitra per mitra, hanya lembaga dalam cakupan
 * `partner.partners.view`, dan pencocokannya dengan neraca.
 *
 * @phpstan-import-type BalanceRow from PartnerBalances
 */
final class PartnerPayableController
{
    use HandlesPartnerActions;

    public function __invoke(PartnerDirectory $partners, PartnerBalances $balances, PartnerPayables $payables): Response
    {
        Gate::authorize(PartnerAccess::VIEW);
        $nodes = $partners->scope();
        $today = BusinessClock::todayString();
        $ledger = $payables->balances($this->tenantId(), $nodes, $today);
        $groups = [];

        foreach ($balances->rows($this->tenantId(), $nodes) as $row) {
            $groups[$row['organization_id']]['organization'] = $row['organization'];
            $groups[$row['organization_id']]['rows'][] = $row;
        }

        $result = [];

        foreach ($groups as $organizationId => $group) {
            $result[] = [
                'organization_id' => $organizationId, 'organization' => $group['organization'], 'rows' => $group['rows'],
                'payable' => array_sum(array_column($group['rows'], 'payable')),
                'ledger' => $ledger['state'] === PartnerPayables::READY ? ($ledger['balances'][$organizationId] ?? 0) : null,
            ];
        }

        return Inertia::render('partner/payables', ['groups' => $result, 'ledgerState' => $ledger['state'], 'asOf' => $today]);
    }
}
