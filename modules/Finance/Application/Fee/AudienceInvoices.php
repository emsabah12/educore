<?php

namespace Modules\Finance\Application\Fee;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\FeeAudience;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Contracts\FeeRejected;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use Modules\Finance\Domain\Payment\PaymentStatus;

/**
 * Keadaan bayar tagihan khusus peserta (PRD-014 §7, PRD-015 §7): lunas, terbuka lagi, atau batal. Dipanggil semua jalur
 * yang mengubah status tagihan, di transaksi yang sama, sesudah tagihannya diperbarui.
 *
 * @phpstan-import-type InvoiceState from FeeAudience
 */
final class AudienceInvoices
{
    public function __construct(
        private readonly FeeAudiences $audiences,
    ) {}

    /**
     * Kabarkan ke modul usaha. Tagihan jenis biaya biasa diabaikan.
     *
     * @param  list<string>  $invoiceIds
     *
     * @throws FinanceException modul usaha menolak, mis. hak mitranya sudah masuk settlement
     */
    public function changed(string $tenantId, array $invoiceIds): void
    {
        foreach ($this->states($tenantId, $invoiceIds) as $key => $states) {
            try {
                $this->audiences->find($key)?->paymentChanged($tenantId, $states);
            } catch (FeeRejected $exception) {
                throw FinanceException::make('form', $exception->getMessage());
            }
        }
    }

    /**
     * @param  list<string>  $invoiceIds
     * @return array<string, list<InvoiceState>> sasaran → tagihan, urut bulan
     */
    public function states(string $tenantId, array $invoiceIds): array
    {
        $states = [];

        foreach (array_chunk($invoiceIds, 1000) as $chunk) {
            $rows = DB::table('fn_invoices as i')
                ->join('fn_fee_types as t', 't.id', '=', 'i.fee_type_id')
                ->where('i.tenant_id', $tenantId)
                ->whereIn('i.id', $chunk)
                ->whereNotNull('t.audience')
                ->orderBy('i.period')->orderBy('i.id')
                ->select(['i.id', 'i.organization_id', 'i.enrollment_id', 'i.period', 'i.description', 'i.paid_amount', 'i.status', 'i.created_at', 't.audience'])
                ->selectSub(fn ($query) => $query->from('fn_payment_allocations as a')->join('fn_payments as p', 'p.id', '=', 'a.payment_id')
                    ->whereColumn('a.invoice_id', 'i.id')->where('p.status', PaymentStatus::Valid->value)->selectRaw('max(p.paid_on)'), 'paid_on')
                ->get();

            foreach ($rows as $row) {
                $paid = (string) $row->status === InvoiceStatus::Paid->value;
                $states[(string) $row->audience][] = [
                    'id' => (string) $row->id,
                    'organization_id' => (string) $row->organization_id,
                    'enrollment_id' => (string) $row->enrollment_id,
                    'period' => substr((string) $row->period, 0, 10),
                    'description' => (string) $row->description,
                    'paid_amount' => (int) $row->paid_amount,
                    'paid' => $paid,
                    // Rp 0 karena potongan penuh: tidak ada kuitansi, dianggap lunas sejak terbit.
                    'paid_on' => ! $paid ? null : ($row->paid_on === null
                        ? CarbonImmutable::parse((string) $row->created_at)->setTimezone(BusinessClock::timezone())->toDateString()
                        : substr((string) $row->paid_on, 0, 10)),
                ];
            }
        }

        return $states;
    }
}
