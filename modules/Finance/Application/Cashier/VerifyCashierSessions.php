<?php

namespace Modules\Finance\Application\Cashier;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Cash\CashBalances;
use Modules\Finance\Application\Cash\ManageCashAccounts;
use Modules\Finance\Application\Cash\ManageCashCategories;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Domain\Cash\CashDirection;
use Modules\Finance\Domain\Cash\CashEntrySource;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Payment\PaymentStatus;
use stdClass;

/**
 * Pemeriksaan sesi kasir oleh bendahara (PRD-017 §4 butir 5 & §7, TK-2). Izin `finance.cashier.verify` dicek pemanggil.
 *
 * Selisih akhir = uang yang dihitung bendahara − angka sistem SAAT DIPERIKSA. Angka sistemnya dihitung ulang, bukan
 * diambil dari penutupan: bila kuitansi ganda dibatalkan sesudah sesi ditutup, kekurangannya sudah hilang dari buku kas
 * dan tidak boleh dibebankan lagi sebagai selisih.
 *
 * Selisih bukan nol → satu baris buku kas di Kas tunai lembaga, bertanggal hari pemeriksaan; jurnalnya dibuat mesin
 * pembukuan (lebih → Pendapatan selisih kas, kurang → Beban selisih kas, OD-TK-04).
 */
final class VerifyCashierSessions
{
    public function __construct(
        private readonly CashierDrawer $drawer,
        private readonly ManageCashAccounts $accounts,
        private readonly ManageCashCategories $categories,
        private readonly CashBalances $balances,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return int selisih akhir
     *
     * @throws FinanceException
     */
    public function verify(string $sessionId, string $membershipId, mixed $received, string $note): int
    {
        $amount = Rupiah::parse($received, 'amount', 'uang yang diterima', 0, ManageCashierSessions::MAX_AMOUNT);

        return DB::transaction(function () use ($sessionId, $membershipId, $amount, $note): int {
            $session = $this->lock($sessionId, $membershipId);
            $expected = $this->drawer->totals($sessionId)['expected'];
            $counted = (int) $session->counted_amount;
            // Uang koreksi bisa sudah dikembalikan dari uang ini, jadi dua angka ini sama-sama wajar tanpa catatan.
            $agrees = in_array($amount, [$counted, $counted + $expected - (int) $session->expected_amount], true);
            $note = $agrees && trim($note) === '' ? null : ManageCashierSessions::note($note, $agrees ? 'Catatan' : 'Uang yang diterima berbeda dari hitungan kasir. Catatan');
            $difference = $amount - $expected;

            if ($difference !== 0) {
                $this->recordDifference($session, $membershipId, $difference);
            }

            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update([
                'status' => CashierSessionStatus::Verified->value, 'verified_by_membership_id' => $membershipId, 'verified_at' => now(),
                'verified_amount' => $amount, 'verified_expected' => $expected, 'verified_note' => $note, 'updated_at' => now(),
            ]);
            $this->record(FinanceAuditAction::CASHIER_SESSION_VERIFIED, $session, ['seharusnya' => $expected, 'hitungan_kasir' => $counted, 'diterima' => $amount, 'selisih' => $difference]);

            return $difference;
        });
    }

    /**
     * Kembalikan ke kasir untuk dihitung ulang.
     *
     * @throws FinanceException
     */
    public function giveBack(string $sessionId, string $membershipId, string $note): void
    {
        $note = ManageCashierSessions::note($note, 'Catatan untuk kasir');

        DB::transaction(function () use ($sessionId, $membershipId, $note): void {
            $session = $this->lock($sessionId, $membershipId);
            $count = (int) $session->return_count + 1;
            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update([
                'status' => CashierSessionStatus::Returned->value, 'returned_by_membership_id' => $membershipId, 'returned_at' => now(),
                'returned_note' => $note, 'return_count' => $count, 'updated_at' => now(),
            ]);
            $this->record(FinanceAuditAction::CASHIER_SESSION_RETURNED, $session, ['pengembalian_ke' => $count]);
        });
    }

    /**
     * @throws FinanceException
     */
    private function lock(string $sessionId, string $membershipId): stdClass
    {
        $session = DB::table('fn_cashier_sessions')->where('id', $sessionId)->lockForUpdate()->first();

        if ($session === null || (string) $session->status !== CashierSessionStatus::Closed->value) {
            throw FinanceException::make('form', 'Sesi ini tidak sedang menunggu diperiksa. Muat ulang halaman.');
        }

        if ((string) $session->cashier_membership_id === $membershipId) {
            throw FinanceException::make('form', 'Sesi Anda sendiri harus diperiksa orang lain.');
        }

        return $session;
    }

    /**
     * @throws FinanceException
     */
    private function recordDifference(stdClass $session, string $membershipId, int $difference): void
    {
        $tenantId = (string) $session->tenant_id;
        $organizationId = (string) $session->organization_id;
        $over = $difference > 0;
        $accountId = $this->accounts->cashAccountId($tenantId, $organizationId);
        DB::table('fn_cash_accounts')->where('id', $accountId)->lockForUpdate()->first(['id']);

        if ($this->balances->balance($accountId) + $difference < 0) {
            throw FinanceException::make('form', 'Selisih kurang ini lebih besar daripada saldo Kas tunai di buku kas. Periksa dulu saldo Kas tunai lembaga ini.');
        }

        $day = substr((string) $session->business_date, 0, 10);
        DB::table('fn_cash_entries')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'account_id' => $accountId,
            'category_id' => $this->categories->systemId($tenantId, $over ? ManageCashCategories::SYSTEM_CASH_OVER : ManageCashCategories::SYSTEM_CASH_SHORT),
            'entry_date' => BusinessClock::todayString(), 'direction' => ($over ? CashDirection::In : CashDirection::Out)->value, 'amount' => abs($difference),
            'description' => 'Selisih kas '.($over ? 'lebih' : 'kurang').' — sesi kasir '.implode('/', array_reverse(explode('-', $day))),
            'source' => CashEntrySource::CashierDifference->value, 'source_id' => (string) $session->id, 'status' => PaymentStatus::Valid->value,
            'recorded_by_membership_id' => $membershipId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Isi catatan tidak masuk audit (§10.1).
     *
     * @param  array<string, int>  $data
     */
    private function record(string $action, stdClass $session, array $data): void
    {
        $this->audit->record($action, FinanceAuditAction::SUBJECT_CASHIER_SESSION, (string) $session->id, ['tanggal' => substr((string) $session->business_date, 0, 10)] + $data, organizationId: (string) $session->organization_id, tenantId: (string) $session->tenant_id);
    }
}
