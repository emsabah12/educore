<?php

namespace Modules\Academic\Application\Student;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\MyClasses;
use Modules\Core\Application\Attendance\AttendanceCards;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Attendance\AttendanceCardException;

/**
 * Kartu presensi siswa/santri (PRD-009 KR-1) di atas registri kartu Core: kartu pelajar/santri NFC 13,56 MHz atau
 * e-KTP, disimpan atas keanggotaan siswa. Hanya siswa yang masih punya pendaftaran berjalan.
 *
 * Yang boleh mengelola [OWNER 2026-12-01, rincian ASUMSI]: pengelola data siswa (data diri, AC-1c-b1), pengelola kelas
 * tempat siswa sedang tercatat, dan wali kelas dari kelas itu.
 *
 * @phpstan-import-type CardRow from AttendanceCards
 */
final class StudentAttendanceCards
{
    public function __construct(
        private readonly AttendanceCards $cards,
        private readonly AuthorizationService $authorization,
        private readonly StudentManageAccess $access,
        private readonly MyClasses $myClasses,
    ) {}

    public function register(string $tenantId, string $studentId, string $uid, string $kind, ?string $membershipId): string
    {
        return DB::transaction(function () use ($tenantId, $studentId, $uid, $kind, $membershipId): string {
            $ownerMembershipId = $this->membershipOf($tenantId, $studentId);

            if (! DB::table('ac_enrollments')->where('student_id', $studentId)->whereNull('end_date')->exists()) {
                throw AttendanceCardException::make('uid', 'Siswa ini tidak punya pendaftaran berjalan, jadi tidak bisa diberi kartu presensi.');
            }

            return $this->cards->register($tenantId, $ownerMembershipId, $uid, $kind, $membershipId);
        });
    }

    public function revoke(string $tenantId, string $studentId, string $cardId, ?string $membershipId): void
    {
        $this->cards->revoke($tenantId, $this->membershipOf($tenantId, $studentId), $cardId, $membershipId);
    }

    /**
     * @return list<CardRow>
     */
    public function forStudent(string $studentId): array
    {
        $membershipId = DB::table('ac_students')->where('id', $studentId)->value('membership_id');

        return $membershipId === null ? [] : $this->cards->forMembership((string) $membershipId);
    }

    /**
     * Kartu AKTIF per siswa.
     *
     * @param  list<string>  $studentIds
     * @return array<string, list<CardRow>>
     */
    public function activeFor(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $memberships = DB::table('ac_students')->whereIn('id', $studentIds)->pluck('membership_id', 'id');
        $cards = $this->cards->activeFor(array_values(array_map('strval', $memberships->all())));
        $result = [];

        foreach ($memberships as $studentId => $membershipId) {
            $result[(string) $studentId] = $cards[(string) $membershipId] ?? [];
        }

        return $result;
    }

    /**
     * Pengguna boleh mendaftarkan/mencabut kartu siswa ini.
     */
    public function canManage(string $tenantId, string $membershipId, string $studentId): bool
    {
        if ($this->access->canEditProfile($studentId)) {
            return true;
        }

        $classes = DB::table('ac_class_members as cm')
            ->join('ac_enrollments as e', 'e.id', '=', 'cm.enrollment_id')
            ->join('ac_classes as c', 'c.id', '=', 'cm.class_id')
            ->where('e.student_id', $studentId)
            ->whereNull('cm.end_date')
            ->whereNull('e.end_date')
            ->get(['c.organization_id', 'c.homeroom_employee_id']);

        $employeeId = $this->myClasses->employeeId($tenantId, $membershipId);

        foreach ($classes as $class) {
            if ($this->authorization->allows(AcademicAccess::CLASSES_MANAGE, (string) $class->organization_id)
                || ($employeeId !== null && $class->homeroom_employee_id === $employeeId)) {
                return true;
            }
        }

        return false;
    }

    private function membershipOf(string $tenantId, string $studentId): string
    {
        $membershipId = Str::isUuid($studentId)
            ? DB::table('ac_students')->where('tenant_id', $tenantId)->where('id', $studentId)->value('membership_id')
            : null;

        if ($membershipId === null) {
            throw AttendanceCardException::make('form', 'Siswa tidak ditemukan.');
        }

        return (string) $membershipId;
    }
}
