<?php

namespace Modules\Academic\Application\Guardian;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\GuardianChildren;

/**
 * Isi kontrak GuardianChildren (PRD-003 FN-5): tautan orang tua/wali dari MyChildren, pendaftaran dari ac_enrollments.
 */
final class AcademicGuardianChildren implements GuardianChildren
{
    public function __construct(
        private readonly MyChildren $children,
    ) {}

    public function child(string $tenantId, string $guardianMembershipId, string $studentId): ?array
    {
        $name = $this->children->name($tenantId, $guardianMembershipId, $studentId);

        if ($name === null) {
            return null;
        }

        $rows = DB::table('ac_enrollments as e')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->where('e.tenant_id', $tenantId)
            ->where('e.student_id', $studentId)
            ->orderByRaw('e.end_date IS NOT NULL')
            ->orderBy('o.name')
            ->orderByDesc('e.start_date')
            ->orderBy('e.id')
            ->get(['e.id', 'e.organization_id', 'o.name', 'e.student_number', 'e.end_date']);

        $enrollments = [];

        foreach ($rows as $row) {
            $enrollments[] = [
                'enrollment_id' => (string) $row->id,
                'organization_id' => (string) $row->organization_id,
                'organization' => (string) $row->name,
                'student_number' => $row->student_number === null ? null : (string) $row->student_number,
                'active' => $row->end_date === null,
            ];
        }

        $membershipId = (string) DB::table('ac_students')->where('tenant_id', $tenantId)->where('id', $studentId)->value('membership_id');

        return ['id' => $studentId, 'membership_id' => $membershipId, 'name' => $name, 'enrollments' => $enrollments];
    }

    public function guardiansOfMember(string $tenantId, string $studentMembershipId): array
    {
        $studentId = DB::table('ac_students')->where('tenant_id', $tenantId)->where('membership_id', $studentMembershipId)->value('id');

        if ($studentId === null) {
            return ['student_id' => null, 'guardian_membership_ids' => []];
        }

        $guardians = [];

        foreach (DB::table('ac_student_guardians')->where('tenant_id', $tenantId)->where('student_id', $studentId)->orderBy('id')->pluck('guardian_membership_id') as $id) {
            $guardians[] = (string) $id;
        }

        return ['student_id' => (string) $studentId, 'guardian_membership_ids' => $guardians];
    }

    public function guardiansOfEnrollments(string $tenantId, array $enrollmentIds): array
    {
        $result = [];

        foreach (array_chunk(array_values(array_unique($enrollmentIds)), 1000) as $chunk) {
            $rows = DB::table('ac_enrollments as e')
                ->join('ac_student_guardians as g', 'g.student_id', '=', 'e.student_id')
                ->join('ac_students as s', 's.id', '=', 'e.student_id')
                ->join('memberships as m', 'm.id', '=', 's.membership_id')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->join('organizations as o', 'o.id', '=', 'e.organization_id')
                ->where('e.tenant_id', $tenantId)
                ->whereIn('e.id', $chunk)
                ->orderBy('p.name')->orderBy('e.id')->orderBy('g.id')
                ->get(['e.id', 'e.student_id', 'p.name', 'o.name as organization', 'g.guardian_membership_id']);

            foreach ($rows as $row) {
                $id = (string) $row->id;
                $result[$id] ??= ['student_id' => (string) $row->student_id, 'name' => (string) $row->name, 'organization' => (string) $row->organization, 'guardian_membership_ids' => []];
                $result[$id]['guardian_membership_ids'][] = (string) $row->guardian_membership_id;
            }
        }

        return $result;
    }

    public function isGuardian(string $tenantId, string $membershipId): bool
    {
        return DB::table('ac_student_guardians')->where('tenant_id', $tenantId)->where('guardian_membership_id', $membershipId)->exists();
    }
}
