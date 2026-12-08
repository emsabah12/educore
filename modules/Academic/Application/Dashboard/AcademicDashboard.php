<?php

namespace Modules\Academic\Application\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Calendar\AcademicCalendarResolver;
use Modules\Academic\Application\Teaching\Lessons;
use Modules\Academic\Domain\Grading\GradeSheet;
use Modules\HR\Contracts\ActiveEmployees;
use stdClass;

/**
 * Dashboard Akademik (PRD-002 §23 AC-10a/10b): ringkasan angka per lembaga terlihat & daftar Perlu
 * tindak lanjut, dihitung dari data yang sudah ada. Selalu tahun ajaran berjalan kalender tiap lembaga dan semester yang mencakup hari
 * ini (di luar semester: semester terakhir yang sudah lewat). Hanya membaca.
 *
 * @phpstan-type Grades array{final: int, total: int}
 * @phpstan-type Teaching array{total: int, held: int, recorded: int, need_substitute: int, holiday: string|null}
 * @phpstan-type Row array{id: string, name: string, year: string, term: string|null, students: int, new_students: int, classes: int, classes_without_homeroom: int, grades: Grades|null, teaching: Teaching}
 * @phpstan-type Summary array{students: int, new_students: int, classes: int, classes_without_homeroom: int, grades: Grades|null, teaching: Teaching, holiday_all: bool}
 * @phpstan-type FollowUp array{kind: 'WALI_KELAS'|'NILAI'|'PENGGANTI'|'BELUM_KELAS', title: string, detail: string, href: string, urgent: bool}
 */
final class AcademicDashboard
{
    /** Lembar nilai belum Final mulai ditandai pada hari-hari terakhir semester (§23.3). */
    public const GRADES_DUE_DAYS = 30;

    /** Pertemuan perlu pengganti: hari ini s.d. sekian hari ke depan (§23.3, sama dengan AC-6b). */
    public const SUBSTITUTE_AHEAD_DAYS = 7;

    public function __construct(
        private readonly AcademicCalendarResolver $calendars,
        private readonly Lessons $lessons,
        private readonly ActiveEmployees $employees,
    ) {}

    /**
     * @param  list<array{id: string, name: string}>  $organizations  lembaga yang dihitung (sudah disaring cakupan)
     * @return array{rows: list<Row>, summary: Summary, follow_ups: list<FollowUp>}
     */
    public function build(string $tenantId, array $organizations, string $today): array
    {
        $rows = [];
        /** @var array<string, true> $students siswa unik lintas lembaga */
        $students = [];
        /** @var array<string, true> $newStudents */
        $newStudents = [];
        /** @var array<string, list<FollowUp>> $followUps per jenis, urutan tampil tetap */
        $followUps = ['WALI_KELAS' => [], 'NILAI' => [], 'PENGGANTI' => [], 'BELUM_KELAS' => []];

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
                ->get(['id', 'student_id', 'start_date']);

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
                ->orderBy('grade')
                ->orderBy('name')
                ->get(['id', 'name', 'homeroom_employee_id']);

            $withoutHomeroom = 0;

            foreach ($classes as $class) {
                $homeroom = $class->homeroom_employee_id === null ? null : (string) $class->homeroom_employee_id;

                if ($homeroom === null || ! $this->employees->isActiveIn($tenantId, $homeroom, $organization['id'])) {
                    $withoutHomeroom++;
                    $followUps['WALI_KELAS'][] = [
                        'kind' => 'WALI_KELAS',
                        'title' => "Kelas {$class->name} belum punya wali kelas aktif",
                        'detail' => $homeroom === null
                            ? "{$organization['name']} · wali kelas belum diatur."
                            : "{$organization['name']} · wali kelas tercatat bukan pegawai aktif di lembaga ini.",
                        'href' => "/kelas/{$class->id}",
                        'urgent' => true,
                    ];
                }
            }

            $term = DB::table('ac_terms')
                ->where('tenant_id', $tenantId)
                ->where('academic_year_id', $year->id)
                ->where('start_date', '<=', $today)
                ->orderByDesc('start_date')
                ->first(['id', 'name', 'end_date']);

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

            if ($term !== null) {
                array_push($followUps['NILAI'], ...$this->unfinishedGrades($tenantId, $classes->all(), $term, $organization['name'], $today));
            }

            if ($classes->isNotEmpty()) {
                $substitute = $this->substitutes($tenantId, $organization, $today);

                if ($substitute !== null) {
                    $followUps['PENGGANTI'][] = $substitute;
                }
            }

            $unplaced = $this->unplacedCount($tenantId, $enrollments->pluck('id')->all(), $classes->pluck('id')->all());

            if ($unplaced > 0) {
                $followUps['BELUM_KELAS'][] = [
                    'kind' => 'BELUM_KELAS',
                    'title' => "{$organization['name']}: {$unplaced} siswa aktif belum masuk kelas",
                    'detail' => "Belum terdaftar di kelas mana pun pada tahun ajaran {$year->name}.",
                    'href' => "/siswa?lembaga={$organization['id']}",
                    'urgent' => false,
                ];
            }
        }

