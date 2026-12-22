<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\Cohort;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;

/**
 * Angkatan tarif yang ditetapkan manual untuk satu santri di lembaga penagih (PRD-003 §25.3, FN-10a), mengalahkan
 * hitungan otomatis CohortResolver. Tidak mengubah tagihan yang sudah terbit. Hak akses (finance.invoices.manage di
 * lembaga itu) dicek pemanggil. Alasan tidak dicatat di audit (bisa memuat keadaan pribadi).
 */
final class ManageCohortOverrides
{
    public const REASON_MAX_LENGTH = 200;

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws FinanceException
     */
    public function set(string $tenantId, string $organizationId, string $enrollmentId, mixed $cohort, string $reason, ?string $membershipId): void
    {
        $value = Cohort::parse($cohort);
        $reason = (string) preg_replace('/\s+/u', ' ', trim($reason));

        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw FinanceException::make('reason', 'Alasan wajib diisi, maksimal '.self::REASON_MAX_LENGTH.' karakter.');
        }

        $this->ensureEnrollment($tenantId, $organizationId, $enrollmentId);

        DB::transaction(function () use ($tenantId, $organizationId, $enrollmentId, $value, $reason, $membershipId): void {
            $existing = DB::table('fn_cohort_overrides')->where('tenant_id', $tenantId)->where('enrollment_id', $enrollmentId)->lockForUpdate()->first(['id']);

            if ($existing === null) {
                DB::table('fn_cohort_overrides')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'enrollment_id' => $enrollmentId,
                    'cohort' => $value,
                    'reason' => $reason,
                    'set_by_membership_id' => $membershipId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('fn_cohort_overrides')->where('id', $existing->id)->update([
                    'cohort' => $value,
                    'reason' => $reason,
                    'set_by_membership_id' => $membershipId,
                    'updated_at' => now(),
                ]);
            }

            $this->audit->record(
                FinanceAuditAction::COHORT_OVERRIDE_SET,
                FinanceAuditAction::SUBJECT_ENROLLMENT,
                $enrollmentId,
                ['angkatan' => Cohort::label($value)],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );
        });
    }

    /**
     * @throws FinanceException
     */
    public function remove(string $tenantId, string $organizationId, string $enrollmentId): void
    {
        $this->ensureEnrollment($tenantId, $organizationId, $enrollmentId);

        DB::transaction(function () use ($tenantId, $organizationId, $enrollmentId): void {
            $deleted = DB::table('fn_cohort_overrides')->where('tenant_id', $tenantId)->where('enrollment_id', $enrollmentId)->delete();

            if ($deleted === 0) {
                throw FinanceException::make('form', 'Angkatan tarif santri ini sudah otomatis.');
            }

            $this->audit->record(
                FinanceAuditAction::COHORT_OVERRIDE_REMOVED,
                FinanceAuditAction::SUBJECT_ENROLLMENT,
                $enrollmentId,
                [],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );
        });
    }

    /**
     * @throws FinanceException
     */
    private function ensureEnrollment(string $tenantId, string $organizationId, string $enrollmentId): void
    {
        $known = Str::isUuid($enrollmentId) ? ($this->students->describe($tenantId, [$enrollmentId])[$enrollmentId] ?? null) : null;

        if ($known === null || $known['organization_id'] !== $organizationId) {
            throw FinanceException::make('form', 'Siswa tidak ditemukan di lembaga ini.');
        }
    }
}
