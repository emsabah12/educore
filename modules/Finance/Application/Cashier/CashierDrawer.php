<?php

namespace Modules\Finance\Application\Cashier;

use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Domain\Cash\CashEntrySource;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Domain\Payment\PaymentStatus;
use Modules\Finance\Domain\Savings\SavingsEntryKind;
use stdClass;

/**
 * Penjaga laci kasir (PRD-017 §4–§6, TK-1): menentukan sesi sebuah transaksi, dan menolak yang melanggar aturan sesi.
 * Selalu dipanggil DI DALAM transaksi pencatatnya. Baris sesi dikunci, jadi transaksi yang bersamaan dan penghitungan
 * uang saling menunggu.
 *
 * `$cashierOnly` = petugas tanpa izin kelola kas (role Kasir). Ia terikat penuh pada sesi. Bendahara dan Admin tidak
 * wajib memakai sesi, tetapi transaksi tunainya hari ini ikut masuk bila ia punya sesi terbuka.
 */
final class CashierDrawer
{
    public function __construct(private readonly CashierSessionSetting $setting) {}

    /**
     * Sesi untuk transaksi baru, atau null bila tidak memakai sesi.
     *
     * @param  string  $dateField  nama isian tanggal di form, untuk pesan galat
     *
     * @throws FinanceException
     */
    public function attach(string $tenantId, string $organizationId, ?string $membershipId, bool $cash, string $date, string $dateField, bool $cashierOnly): ?string
    {
        if ($membershipId === null) {
            return null;
        }

        $session = $this->current($organizationId, $membershipId, lock: true);
        $today = BusinessClock::todayString();
        $status = $session === null ? null : (string) $session->status;

        // Transfer & tabungan tidak lewat laci: hanya ditandai supaya tampil di laporan sesinya.
        if (! $cash) {
            return $session !== null && $status === CashierSessionStatus::Open->value && self::day($session) === $today ? (string) $session->id : null;
        }

        if ($session === null) {
            if ($cashierOnly && $this->setting->required($tenantId, $organizationId)) {
                throw FinanceException::make('form', 'Buka sesi kasir dulu sebelum mencatat transaksi tunai (menu Sesi kasir).');
            }

            return null;
        }

        if ($date !== $today) {
            if ($cashierOnly) {
                throw FinanceException::make($dateField, 'Transaksi tunai di sesi kasir harus bertanggal hari ini. Untuk tanggal lain, minta bendahara mencatatnya.');
            }

            return null;
        }

        if ($status === CashierSessionStatus::Counted->value) {
            throw FinanceException::make('form', 'Uang sesi kasir Anda sudah dihitung. Selesaikan penutupannya, atau pilih Lanjutkan sesi di halaman Sesi kasir.');
        }

        if (self::day($session) !== $today) {
            throw FinanceException::make('form', 'Sesi kasir Anda dari hari sebelumnya belum ditutup. Tutup dulu di halaman Sesi kasir.');
        }

        return (string) $session->id;
    }

    /**
     * Uang keluar tidak boleh melebihi isi laci. Jumlahnya tidak disebut, supaya hitungan fisik nanti tetap jujur (§4).
     *
     * @throws FinanceException
     */
    public function assertEnough(string $sessionId, int $amount, string $field): void
    {
        if ($this->totals($sessionId)['expected'] < $amount) {
            throw FinanceException::make($field, 'Uang di laci tidak cukup menurut catatan sesi ini. Minta tambahan ke bendahara atau bayar lewat cara lain.');
        }
    }

    /**
     * Bolehkah transaksi ini dibatalkan (§6)? $refund = uang tunai yang harus dikembalikan dari laci.
     *
     * @throws FinanceException
     */
    public function assertVoidable(string $tenantId, string $organizationId, ?string $sessionId, ?string $membershipId, int $refund, bool $cashierOnly): void
    {
        if ($sessionId === null) {
            if ($cashierOnly && $this->setting->required($tenantId, $organizationId)) {
                throw FinanceException::make('form', 'Transaksi ini dicatat di luar sesi Anda. Minta bendahara membatalkannya.');
            }

            return;
        }

        $session = DB::table('fn_cashier_sessions')->where('id', $sessionId)->lockForUpdate()->first(['cashier_membership_id', 'status']);
        $status = (string) $session?->status;

        if ($cashierOnly && ((string) $session?->cashier_membership_id !== $membershipId || $status === CashierSessionStatus::Closed->value)) {
            throw FinanceException::make('form', 'Kasir hanya bisa membatalkan transaksinya sendiri selama sesinya masih terbuka. Minta bendahara membatalkannya.');
        }

        if ($status === CashierSessionStatus::Counted->value) {
            throw FinanceException::make('form', 'Uang sesi kasir ini sedang dihitung. Tunggu sampai sesinya ditutup atau dilanjutkan.');
        }

        if ($status === CashierSessionStatus::Open->value && $refund > 0) {
            $this->assertEnough($sessionId, $refund, 'form');
        }
    }

    /**
     * Isi laci dari transaksi SAH di sesi ini (§5). Hanya tunai.
     *
     * @return array{in: int, out: int, expected: int}
     */
    public function totals(string $sessionId): array
    {
        $payments = (int) DB::table('fn_payments')->where('cashier_session_id', $sessionId)
            ->where('status', PaymentStatus::Valid->value)->where('method', PaymentMethod::Cash->value)->sum('amount');
        $savings = fn (SavingsEntryKind $kind): int => (int) DB::table('fn_savings_entries')->where('cashier_session_id', $sessionId)
            ->where('status', PaymentStatus::Valid->value)->where('method', PaymentMethod::Cash->value)->where('kind', $kind->value)->sum('amount');
        $expenses = (int) DB::table('fn_cash_entries')->where('cashier_session_id', $sessionId)
            ->where('status', PaymentStatus::Valid->value)->where('source', CashEntrySource::Expense->value)->sum('amount');
        $in = $payments + $savings(SavingsEntryKind::Deposit);
        $out = $expenses + $savings(SavingsEntryKind::Withdrawal);

        return ['in' => $in, 'out' => $out, 'expected' => (int) DB::table('fn_cashier_sessions')->where('id', $sessionId)->value('opening_amount') + $in - $out];
    }

    /** Sesi kasir ini yang belum ditutup di lembaga itu. */
    public function current(string $organizationId, string $membershipId, bool $lock = false): ?stdClass
    {
        return DB::table('fn_cashier_sessions')
            ->where('organization_id', $organizationId)->where('cashier_membership_id', $membershipId)->where('status', '!=', CashierSessionStatus::Closed->value)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first(['id', 'status', 'business_date']);
    }

    /**
     * Keadaan sesi untuk halaman Kasir.
     *
     * @return array{required: bool, cashier_only: bool, session: array{id: string, status: string, stale: bool}|null}
     */
    public function state(string $tenantId, string $organizationId, string $membershipId, bool $cashierOnly): array
    {
        $session = $this->current($organizationId, $membershipId);

        return [
            'required' => $cashierOnly && $this->setting->required($tenantId, $organizationId),
            'cashier_only' => $cashierOnly,
            'session' => $session === null ? null : ['id' => (string) $session->id, 'status' => (string) $session->status, 'stale' => self::day($session) !== BusinessClock::todayString()],
        ];
    }

    private static function day(stdClass $session): string
    {
        return substr((string) $session->business_date, 0, 10);
    }
}
