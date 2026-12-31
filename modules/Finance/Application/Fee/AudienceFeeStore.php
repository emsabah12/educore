<?php

namespace Modules\Finance\Application\Fee;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeRejected;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Fee\FeeType;
use Modules\Finance\Domain\Invoice\InvoiceStatus;

/**
 * Isi kontrak AudienceFees (PRD-014 §6, LD-2).
 */
final class AudienceFeeStore implements AudienceFees
{
    public function __construct(
        private readonly ManageFeeTypes $types,
        private readonly ManageFeeRates $rates,
        private readonly AuditLogger $audit,
        private readonly LedgerLock $lock,
        private readonly AudienceInvoices $invoices,
    ) {}

    public function tariffs(string $tenantId, string $audience, string $organizationId): array
    {
        $tariffs = [];

        foreach (DB::table('fn_fee_rates as r')
            ->join('fn_fee_types as t', 't.id', '=', 'r.fee_type_id')
            ->where('r.tenant_id', $tenantId)
            ->where('t.audience', $audience)
            ->where('r.organization_id', $organizationId)
            ->whereNull('r.grade')
            ->get(['r.academic_year_id', 'r.amount']) as $rate) {
            $tariffs[(string) $rate->academic_year_id] = (int) $rate->amount;
        }

        return $tariffs;
    }

    public function setTariff(string $tenantId, string $audience, string $typeName, string $organizationId, string $academicYearId, mixed $amount, ?string $actorId): int
    {
        try {
            $value = Rupiah::parse($amount, 'amount', 'nominal tarif', ManageFeeRates::MIN_AMOUNT, ManageFeeRates::MAX_AMOUNT);
            $type = $this->typeOf($tenantId, $audience, $typeName);
            // Kunci yang sama dengan pembuatan tagihan: tarif & fee tidak berubah di tengah tagihan yang sedang dibuat.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["finance-invoices:{$organizationId}:{$academicYearId}:{$type->id}"]);
            $this->rates->set($tenantId, $type->id, $organizationId, $academicYearId, null, (string) $value, $actorId, $audience);

            return $value;
        } catch (FinanceException $exception) {
            throw new FeeRejected($exception->field, $exception->getMessage());
        }
    }

    public function bills(string $tenantId, string $audience, string $organizationId, string $from, string $to): array
    {
        $rows = [];

        foreach (DB::table('fn_invoices as i')
            ->join('fn_fee_types as t', 't.id', '=', 'i.fee_type_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.organization_id', $organizationId)
            ->where('t.audience', $audience)
            ->whereBetween('i.period', [$from, $to])
            ->orderBy('i.period')->orderBy('i.id')
            ->get(['i.id', 'i.enrollment_id', 'i.period', 'i.due_date', 'i.amount', 'i.paid_amount', 'i.status']) as $row) {
            $rows[] = [
                'id' => (string) $row->id,
                'enrollment_id' => (string) $row->enrollment_id,
                'period' => substr((string) $row->period, 0, 10),
                'due_date' => substr((string) $row->due_date, 0, 10),
                'amount' => (int) $row->amount,
                'paid_amount' => (int) $row->paid_amount,
                'status' => InvoiceStatus::from((string) $row->status)->value,
            ];
        }

        return $rows;
    }

    public function unsettled(string $tenantId, string $audience, ?array $organizationIds, string $until): array
    {
        $open = [];
        $void = [];

        foreach (DB::table('fn_invoices as i')->join('fn_fee_types as t', 't.id', '=', 'i.fee_type_id')
            ->where('i.tenant_id', $tenantId)->where('t.audience', $audience)
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('i.organization_id', $organizationIds ?? []))
            ->where('i.period', '<=', $until)
            ->where('i.status', '!=', InvoiceStatus::Paid->value)
            ->get(['i.id', 'i.status']) as $row) {
            if ($row->status === InvoiceStatus::Void->value) {
                $void[] = (string) $row->id;
            } else {
                $open[] = (string) $row->id;
            }
        }

        return ['open' => $open, 'void' => $void];
    }

    public function lockOpen(string $tenantId, string $audience, string $enrollmentId): array
    {
        $ids = [];

        foreach ($this->open($tenantId, $audience, $enrollmentId)->orderBy('i.id')->lock('for update of i')->pluck('i.id') as $id) {
            $ids[] = (string) $id;
        }

        return $this->invoices->states($tenantId, $ids)[$audience] ?? [];
    }

    public function voidUnpaid(string $tenantId, string $audience, string $enrollmentId, array $invoiceIds, string $reason): int
    {
        if ($invoiceIds === []) {
            return 0;
        }

        $lockedThrough = $this->lock->lockedThrough($tenantId);
        $rows = $this->open($tenantId, $audience, $enrollmentId)
            ->whereIn('i.id', $invoiceIds)
            ->where('i.paid_amount', 0)
            ->when($lockedThrough !== null, fn (Builder $query) => $query->where('i.period', '>', $lockedThrough))
            ->lock('for update of i')
            ->get(['i.id', 'i.organization_id']);

        if ($rows->isEmpty()) {
            return 0;
        }

        DB::table('fn_invoices')->whereIn('id', $rows->pluck('id')->all())->update([
            'status' => InvoiceStatus::Void->value,
            'void_reason' => $reason,
            'voided_at' => now(),
            'updated_at' => now(),
        ]);
        $this->audit->record(
            FinanceAuditAction::INVOICES_VOIDED_ON_AUDIENCE_EXIT,
            FinanceAuditAction::SUBJECT_ENROLLMENT,
            $enrollmentId,
            ['alasan' => $reason, 'jumlah' => $rows->count()],
            organizationId: (string) $rows->first()->organization_id,
            tenantId: $tenantId,
        );

        return $rows->count();
    }

    private function open(string $tenantId, string $audience, string $enrollmentId): Builder
    {
        return DB::table('fn_invoices as i')
            ->join('fn_fee_types as t', 't.id', '=', 'i.fee_type_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.enrollment_id', $enrollmentId)
            ->where('t.audience', $audience)
            ->whereNotNull('i.period')
            ->where('i.status', '!=', InvoiceStatus::Void->value);
    }

    /**
     * Jenis biaya sasaran ini; dibuat sekali per yayasan. Kode "LAUNDRY" bisa sudah dipakai jenis biaya biasa, jadi
     * dicari kode bebas berikutnya.
     *
     * @throws FinanceException
     */
    private function typeOf(string $tenantId, string $audience, string $name): FeeType
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["finance-audience-type:{$tenantId}:{$audience}"]);
        $type = FeeType::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('audience', $audience)->first();

        if ($type instanceof FeeType) {
            return $type;
        }

        $used = FeeType::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->pluck('code')->all();
        $code = $audience;

        for ($number = 2; in_array($code, $used, true); $number++) {
            $code = "{$audience}-{$number}";
        }

        return $this->types->create($tenantId, $code, $name, FeeKind::Monthly, false, $audience);
    }
}
