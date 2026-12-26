<?php

namespace Modules\Finance\Application\Ledger;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Finance\Domain\Ledger\AccountGroup;
use stdClass;

/** Implementasi `LedgerPostings` (PRD-013 IV-14 §18.1). */
final class LedgerPostingRegistry implements LedgerPostings
{
    public function accountOptions(string $tenantId, string $group): array
    {
        $groupCase = AccountGroup::from($group);
        $rows = [];

        foreach (DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId)->where('account_group', $groupCase->value)
            ->where('is_header', false)->where('is_active', true)->where('is_cash', false)
            ->orderBy('code')->get(['id', 'code', 'name', 'normal_balance']) as $row) {
            /** @var stdClass $row */
            $rows[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'contra' => (string) $row->normal_balance !== $groupCase->normalBalance()->value,
            ];
        }

        return $rows;
    }

    public function accountIdsByCode(string $tenantId, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId)->whereIn('code', $codes)
            ->where('is_header', false)->where('is_active', true)
            ->pluck('id', 'code')->map(fn (mixed $id): string => (string) $id)->all();
    }

    public function fiscalStartMonth(string $tenantId): int
    {
        $month = DB::table('fn_ledger_settings')->where('tenant_id', $tenantId)->value('fiscal_start_month');

        return $month === null ? 1 : max(1, min(12, (int) $month));
    }
}