        return [
            'rows' => $rows,
            'summary' => $this->summarize($rows, count($students), count($newStudents)),
            'follow_ups' => array_merge(...array_values($followUps)),
        ];
    }

    /**
     * Per kelas: mapel yang lembar nilainya belum Final, bila semester tinggal ≤ 30 hari atau sudah lewat.
     *
     * @param  array<int, stdClass>  $classes
     * @return list<FollowUp>
     */
    private function unfinishedGrades(string $tenantId, array $classes, stdClass $term, string $organization, string $today): array
    {
        $end = CarbonImmutable::parse((string) $term->end_date);
        $daysLeft = (int) CarbonImmutable::parse($today)->diffInDays($end, false);

        if ($classes === [] || $daysLeft > self::GRADES_DUE_DAYS) {
            return [];
        }

        $final = DB::table('ac_grade_sheets')
            ->where('tenant_id', $tenantId)
            ->where('term_id', $term->id)
            ->where('status', GradeSheet::FINAL)
            ->pluck('class_subject_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $items = [];

        foreach ($classes as $class) {
            $open = DB::table('ac_class_subjects')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $class->id)
                ->whereNotIn('id', $final)
                ->count();

            if ($open === 0) {
                continue;
            }

            $items[] = [
                'kind' => 'NILAI',
                'title' => "Kelas {$class->name}: {$open} mapel belum Final",
                'detail' => $daysLeft < 0
                    ? "{$organization} · {$term->name} sudah berakhir."
                    : "{$organization} · {$term->name} berakhir ".($daysLeft === 0 ? 'hari ini' : "{$daysLeft} hari lagi").'.',
                'href' => "/kelas/{$class->id}?tab=mapel",
                'urgent' => $daysLeft <= 7,
            ];
        }

        return $items;
    }

    /**
     * Pertemuan yang pengampunya cuti dan belum digantikan, hari ini s.d. 7 hari ke depan (satu butir per lembaga).
     *
     * @param  array{id: string, name: string}  $organization
     * @return FollowUp|null
     */
    private function substitutes(string $tenantId, array $organization, string $today): ?array
    {
        $count = 0;
        $first = null;
        $start = CarbonImmutable::parse($today);

        for ($offset = 0; $offset <= self::SUBSTITUTE_AHEAD_DAYS; $offset++) {
            $date = $start->addDays($offset)->toDateString();

            foreach ($this->lessons->forOrganization($tenantId, $organization['id'], $date)['lessons'] as $lesson) {
                if ($lesson['entry_id'] !== null && $lesson['leave'] !== null && ($lesson['record']['status'] ?? null) !== 'DIGANTIKAN') {
                    $count++;
                    $first ??= $date;
                }
            }
        }

        if ($count === 0 || $first === null) {
            return null;
        }

        return [
            'kind' => 'PENGGANTI',
            'title' => "{$organization['name']}: {$count} pertemuan perlu guru pengganti",
            'detail' => $first === $today ? 'Mulai hari ini; pengampu sedang cuti.' : 'Terdekat '.self::shortDate($first).'; pengampu cuti.',
            'href' => "/akademik/perlu-pengganti?lembaga={$organization['id']}",
            'urgent' => $first === $today,
        ];
    }

    /**
     * Pendaftaran aktif yang tidak punya keanggotaan kelas terbuka di kelas tahun ajaran berjalan.
     *
     * @param  array<mixed>  $enrollmentIds
     * @param  array<mixed>  $classIds
     */
    private function unplacedCount(string $tenantId, array $enrollmentIds, array $classIds): int
    {
        if ($enrollmentIds === []) {
            return 0;
        }

        $placed = $classIds === [] ? 0 : DB::table('ac_class_members')
            ->where('tenant_id', $tenantId)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('class_id', $classIds)
            ->whereNull('end_date')
            ->distinct()
            ->count('enrollment_id');

        return count($enrollmentIds) - $placed;
    }

    private static function shortDate(string $date): string
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $value = CarbonImmutable::parse($date);

        return $value->day.' '.$months[$value->month - 1];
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
