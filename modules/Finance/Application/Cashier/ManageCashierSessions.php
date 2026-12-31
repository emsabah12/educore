<?php

namespace Modules\Finance\Application\Cashier;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use stdClass;

/**
 * Buka → hitung → tutup sesi kasir (PRD-017 §4, TK-1). Kepemilikan sesi dan izin dicek pemanggil.
 *
 * - Hitungan fisik disimpan dulu, baru angka sistem dibuka. Cocok → langsung DITUTUP; berbeda → DIHITUNG sampai
 *   alasannya diisi.
 * - Dari DIHITUNG kasir boleh melanjutkan sesi (mis. ada transaksi yang lupa dicatat) lalu menghitung lagi. Hitungan
 *   pertama dan jumlah percobaannya tetap tersimpan untuk pemeriksa.
 * - Sesi yang sudah ditutup tidak bisa diubah, kecuali dikembalikan bendahara: kasir menghitung ulang uangnya, tanpa
 *   transaksi baru.
 */
final class ManageCashierSessions
{
    /** Pecahan rupiah yang dihitung, terbesar dulu. */
    public const DENOMINATIONS = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];

    public const MAX_AMOUNT = 1_000_000_000;

    public const MAX_PIECES = 100_000;

    public const NOTE_MIN = 5;

    public const NOTE_MAX = 200;

    public function __construct(
        private readonly CashierDrawer $drawer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return string id sesi
     *
     * @throws FinanceException
     */
    public function open(string $tenantId, string $organizationId, string $membershipId, mixed $openingAmount): string
    {
        $amount = Rupiah::parse($openingAmount, 'opening_amount', 'saldo awal', 0, self::MAX_AMOUNT);

        return DB::transaction(function () use ($tenantId, $organizationId, $membershipId, $amount): string {
            // Dua klik bersamaan tidak membuka dua sesi.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["finance-cashier:{$organizationId}:{$membershipId}"]);

            if ($this->drawer->current($organizationId, $membershipId) !== null) {
                throw FinanceException::make('form', 'Anda masih punya sesi yang belum ditutup di lembaga ini.');
            }

            $id = (string) Str::uuid7();
            DB::table('fn_cashier_sessions')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'cashier_membership_id' => $membershipId,
                'business_date' => BusinessClock::todayString(), 'status' => CashierSessionStatus::Open->value, 'opening_amount' => $amount,
                'opened_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record(FinanceAuditAction::CASHIER_SESSION_OPENED, FinanceAuditAction::SUBJECT_CASHIER_SESSION, $id, ['tanggal' => BusinessClock::todayString(), 'saldo_awal' => $amount], organizationId: $organizationId, tenantId: $tenantId);

            return $id;
        });
    }

    /**
     * Simpan hitungan fisik, lalu bandingkan dengan sistem.
     *
     * @param  array<array-key, mixed>  $counts  pecahan → jumlah lembar/keping; kosong = 0
     * @return bool true bila cocok dan sesinya langsung ditutup
     *
     * @throws FinanceException
     */
    public function count(string $sessionId, array $counts): bool
    {
        [$pieces, $total] = self::pieces($counts);

        return DB::transaction(function () use ($sessionId, $pieces, $total): bool {
            $session = $this->lock($sessionId, CashierSessionStatus::Open, 'Sesi ini sudah dihitung atau ditutup. Muat ulang halaman.');
            $totals = $this->drawer->totals($sessionId);
            $matches = $totals['expected'] === $total;
            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update([
                'status' => ($matches ? CashierSessionStatus::Closed : CashierSessionStatus::Counted)->value,
                'counts' => json_encode($pieces, JSON_THROW_ON_ERROR), 'counted_amount' => $total,
                'first_counted_amount' => $session->first_counted_amount ?? $total, 'count_attempts' => (int) $session->count_attempts + 1,
                'cash_in' => $totals['in'], 'cash_out' => $totals['out'], 'expected_amount' => $totals['expected'],
                'closed_at' => $matches ? now() : null, 'updated_at' => now(),
            ]);

            if ($matches) {
                $this->recordClosed($sessionId);
            }

            return $matches;
        });
    }

    /**
     * Tutup sesi yang hitungannya berbeda, dengan alasan.
     *
     * @throws FinanceException
     */
    public function close(string $sessionId, string $note): void
    {
        $note = self::note($note, 'Alasan selisih');

        DB::transaction(function () use ($sessionId, $note): void {
            $this->lock($sessionId, CashierSessionStatus::Counted, 'Hitung uang fisiknya dulu.');
            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update(['status' => CashierSessionStatus::Closed->value, 'difference_note' => $note, 'closed_at' => now(), 'updated_at' => now()]);
            $this->recordClosed($sessionId);
        });
    }

    /**
     * Kembali melayani sesudah hitungan berbeda; hitungannya diulang nanti.
     *
     * @throws FinanceException
     */
    public function resume(string $sessionId): void
    {
        DB::transaction(function () use ($sessionId): void {
            $this->lock($sessionId, CashierSessionStatus::Counted, 'Sesi ini tidak sedang menunggu alasan selisih.');
            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update([
                'status' => CashierSessionStatus::Open->value, 'counts' => null, 'counted_amount' => null, 'cash_in' => null, 'cash_out' => null, 'expected_amount' => null, 'updated_at' => now(),
            ]);
        });
    }

    /**
     * Hitung ulang sesi yang dikembalikan bendahara, lalu serahkan lagi. Angka sistemnya dihitung ulang juga, karena
     * bendahara bisa sudah membatalkan transaksi yang salah.
     *
     * @param  array<array-key, mixed>  $counts
     *
     * @throws FinanceException
     */
    public function recount(string $sessionId, array $counts, string $note): void
    {
        [$pieces, $total] = self::pieces($counts);

        DB::transaction(function () use ($sessionId, $pieces, $total, $note): void {
            $session = $this->lock($sessionId, CashierSessionStatus::Returned, 'Sesi ini tidak sedang dikembalikan. Muat ulang halaman.');
            $totals = $this->drawer->totals($sessionId);
            $matches = $totals['expected'] === $total;
            DB::table('fn_cashier_sessions')->where('id', $sessionId)->update([
                'status' => CashierSessionStatus::Closed->value, 'counts' => json_encode($pieces, JSON_THROW_ON_ERROR), 'counted_amount' => $total,
                'count_attempts' => (int) $session->count_attempts + 1, 'cash_in' => $totals['in'], 'cash_out' => $totals['out'], 'expected_amount' => $totals['expected'],
                'difference_note' => $matches ? null : self::note($note, 'Alasan selisih'), 'closed_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordClosed($sessionId);
        });
    }

    /**
     * @param  array<array-key, mixed>  $counts
     * @return array{0: array<int, int>, 1: int} lembar per pecahan, dan jumlah rupiahnya
     *
     * @throws FinanceException
     */
    private static function pieces(array $counts): array
    {
        $pieces = [];
        $total = 0;

        foreach (self::DENOMINATIONS as $denomination) {
            $value = $counts[$denomination] ?? null;
            $value = $value === null || $value === '' ? 0 : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_PIECES]]);

            if ($value === false) {
                throw FinanceException::make("counts.{$denomination}", 'Isi jumlah lembar atau keping berupa angka bulat.');
            }

            $pieces[$denomination] = $value;
            $total += $denomination * $value;
        }

        return [$pieces, $total];
    }

    /**
     * @throws FinanceException
     */
    public static function note(string $note, string $label): string
    {
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));

        if (mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX) {
            throw FinanceException::make('note', "{$label} wajib diisi, ".self::NOTE_MIN.'–'.self::NOTE_MAX.' karakter.');
        }

        return $note;
    }

    /**
     * @throws FinanceException
     */
    private function lock(string $sessionId, CashierSessionStatus $status, string $message): stdClass
    {
        $session = DB::table('fn_cashier_sessions')->where('id', $sessionId)->lockForUpdate()->first();

        if ($session === null || (string) $session->status !== $status->value) {
            throw FinanceException::make('form', $message);
        }

        return $session;
    }

    private function recordClosed(string $sessionId): void
    {
        $session = DB::table('fn_cashier_sessions')->where('id', $sessionId)->first();

        if ($session === null) {
            return;
        }

        $this->audit->record(FinanceAuditAction::CASHIER_SESSION_CLOSED, FinanceAuditAction::SUBJECT_CASHIER_SESSION, $sessionId, [
            'tanggal' => substr((string) $session->business_date, 0, 10), 'seharusnya' => (int) $session->expected_amount, 'fisik' => (int) $session->counted_amount,
            'selisih' => (int) $session->counted_amount - (int) $session->expected_amount, 'hitungan_ke' => (int) $session->count_attempts,
        ], organizationId: (string) $session->organization_id, tenantId: (string) $session->tenant_id);
    }
}
