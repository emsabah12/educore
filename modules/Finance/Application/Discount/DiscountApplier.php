<?php

namespace Modules\Finance\Application\Discount;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Application\Fee\AudienceInvoices;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Invoice\InvoicePricing;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use Modules\Finance\Domain\Online\OnlinePaymentStatus;

/**
 * Menerapkan potongan ke tagihan yang sudah dibuat (PRD-003 §24.2, FN-7a, OD-FN-21).
 *
 * Tagihan yang disentuh: belum batal, bukan tunggakan awal, milik siswa × jenis biaya × tahun ajaran itu; untuk jenis
 * bulanan hanya bulan sejak bulan mulai berlaku. Nominal baru dihitung dari tarif yang tersimpan di tagihan.
 * Dilewati: nominal baru lebih kecil dari yang sudah dibayar, bulan tutup buku, atau tagihan sedang dalam pembayaran
 * online yang menunggu.
 *
 * @phpstan-type Change array{id: string, description: string, old_amount: int, new_amount: int, discount_amount: int, discount_label: string|null, paid_amount: int, status: string}
 * @phpstan-type Skipped array{description: string, reason: string}
 * @phpstan-type Plan array{changes: list<Change>, skipped: list<Skipped>, difference: int}
 */
final class DiscountApplier
{
    public function __construct(
        private readonly LedgerLock $lock,
        private readonly AudienceInvoices $audienceInvoices,
    ) {}

    /**
     * Rencana perubahan; tidak menulis apa pun.
     *
     * @param  array{percent: int|null, amount: int|null}|null  $discount  null = tanpa potongan (tarif penuh)
     * @param  string|null  $startsOn  tanggal 1 bulan mulai berlaku (bulanan); null = semua bulan
     * @return Plan
     */
    public function plan(string $tenantId, string $enrollmentId, string $feeTypeId, string $yearId, ?array $discount, ?string $startsOn, bool $forUpdate = false): array
    {
        $query = DB::table('fn_invoices')
            ->where('tenant_id', $tenantId)
            ->where('enrollment_id', $enrollmentId)
            ->where('fee_type_id', $feeTypeId)
            ->where('academic_year_id', $yearId)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->where('is_opening', false)
            ->when($startsOn !== null, fn ($builder) => $builder->where(fn ($inner) => $inner->whereNull('period')->orWhere('period', '>=', $startsOn)))
            ->orderByRaw('period NULLS LAST')
            ->orderBy('created_at');

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $invoices = $query->get(['id', 'description', 'period', 'billed_on', 'created_at', 'base_amount', 'discount_amount', 'discount_label', 'amount', 'paid_amount', 'status']);
        $pendingOnline = $this->pendingOnlineInvoices($tenantId, $enrollmentId);
        $changes = [];
        $skipped = [];
        $difference = 0;

        foreach ($invoices as $invoice) {
            $new = InvoicePricing::discounted((int) $invoice->base_amount, $discount);
            $oldAmount = (int) $invoice->amount;
            $paid = (int) $invoice->paid_amount;
            $description = (string) $invoice->description;

            if ($new['amount'] === $oldAmount && $new['discount_label'] === ($invoice->discount_label === null ? null : (string) $invoice->discount_label)) {
                continue;
            }

            $date = LedgerLock::invoiceDate($invoice->period === null ? null : (string) $invoice->period, (string) $invoice->created_at, $invoice->billed_on === null ? null : (string) $invoice->billed_on);

            if ($this->lock->isLocked($tenantId, $date)) {
                $skipped[] = ['description' => $description, 'reason' => 'bulan ini sudah tutup buku'];

                continue;
            }

            if ($new['amount'] < $paid) {
                $skipped[] = ['description' => $description, 'reason' => 'sudah dibayar '.Rupiah::format($paid).', lebih dari nominal baru'];

                continue;
            }

            if (isset($pendingOnline[(string) $invoice->id])) {
                $skipped[] = ['description' => $description, 'reason' => 'sedang dalam pembayaran online yang menunggu'];

                continue;
            }

            $changes[] = [
                'id' => (string) $invoice->id,
                'description' => $description,
                'old_amount' => $oldAmount,
                'new_amount' => $new['amount'],
                'discount_amount' => $new['discount_amount'],
                'discount_label' => $new['discount_label'],
                'paid_amount' => $paid,
                'status' => $new['amount'] === $paid ? InvoiceStatus::Paid->value : InvoiceStatus::Open->value,
            ];
            $difference += $new['amount'] - $oldAmount;
        }

        return ['changes' => $changes, 'skipped' => $skipped, 'difference' => $difference];
    }

    /**
     * Terapkan rencana (di dalam transaksi pemanggil; baris tagihan sudah dikunci lewat `plan(..., forUpdate: true)`).
     * Jurnal tagihan diperbarui otomatis lewat antrean pembukuan (trigger perubahan nominal).
     *
     * @param  Plan  $plan
     */
    public function apply(string $tenantId, array $plan): void
    {
        $now = now();

        foreach ($plan['changes'] as $change) {
            DB::table('fn_invoices')->where('id', $change['id'])->update([
                'discount_amount' => $change['discount_amount'],
                'discount_label' => $change['discount_label'],
                'amount' => $change['new_amount'],
                'status' => $change['status'],
                'updated_at' => $now,
            ]);
        }

        $this->audienceInvoices->changed($tenantId, array_column($plan['changes'], 'id'));
    }

    /**
     * Id tagihan siswa ini yang termasuk pembayaran online berstatus menunggu.
     *
     * @return array<string, true>
     */
    private function pendingOnlineInvoices(string $tenantId, string $enrollmentId): array
    {
        $ids = [];

        foreach (DB::table('fn_online_payments')
            ->where('tenant_id', $tenantId)
            ->where('enrollment_id', $enrollmentId)
            ->where('status', OnlinePaymentStatus::Pending->value)
            ->pluck('invoices') as $json) {
            $items = json_decode((string) $json, true);

            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (is_array($item) && is_string($item['id'] ?? null)) {
                    $ids[$item['id']] = true;
                }
            }
        }

        return $ids;
    }
}
