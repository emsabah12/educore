<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Finance\Application\Fee\Cohort;
use stdClass;

/**
 * Angkatan tarif santri di lembaga penagih (PRD-003 §25.3, OD-FN-27):
 * - ditetapkan manual (fn_cohort_overrides) → dipakai apa adanya;
 * - otomatis → tahun ajaran (kalender lembaga penagih) yang memuat tanggal paling akhir di antara tanggal masuk
 *   pendaftaran di lembaga penagih dan tanggal masuk sekolah formal yang sedang/terakhir dijalani (kontrak Academic).
 */
final class CohortResolver
{
    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly AcademicYears $years,
    ) {}

    /**
     * @param  list<string>  $enrollmentIds  pendaftaran di lembaga penagih
     * @return array<string, CohortOfStudent> id pendaftaran → angkatan
     */
    public function resolve(string $tenantId, string $organizationId, array $enrollmentIds): array
    {
        $enrollmentIds = array_values(array_unique($enrollmentIds));

        if ($enrollmentIds === []) {
            return [];
        }

        $entries = $this->students->enrollmentEntries($tenantId, $enrollmentIds);
        $formal = $this->students->formalSchools($tenantId, array_values(array_unique(array_column($entries, 'membership_id'))));
        $years = $this->years->forOrganization($tenantId, $organizationId);
        /** @var array<string, stdClass> $overrides */
        $overrides = [];

        foreach (array_chunk($enrollmentIds, 1000) as $chunk) {
            foreach (DB::table('fn_cohort_overrides')->where('tenant_id', $tenantId)->whereIn('enrollment_id', $chunk)->get(['enrollment_id', 'cohort', 'reason']) as $row) {
                $overrides[(string) $row->enrollment_id] = $row;
            }
        }

        $schoolCodes = $formal === [] ? [] : DB::table('organizations')->where('tenant_id', $tenantId)
            ->whereIn('id', array_values(array_unique(array_column($formal, 'organization_id'))))->pluck('code', 'id')->all();
        $result = [];

        foreach ($enrollmentIds as $enrollmentId) {
            $entry = $entries[$enrollmentId] ?? null;
            $school = $entry === null ? null : ($formal[$entry['membership_id']] ?? null);
            $schoolId = $school['organization_id'] ?? null;
            $schoolCode = $schoolId === null ? null : (string) ($schoolCodes[$schoolId] ?? '');

            if (isset($overrides[$enrollmentId])) {
                $result[$enrollmentId] = new CohortOfStudent((int) $overrides[$enrollmentId]->cohort, true, (string) $overrides[$enrollmentId]->reason, $schoolId, $schoolCode);

                continue;
            }

            if ($entry === null) {
                $result[$enrollmentId] = new CohortOfStudent(null, false, null);

                continue;
            }

            $date = max($entry['start_date'], $school['start_date'] ?? $entry['start_date']);
            $result[$enrollmentId] = new CohortOfStudent(Cohort::forDate($date, $years), false, null, $schoolId, $schoolCode);
        }

        return $result;
    }

    /**
     * Lembaga ini punya tarif per angkatan (jenis biaya apa pun).
     */
    public function usedAt(string $tenantId, string $organizationId): bool
    {
        return DB::table('fn_fee_cohort_rates')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->exists();
    }

    public function one(string $tenantId, string $organizationId, string $enrollmentId): CohortOfStudent
    {
        return $this->resolve($tenantId, $organizationId, [$enrollmentId])[$enrollmentId] ?? new CohortOfStudent(null, false, null);
    }
}
