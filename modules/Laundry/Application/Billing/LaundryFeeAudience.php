<?php

namespace Modules\Laundry\Application\Billing;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Contracts\FeeAudience;
use Modules\Finance\Contracts\FeeRejected;

/**
 * Jawaban modul Laundry untuk pembuatan tagihan Keuangan (PRD-014 §3, §6.2): siapa pesertanya, berapa hak mitranya, dan
 * pencatatan mitra tiap tagihan.
 */
final class LaundryFeeAudience implements FeeAudience
{
    /** @var array<string, int|null> fee per lembaga × tahun ajaran; dibaca sekali per pembuatan tagihan */
    private array $feeCache = [];

    public function __construct(
        private readonly InvoicePartners $partners,
    ) {}

    public function label(): string
    {
        return 'peserta laundry';
    }

    public function tariffUrl(): string
    {
        return '/laundry/tarif';
    }

    public function participantsDuring(string $tenantId, string $organizationId, array $enrollmentIds, string $from, string $to): array
    {
        // Pasangan kunci InvoicePartners::sync: kepesertaan tidak berubah di tengah pembuatan tagihan.
        DB::select('SELECT pg_advisory_xact_lock_shared(hashtext(?))', [InvoicePartners::lockKey($tenantId)]);
        $ids = [];

        foreach (DB::table('ld_participants')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->where('start_on', '<=', $to)
            ->where(fn ($query) => $query->whereNull('end_on')
                ->orWhere(fn ($ended) => $ended->where('end_on', '>=', $from)->whereColumn('end_on', '>=', 'start_on')))
            ->distinct()
            ->pluck('enrollment_id') as $id) {
            $ids[] = (string) $id;
        }

        return $ids;
    }

    public function partnerAmount(string $tenantId, string $organizationId, string $academicYearId, int $baseAmount): int
    {
        $key = "{$organizationId}:{$academicYearId}";

        if (! array_key_exists($key, $this->feeCache)) {
            $fee = DB::table('ld_fees')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->where('academic_year_id', $academicYearId)->value('amount');
            $this->feeCache[$key] = is_numeric($fee) ? (int) $fee : null;
        }

        $fee = $this->feeCache[$key];

        if ($fee === null || $fee > $baseAmount) {
            throw new FeeRejected('amount', 'Fee laundry lembaga ini belum diatur atau melebihi tarifnya. Simpan ulang di menu Laundry → Tarif laundry.');
        }

        return $baseAmount - $fee;
    }

    public function issued(string $tenantId, string $organizationId, array $invoices): void
    {
        $this->partners->record($tenantId, $organizationId, $invoices);
    }

    public function paymentChanged(string $tenantId, array $invoices): void
    {
        $this->partners->paymentChanged($tenantId, $invoices);
    }
}
