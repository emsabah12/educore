<?php

namespace Modules\Finance\Application\Fee;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationCategory;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;

/**
 * Tarif per angkatan (PRD-003 §25.3, FN-10a, OD-FN-27): jenis biaya × lembaga × angkatan → nominal, tidak terikat
 * tahun ajaran tagihan. Bila sebuah jenis biaya punya tarif angkatan di lembaga itu, tagihan memakai tarif angkatan
 * santri (InvoicePricing). FN-11 (§26): tarif boleh khusus satu sekolah formal; kosong = semua sekolah. Hak akses (finance.settings.manage tingkat Yayasan) dicek pemanggil.
 */
final class ManageCohortRates
{
    public function __construct(
        private readonly ManageFeeTypes $types,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return bool true bila tarif angkatan baru ditambahkan, false bila nominal diubah / sama
     *
     * @throws FinanceException
     */
    public function set(string $tenantId, string $typeId, string $organizationId, mixed $cohort, mixed $amount, ?string $membershipId, ?string $schoolId = null): bool
    {
        $cohortValue = Cohort::parse($cohort);
        $value = Rupiah::parse($amount, 'amount', 'nominal tarif', ManageFeeRates::MIN_AMOUNT, ManageFeeRates::MAX_AMOUNT);
        $organization = $this->organization($tenantId, $organizationId);
        $school = $schoolId === null || $schoolId === '' ? null : $this->school($tenantId, $schoolId);

        try {
            return DB::transaction(function () use ($tenantId, $typeId, $organization, $cohortValue, $value, $membershipId, $school): bool {
                $type = $this->types->lock($tenantId, $typeId);
                $this->types->assertTariffOwner($type);

                if (! $type->is_active) {
                    throw FinanceException::make('form', "{$type->name} nonaktif. Aktifkan dulu untuk memberi tarif.");
                }

                $existing = DB::table('fn_fee_cohort_rates')
                    ->where('fee_type_id', $type->id)
                    ->where('organization_id', $organization->id)
                    ->where('cohort', $cohortValue)
                    ->when($school === null, fn ($query) => $query->whereNull('school_organization_id'), fn ($query) => $query->where('school_organization_id', $school?->id))
                    ->lockForUpdate()
                    ->first(['id', 'amount']);

                if ($existing !== null && (int) $existing->amount === $value) {
                    return false;
                }

                if ($existing === null) {
                    DB::table('fn_fee_cohort_rates')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'fee_type_id' => $type->id,
                        'organization_id' => $organization->id,
                        'cohort' => $cohortValue,
                        'school_organization_id' => $school?->id,
                        'amount' => $value,
                        'updated_by_membership_id' => $membershipId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('fn_fee_cohort_rates')->where('id', $existing->id)->update([
                        'amount' => $value,
                        'updated_by_membership_id' => $membershipId,
                        'updated_at' => now(),
                    ]);
                }

                $this->audit->record(
                    FinanceAuditAction::FEE_COHORT_RATE_SET,
                    FinanceAuditAction::SUBJECT_FEE_TYPE,
                    $type->id,
                    ['kode' => $type->code, 'lembaga' => $organization->code, 'angkatan' => Cohort::label($cohortValue), 'sekolah' => $school === null ? 'semua' : $school->code, 'baru' => $existing === null],
                    organizationId: $organization->id,
                    tenantId: $tenantId,
                );

                return $existing === null;
            });
        } catch (UniqueConstraintViolationException) {
            throw FinanceException::make('form', 'Tarif angkatan ini baru saja disimpan pengguna lain. Muat ulang halaman lalu coba lagi.');
        }
    }

    /**
     * @throws FinanceException
     */
    public function remove(string $tenantId, string $rateId): void
    {
        DB::transaction(function () use ($tenantId, $rateId): void {
            $rate = Str::isUuid($rateId)
                ? DB::table('fn_fee_cohort_rates as r')
                    ->join('fn_fee_types as t', 't.id', '=', 'r.fee_type_id')
                    ->join('organizations as o', 'o.id', '=', 'r.organization_id')
                    ->where('r.tenant_id', $tenantId)
                    ->where('r.id', $rateId)
                    ->lockForUpdate()
                    ->first(['r.id', 'r.fee_type_id', 'r.organization_id', 'r.cohort', 'r.school_organization_id', 't.code', 'o.code as organization'])
                : null;

            if ($rate === null) {
                throw FinanceException::make('form', 'Tarif angkatan tidak ditemukan di yayasan ini.');
            }

            DB::table('fn_fee_cohort_rates')->where('id', $rate->id)->delete();

            $this->audit->record(
                FinanceAuditAction::FEE_COHORT_RATE_REMOVED,
                FinanceAuditAction::SUBJECT_FEE_TYPE,
                (string) $rate->fee_type_id,
                ['kode' => (string) $rate->code, 'lembaga' => (string) $rate->organization, 'angkatan' => Cohort::label((int) $rate->cohort), 'sekolah' => $rate->school_organization_id === null ? 'semua' : (string) DB::table('organizations')->where('id', $rate->school_organization_id)->value('code')],
                organizationId: (string) $rate->organization_id,
                tenantId: $tenantId,
            );
        });
    }

    /**
     * Sekolah tarif angkatan (FN-11): lembaga berkategori FORMAL yang aktif di yayasan ini.
     *
     * @throws FinanceException
     */
    private function school(string $tenantId, string $schoolId): Organization
    {
        $school = Str::isUuid($schoolId)
            ? Organization::query()->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('type', OrganizationType::Lembaga->value)
                ->where('category', OrganizationCategory::Formal->value)
                ->where('status', OrganizationStatus::Active->value)
                ->whereKey($schoolId)
                ->first()
            : null;

        if (! $school instanceof Organization) {
            throw FinanceException::make('school_organization_id', 'Pilih sekolah formal yang aktif, atau Semua sekolah.');
        }

        return $school;
    }

    /**
     * @throws FinanceException
     */
    private function organization(string $tenantId, string $organizationId): Organization
    {
        $organization = Str::isUuid($organizationId)
            ? Organization::query()->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('type', OrganizationType::Lembaga->value)
                ->where('status', OrganizationStatus::Active->value)
                ->whereKey($organizationId)
                ->first()
            : null;

        if (! $organization instanceof Organization) {
            throw FinanceException::make('organization_id', 'Pilih lembaga aktif.');
        }

        return $organization;
    }
}
