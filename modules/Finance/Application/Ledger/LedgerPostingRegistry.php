<?php

namespace Modules\Finance\Application\Ledger;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Finance\Contracts\LedgerPostingRejected;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Ledger\AccountGroup;
use Modules\Finance\Domain\Ledger\JournalSource;
use Modules\Finance\Domain\Payment\PaymentStatus;
use stdClass;

/** Implementasi `LedgerPostings` (PRD-013 IV-14 §18.1, §18.4). */
final class LedgerPostingRegistry implements LedgerPostings
{
    public function __construct(private readonly LedgerLock $lock) {}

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

    public function status(string $tenantId): array
    {
        $row = DB::table('fn_ledger_settings')->where('tenant_id', $tenantId)->first(['start_date', 'locked_through']);

        return [
            'active' => $row !== null && $row->start_date !== null,
            'start_date' => $row?->start_date === null ? null : substr((string) $row->start_date, 0, 10),
            'locked_through' => $row?->locked_through === null ? null : substr((string) $row->locked_through, 0, 10),
        ];
    }

    public function ledgerOrganization(string $tenantId, string $organizationId): ?string
    {
        return DB::table('organizations')->where('tenant_id', $tenantId)->where('id', $organizationId)
            ->where('type', OrganizationType::Lembaga->value)->where('status', OrganizationStatus::Active->value)->exists() ? $organizationId : null;
    }

    public function post(string $tenantId, string $sourceId, string $date, string $description, array $lines, ?string $actorId): string
    {
        $status = $this->status($tenantId);

        if (! $status['active'] || $status['start_date'] === null) {
            throw new LedgerPostingRejected('Pembukuan belum aktif. Atur tanggal mulai pembukuan dulu.');
        }

        if ($date < $status['start_date']) {
            throw new LedgerPostingRejected('Tanggal jurnal sebelum tanggal mulai pembukuan ('.LedgerDate::long($status['start_date']).').');
        }

        try {
            $this->lock->assertOpen($tenantId, $date);
        } catch (FinanceException $exception) {
            throw new LedgerPostingRejected($exception->getMessage());
        }

        $accountIds = array_values(array_unique(array_column($lines, 'account_id')));
        $valid = DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId)->whereIn('id', $accountIds)
            ->where('is_active', true)->where('is_header', false)->where('is_cash', false)->count();

        if ($lines === [] || $valid !== count($accountIds)) {
            throw new LedgerPostingRejected('Akun jurnal tidak aktif atau bukan akun posting. Periksa pengaturan akun kategori aset.');
        }

        $debit = 0;
        $credit = 0;

        foreach ($lines as $line) {
            if (($line['debit'] > 0) === ($line['credit'] > 0) || $line['debit'] < 0 || $line['credit'] < 0) {
                throw new LedgerPostingRejected('Setiap baris jurnal berisi debit ATAU kredit lebih dari nol.');
            }

            if ($line['organization_id'] !== null && $this->ledgerOrganization($tenantId, $line['organization_id']) === null) {
                throw new LedgerPostingRejected('Lembaga baris jurnal tidak sah.');
            }

            $debit += $line['debit'];
            $credit += $line['credit'];
        }

        if ($debit !== $credit) {
            throw new LedgerPostingRejected('Jurnal tidak seimbang.');
        }

        $organizations = array_values(array_unique(array_map(fn (array $line): string => $line['organization_id'] ?? '', $lines)));
        $id = (string) Str::uuid7();
        $sequence = (int) DB::selectOne("SELECT nextval('fn_journal_number_seq') AS n")?->n;

        DB::table('fn_journals')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'number' => sprintf('JU-%s-%06d', substr($date, 0, 4), $sequence),
            'journal_date' => $date,
            'description' => mb_substr(trim($description), 0, 200),
            'source' => JournalSource::Asset->value,
            'source_id' => $sourceId,
            'organization_id' => count($organizations) === 1 && $organizations[0] !== '' ? $organizations[0] : null,
            'amount' => $debit,
            'status' => PaymentStatus::Valid->value,
            'recorded_by_membership_id' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = [];

        foreach ($lines as $index => $line) {
            $rows[] = [
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'journal_id' => $id, 'line_no' => $index + 1, 'cash_account_id' => null,
                'account_id' => $line['account_id'], 'organization_id' => $line['organization_id'], 'debit' => $line['debit'], 'credit' => $line['credit'],
            ];
        }

        DB::table('fn_journal_lines')->insert($rows);

        return $id;
    }

    public function void(string $tenantId, string $journalId, string $reason): void
    {
        $journal = DB::table('fn_journals')->where('tenant_id', $tenantId)->where('id', $journalId)->lockForUpdate()->first(['source', 'status', 'journal_date']);

        if ($journal === null || (string) $journal->source !== JournalSource::Asset->value) {
            throw new LedgerPostingRejected('Jurnal aset tidak ditemukan.');
        }

        if ((string) $journal->status !== PaymentStatus::Valid->value) {
            return;
        }

        try {
            $this->lock->assertChangeable($tenantId, (string) $journal->journal_date);
        } catch (FinanceException $exception) {
            throw new LedgerPostingRejected($exception->getMessage());
        }

        DB::table('fn_journals')->where('id', $journalId)->update(['status' => PaymentStatus::Void->value, 'void_reason' => mb_substr($reason, 0, 200), 'updated_at' => now()]);
    }

    public function balances(string $tenantId, array $accountIds, string $through): array
    {
        if ($accountIds === []) {
            return [];
        }

        $rows = [];

        foreach (DB::table('fn_journal_lines as l')->join('fn_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.tenant_id', $tenantId)->where('j.status', PaymentStatus::Valid->value)->where('j.journal_date', '<=', $through)
            ->whereIn('l.account_id', $accountIds)
            ->groupBy('l.account_id', 'l.organization_id')
            ->selectRaw('l.account_id, l.organization_id, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as balance')
            ->get() as $row) {
            $rows[] = [
                'account_id' => (string) $row->account_id,
                'organization_id' => $row->organization_id === null ? null : (string) $row->organization_id,
                'balance' => (int) $row->balance,
            ];
        }

        return $rows;
    }
}
