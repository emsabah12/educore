<?php

namespace Modules\Academic\Application\Classroom;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\TeachingPayRules;
use stdClass;

/**
 * Rekap jam mengajar per minggu dari jadwal (PRD-002 §28.4, AC-15c): mapel, kelas, hari, pertemuan, dan JP tiap
 * guru di satu lembaga. Berbeda dari rekap presensi mengajar (§20.4) yang menghitung pertemuan terlaksana.
 *
 * - JP sama dengan honor (PRD-001 §16.2): JP tersimpan (slot), atau durasi ÷ menit per JP dibulatkan ke bawah.
 * - Jadwal gabungan (AC-12) dihitung satu pertemuan, tetapi semua kelasnya terhitung di kolom Kelas.
 * - Pengampu yang belum punya jadwal tetap tampil dengan angka 0; jadwal tanpa pengampu dijumlah di baris terakhir.
 * - JP di lembaga lain: jadwal yang berlaku di sana pada tanggal acuan. Jadwal reguler dibandingkan dengan jadwal
 *   reguler; periode khusus memakai pertengahan periodenya.
 *
 * Hak akses dicek pemanggil.
 *
 * @phpstan-type Detail array{classes: string, subject: string, meetings: int, jp: int}
 * @phpstan-type Row array{employee_id: string|null, name: string, subjects: int, classes: int, days: int, meetings: int, jp: int, elsewhere_jp: int, details: list<Detail>}
 * @phpstan-type Recap array{minutes_per_jp: int, rows: list<Row>, totals: array{subjects: int, classes: int, days: int, meetings: int, jp: int}}
 */
final class ScheduleRecap
{
    public const UNASSIGNED = 'Belum ada pengampu';

    public function __construct(
        private readonly TeacherSchedule $teachers,
        private readonly TeachingPayRules $payRules,
    ) {}

