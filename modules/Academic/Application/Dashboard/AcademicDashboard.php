<?php

namespace Modules\Academic\Application\Dashboard;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Calendar\AcademicCalendarResolver;
use Modules\Academic\Application\Teaching\Lessons;
use Modules\Academic\Domain\Grading\GradeSheet;
use Modules\HR\Contracts\ActiveEmployees;

/**
 * Dashboard Akademik (PRD-002 §23 AC-10a): ringkasan angka per lembaga terlihat, dihitung dari data
 * yang sudah ada. Selalu tahun ajaran berjalan kalender tiap lembaga dan semester yang mencakup hari
 * ini (di luar semester: semester terakhir yang sudah lewat). Hanya membaca.
 *
 * @phpstan-type Grades array{final: int, total: int}
 * @phpstan-type Teaching array{total: int, held: int, recorded: int, need_substitute: int, holiday: string|null}
 * @phpstan-type Row array{id: string, name: string, year: string, term: string|null, students: int, new_students: int, classes: int, classes_without_homeroom: int, grades: Grades|null, teaching: Teaching}
 * @phpstan-type Summary array{students: int, new_students: int, classes: int, classes_without_homeroom: int, grades: Grades|null, teaching: Teaching, holiday_all: bool}
 */
final class AcademicDashboard
{
    public function __construct(
        private readonly AcademicCalendarResolver $calendars,
        private readonly Lessons $lessons,
        private readonly ActiveEmployees $employees,
    ) {}

    /**
     * @param  list<array{id: string, name: string}>  $organizations  lembaga yang dihitung (sudah disaring cakupan)
     * @return array{rows: list<Row>, summary: Summary}
     */
    public function build(string $tenantId, array $organizations, string $today): array
    {
        $rows = [];
        /** @var array<string, true> $students siswa unik lintas lembaga */
        $students = [];
        /** @var array<string, true> $newStudents */
        $newStudents = [];

        foreach ($organizations as $organization) {
            $year = $this->calendars->currentYearFor($tenantId, $organization['id']);

            // Lembaga tanpa tahun ajaran berjalan tidak punya angka akademik untuk diringkas.
            if ($year === null) {
                continue;
            }

            $yearStart = $year->start_date->toDateString();

            $enrollments = DB::table('ac_enrollments')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organization['id'])
                ->whereNull('end_date')
                ->get(['student_id', 'start_date']);

            $orgStudents = [];
            $orgNew = [];

            foreach ($enrollments as $enrollment) {
                $id = (string) $enrollment->student_id;
                $orgStudents[$id] = true;
                $students[$id] = true;

                if ((string) $enrollment->start_date >= $yearStart) {
                    $orgNew[$id] = true;
                    $newStudents[$id] = true;
                }
            }

            $classes = DB::table('ac_classes')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organization['id'])
                ->where('academic_year_id', $year->id)
                ->where('is_active', true)
                ->get(['id', 'homeroom_employee_id']);

            $withoutHomeroom = 0;

            foreach ($classes as $class) {
                $homeroom = $class->homeroom_employee_id === null ? null : (string) $class->homeroom_employee_id;

                if ($homeroom === null || ! $this->employees->isActiveIn($tenantId, $homeroom, $organization['id'])) {
                    $withoutHomeroom++;
                }
            }

            $term = DB::table('ac_terms')
                ->where('tenant_id', $tenantId)
                ->where('academic_year_id', $year->id)
                ->where('start_date', '<=', $today)
                ->orderByDesc('start_date')
                ->first(['id', 'name']);

            $rows[] = [
                'id' => $organization['id'],
                'name' => $organization['name'],
                'year' => (string) $year->name,
                'term' => $term === null ? null : (string) $term->name,
                'students' => count($orgStudents),
                'new_students' => count($orgNew),
                'classes' => $classes->count(),
                'classes_without_homeroom' => $withoutHomeroom,
                'grades' => $term === null ? null : $this->grades($tenantId, $classes->pluck('id')->all(), (string) $term->id),
                'teaching' => $this->teaching($tenantId, $organization['id'], $today),
            ];
        }

        return ['rows' => $rows, 'summary' => $this->summarize($rows, count($students), count($newStudents))];
    }

    /**
     * Lembar nilai Final dari seluruh mapel kelas aktif pada semester itu (mapel tanpa lembar = belum).
     *
     * @param  array<mixed>  $classIds
     * @return Grades
     */
    private function grades(string $tenantId, array $classIds, string $termId): array
    {
        if ($classIds === []) {
            return ['final' => 0, 'total' => 0];
        }

        $total = DB::table('ac_class_subjects')
            ->where('tenant_id', $tenantId)
            ->whereIn('class_id', $classIds)
            ->count();

        $final = DB::table('ac_grade_sheets as g')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'g.class_subject_id')
            ->where('g.tenant_id', $tenantId)
            ->whereIn('cs.class_id', $classIds)
            ->where('g.term_id', $termId)
            ->where('g.status', GradeSheet::FINAL)
            ->count();

        return ['final' => $final, 'total' => $total];
    }

    /**
     * Pertemuan hari ini, dihitung sama persis dengan halaman Presensi mengajar (Lessons::forOrganization).
     *
     * @return Teaching
     */
    private function teaching(string $tenantId, string $organizationId, string $today): array
    {
        $day = $this->lessons->forOrganization($tenantId, $organizationId, $today);
        $held = 0;
        $recorded = 0;
        $needSubstitute = 0;

        foreach ($day['lessons'] as $lesson) {
            if ($lesson['record'] !== null) {
                $recorded++;

                if (in_array($lesson['record']['status'], ['MENGAJAR', 'DIGANTIKAN'], true)) {
                    $held++;
                }
            } elseif ($lesson['leave'] !== null) {
                $needSubstitute++;
            }
        }

        return [
            'total' => count($day['lessons']),
            'held' => $held,
            'recorded' => $recorded,
            'need_substitute' => $needSubstitute,
            'holiday' => $day['holiday'],
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return Summary
     */
    private function summarize(array $rows, int $students, int $newStudents): array
    {
        $grades = null;
        $teaching = ['total' => 0, 'held' => 0, 'recorded' => 0, 'need_substitute' => 0, 'holiday' => null];
        $classes = 0;
        $withoutHomeroom = 0;
        $holidays = 0;

        foreach ($rows as $row) {
            $classes += $row['classes'];
            $withoutHomeroom += $row['classes_without_homeroom'];

            if ($row['grades'] !== null) {
                $grades = [
                    'final' => ($grades['final'] ?? 0) + $row['grades']['final'],
                    'total' => ($grades['total'] ?? 0) + $row['grades']['total'],
                ];
            }

            foreach (['total', 'held', 'recorded', 'need_substitute'] as $key) {
                $teaching[$key] += $row['teaching'][$key];
            }

            if ($row['teaching']['holiday'] !== null) {
                $holidays++;
            }
        }

        return [
            'students' => $students,
            'new_students' => $newStudents,
            'classes' => $classes,
            'classes_without_homeroom' => $withoutHomeroom,
            'grades' => $grades,
            'teaching' => $teaching,
            // Semua lembaga yang dihitung sedang libur hari ini.
            'holiday_all' => $rows !== [] && $holidays === count($rows),
        ];
    }
}
