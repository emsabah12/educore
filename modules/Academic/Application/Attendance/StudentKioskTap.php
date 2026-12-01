<?php

namespace Modules\Academic\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Calendar\SchoolDays;
use Modules\Academic\Domain\Attendance\AttendanceStatus;
use Modules\Academic\Domain\Attendance\Exceptions\AttendanceException;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Support\BusinessClock;

/**
 * Penangan tap kartu siswa di kios mode SEKOLAH (PRD-009 KR-2), didaftarkan sesudah penangan pegawai HR
 * (pegawai yang juga siswa diproses sebagai pegawai).
 *
 * - Bukan urusan Academic (null) bila: kios mode asrama, orang itu bukan siswa, atau tidak punya pendaftaran berjalan
 *   di lembaga kios / lembaga di bawahnya [OWNER 2026-12-01: hanya lembaga kios].
 * - Ditolak bila: belum masuk kelas tahun ajaran berjalan, lembaga memakai presensi per pertemuan (OD-KR-2), atau hari
 *   libur kalender akademik [OWNER 2026-12-01].
 * - Selain itu Hadir di presensi harian semua kelas yang cocok (ManageAttendance::kioskTap).
 *
 * @phpstan-import-type Kiosk from AttendanceKiosks
 * @phpstan-import-type TapResult from AttendanceKiosks
 */
final class StudentKioskTap
{
    public function __construct(
        private readonly ManageAttendance $attendance,
        private readonly SchoolDays $schoolDays,
    ) {}

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult|null
     */
    public function __invoke(array $kiosk, string $membershipId, string $name): ?array
    {
        if ($kiosk['mode'] !== AttendanceKiosks::MODE_SCHOOL) {
            return null;
        }

        $now = CarbonImmutable::now();
        $today = BusinessClock::todayString();
        $enrollments = DB::table('ac_enrollments as e')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->join('organization_closure as oc', 'oc.descendant_id', '=', 'e.organization_id')
            ->where('s.tenant_id', $kiosk['tenant_id'])
            ->where('s.membership_id', $membershipId)
            ->where('oc.ancestor_id', $kiosk['organization_id'])
            ->whereNull('e.end_date')
            ->where('e.start_date', '<=', $today)
            ->pluck('e.id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        if ($enrollments === []) {
            return null;
        }

        $classes = DB::table('ac_class_members as cm')
            ->join('ac_classes as c', 'c.id', '=', 'cm.class_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'c.academic_year_id')
            ->whereIn('cm.enrollment_id', $enrollments)
            ->where('c.is_active', true)
            ->where('cm.start_date', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('cm.end_date')->orWhere('cm.end_date', '>', $today))
            ->where('y.start_date', '<=', $today)
            ->where('y.end_date', '>=', $today)
            ->orderBy('c.name')
            ->get(['c.id as class_id', 'cm.enrollment_id']);

        if ($classes->isEmpty()) {
            return AttendanceKiosks::result('DITOLAK', $name, 'Anda belum tercatat di kelas mana pun tahun ajaran ini. Hubungi wali kelas.');
        }

        $marked = [];
        $already = [];
        $byStaff = [];
        $problems = [];

        foreach ($classes as $row) {
            $class = SchoolClass::query()->withoutGlobalScope('tenant')->whereKey($row->class_id)->firstOrFail();
            $problem = $this->attendance->modeProblem($class, false);

            if ($problem !== null) {
                $problems[] = "Kelas {$class->name} memakai presensi per pertemuan; kartu hanya untuk presensi harian.";

                continue;
            }

            $holiday = $this->schoolDays->holidayOn(AcademicYear::query()->withoutGlobalScope('tenant')->whereKey($class->academic_year_id)->firstOrFail(), $today);

            if ($holiday !== null) {
                $problems[] = "Hari ini libur sekolah ({$holiday}). Presensi tidak dicatat.";

                continue;
            }

            try {
                $tap = $this->attendance->kioskTap($class, (string) $row->enrollment_id, $kiosk['id'], $now);
            } catch (AttendanceException $exception) {
                $problems[] = $exception->getMessage();

                continue;
            }

            $label = "kelas {$class->name}";

            match ($tap['outcome']) {
                'HADIR' => $marked[] = $label,
                'SUDAH_HADIR' => $already[] = $label.' pukul '.ManageAttendance::clock($tap['tapped_at']),
                'STATUS_WALI' => $byStaff[] = $label.' ('.(AttendanceStatus::tryFrom($tap['status'])?->label() ?? $tap['status']).')',
            };
        }

        if ($marked !== []) {
            return [
                'result' => 'MASUK',
                'name' => $name,
                'time' => ManageAttendance::clock($now),
                'late' => 0,
                'early' => 0,
                'message' => 'Hadir di '.implode(', ', $marked).'.',
            ];
        }

        if ($already !== []) {
            return AttendanceKiosks::result('DIABAIKAN', $name, 'Sudah tercatat hadir di '.implode(', ', $already).'.');
        }

        if ($byStaff !== []) {
            return AttendanceKiosks::result('DIABAIKAN', $name, 'Hari ini sudah dicatat wali kelas di '.implode(', ', $byStaff).'. Lapor ke wali kelas bila keliru.');
        }

        return AttendanceKiosks::result('DITOLAK', $name, implode(' ', array_values(array_unique($problems))));
    }
}