    /**
     * @return Recap
     */
    public function build(string $tenantId, string $organizationId, AcademicYear $year, ?SchedulePeriod $period): array
    {
        $minutes = $this->payRules->minutesPerJp($tenantId, $organizationId);
        $teachers = $this->teachers->teachers($tenantId, $organizationId, $year->id);
        $query = $this->entries($tenantId)->where('e.organization_id', $organizationId)->where('e.academic_year_id', $year->id);
        $period === null ? EffectiveSchedule::regular($query) : $query->where('e.schedule_period_id', $period->id);

        /** @var array<string, list<list<stdClass>>> $meetings guru ('' = tanpa pengampu) → pertemuan → baris kelasnya */
        $meetings = [];

        foreach ($this->meetings($query) as $meeting) {
            $meetings[(string) $meeting[0]->teacher_employee_id][] = $meeting;
        }

        $elsewhere = $this->elsewhere($tenantId, $organizationId, $year, $period, array_column($teachers, 'value'));
        $rows = [];

        foreach ($teachers as $teacher) {
            $rows[] = ['employee_id' => $teacher['value'], 'name' => $teacher['label']]
                + $this->summary($meetings[$teacher['value']] ?? [], $minutes)
                + ['elsewhere_jp' => $elsewhere[$teacher['value']] ?? 0];
        }

        if (isset($meetings[''])) {
            $rows[] = ['employee_id' => null, 'name' => self::UNASSIGNED] + $this->summary($meetings[''], $minutes) + ['elsewhere_jp' => 0];
        }

        $totals = $this->summary(array_merge(...array_values($meetings)), $minutes);
        unset($totals['details']);

        return ['minutes_per_jp' => $minutes, 'rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  list<list<stdClass>>  $meetings
     * @return array{subjects: int, classes: int, days: int, meetings: int, jp: int, details: list<Detail>}
     */
    private function summary(array $meetings, int $minutes): array
    {
        $subjects = [];
        $classes = [];
        $days = [];
        $jp = 0;
        /** @var array<string, Detail> $details */
        $details = [];

        foreach ($meetings as $meeting) {
            $names = [];

            foreach ($meeting as $row) {
                $subjects[(string) $row->subject_id] = true;
                $classes[(string) $row->class_id] = true;
                $names[] = (string) $row->class_name;
            }

            $first = $meeting[0];
            $days[(int) $first->day_of_week] = true;
            $meetingJp = self::jp($first, $minutes);
            $jp += $meetingJp;

            $label = implode(' + ', $names);
            $key = $label.'|'.$first->subject_id;
            $details[$key] ??= ['classes' => $label, 'subject' => (string) $first->subject, 'meetings' => 0, 'jp' => 0];
            $details[$key]['meetings']++;
            $details[$key]['jp'] += $meetingJp;
        }

        $details = array_values($details);
        usort($details, fn (array $a, array $b): int => strnatcasecmp($a['classes'], $b['classes']) ?: strnatcasecmp($a['subject'], $b['subject']));

        return [
            'subjects' => count($subjects),
            'classes' => count($classes),
            'days' => count($days),
            'meetings' => count($meetings),
            'jp' => $jp,
            'details' => $details,
        ];
    }

    /**
     * JP per minggu tiap guru di semua lembaga lain.
     *
     * @param  list<string>  $teacherIds
     * @return array<string, int>
     */
    private function elsewhere(string $tenantId, string $organizationId, AcademicYear $year, ?SchedulePeriod $period, array $teacherIds): array
    {
        if ($teacherIds === []) {
            return [];
        }

        $date = $period === null
            ? max($year->start_date->toDateString(), min($year->end_date->toDateString(), BusinessClock::todayString()))
            : self::middle($period->start_date->toDateString(), $period->end_date->toDateString());

        $query = $this->entries($tenantId)
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.organization_id', '<>', $organizationId)
            ->whereIn('cs.teacher_employee_id', $teacherIds)
            ->where('y.start_date', '<=', $date)
            ->where('y.end_date', '>=', $date);
        $period === null ? EffectiveSchedule::regular($query) : EffectiveSchedule::on($query, $date);

        $minutes = [];
        $result = [];

        foreach ($this->meetings($query) as [$row]) {
            $organization = (string) $row->organization_id;
            $minutes[$organization] ??= $this->payRules->minutesPerJp($tenantId, $organization);
            $teacher = (string) $row->teacher_employee_id;
            $result[$teacher] = ($result[$teacher] ?? 0) + self::jp($row, $minutes[$organization]);
        }

        return $result;
    }

    private function entries(string $tenantId): Builder
    {
        return DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->where('e.tenant_id', $tenantId)
            ->where('c.is_active', true)
            ->orderBy('c.grade')
            ->orderByRaw('lower(c.name)')
            ->orderBy('e.id');
    }

    /**
     * Baris jadwal dikelompokkan per pertemuan: gabungan = satu pertemuan berisi beberapa kelas.
     *
     * @return list<non-empty-list<stdClass>>
     */
    private function meetings(Builder $query): array
    {
        $meetings = [];

        foreach ($query->get([
            'e.id', 'e.organization_id', 'e.class_id', 'e.schedule_group_id', 'e.day_of_week', 'e.start_time', 'e.end_time', 'e.jp_count',
            'cs.teacher_employee_id', 'cs.subject_id', 's.name as subject', 'c.name as class_name',
        ]) as $row) {
            $meetings[(string) ($row->schedule_group_id ?? $row->id)][] = $row;
        }

        return array_values($meetings);
    }

    private static function jp(stdClass $row, int $minutes): int
    {
        return $row->jp_count !== null
            ? (int) $row->jp_count
            : intdiv(self::minuteOfDay((string) $row->end_time) - self::minuteOfDay((string) $row->start_time), $minutes);
    }

    private static function minuteOfDay(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private static function middle(string $start, string $end): string
    {
        $from = CarbonImmutable::parse($start);

        return $from->addDays(intdiv((int) $from->diffInDays(CarbonImmutable::parse($end)), 2))->toDateString();
    }
}
