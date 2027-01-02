<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\HR\Contracts\ActiveEmployees;

/**
 * Jadwal mingguan satu guru di satu lembaga (PRD-002 §28.3, AC-15b). Hanya membaca.
 *
 * - Jadwal gabungan (AC-12) tampil satu baris; kelas lain disebut di `group`.
 * - Jam di lembaga lain = "sibuk": dihitung dengan aturan yang sama dengan bentrok guru (ScheduleConflicts), yaitu
 *   hanya bila ada tanggal ketika kedua jadwal sama-sama berlaku. Hanya jam & nama lembaga yang dibuka, bukan
 *   kelas atau mapelnya, karena pembacanya belum tentu berhak melihat lembaga itu.
 *
 * @phpstan-type Assignment array{id: string, class_id: string, class_name: string, subject: string}
 * @phpstan-type Busy array{day: int, start: string, end: string, organization: string}
 */
final class TeacherSchedule
{
    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly EffectiveSchedule $effective,
        private readonly ScheduleGroups $groups,
    ) {}

    /**
     * Guru yang mengampu minimal satu mapel di kelas aktif lembaga & tahun ajaran itu, urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    public function teachers(string $tenantId, string $organizationId, string $yearId): array
    {
        $ids = [];

        foreach (DB::table('ac_class_subjects as cs')
            ->join('ac_classes as c', 'c.id', '=', 'cs.class_id')
            ->where('c.tenant_id', $tenantId)
            ->where('c.organization_id', $organizationId)
            ->where('c.academic_year_id', $yearId)
            ->where('c.is_active', true)
            ->whereNotNull('cs.teacher_employee_id')
            ->distinct()
            ->pluck('cs.teacher_employee_id') as $id) {
            $ids[] = (string) $id;
        }

        $options = [];

        foreach ($this->employees->describe($tenantId, $ids) as $id => $teacher) {
            $options[] = ['value' => (string) $id, 'label' => $teacher['name']];
        }

        usort($options, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * Kelas & mapel yang diampu: hanya ini yang bisa ditambahkan ke jadwalnya.
     *
     * @return list<Assignment>
     */
    public function assignments(string $organizationId, string $yearId, string $teacherId): array
    {
        $result = [];

        foreach (DB::table('ac_class_subjects as cs')
            ->join('ac_classes as c', 'c.id', '=', 'cs.class_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->where('c.organization_id', $organizationId)
            ->where('c.academic_year_id', $yearId)
            ->where('c.is_active', true)
            ->where('cs.teacher_employee_id', $teacherId)
            ->orderBy('c.grade')
            ->orderByRaw('lower(c.name)')
            ->orderByRaw('lower(s.name)')
            ->get(['cs.id', 'cs.class_id', 'c.name as class_name', 's.name as subject']) as $row) {
            $result[] = ['id' => (string) $row->id, 'class_id' => (string) $row->class_id, 'class_name' => (string) $row->class_name, 'subject' => (string) $row->subject];
        }

        return $result;
    }

    /**
     * Jadwalnya di lembaga ini: reguler ($periodId null) atau periode itu, urut hari & jam.
     *
     * @return list<array{id: string, class_subject_id: string, class_id: string, class_name: string, day: int, start: string, end: string, jp: int|null, subject: string, teacher: null, group: list<array{class_id: string, class_name: string}>}>
     */
    public function entries(string $organizationId, string $yearId, string $teacherId, ?string $periodId): array
    {
        $query = DB::table('ac_schedule_entries as e');
        $rows = ($periodId === null ? EffectiveSchedule::regular($query) : $query->where('e.schedule_period_id', $periodId))
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->where('e.organization_id', $organizationId)
            ->where('e.academic_year_id', $yearId)
            ->where('c.is_active', true)
            ->where('cs.teacher_employee_id', $teacherId)
            ->orderBy('e.day_of_week')
            ->orderBy('e.start_time')
            ->orderBy('c.grade')
            ->orderByRaw('lower(c.name)')
            ->get(['e.id', 'e.class_subject_id', 'e.class_id', 'e.schedule_group_id', 'e.day_of_week', 'e.start_time', 'e.end_time', 'e.jp_count', 'c.name as class_name', 's.name as subject']);

        $groupIds = [];

        foreach ($rows as $row) {
            if ($row->schedule_group_id !== null) {
                $groupIds[(string) $row->schedule_group_id] = true;
            }
        }

        $members = $this->groups->members(array_map(strval(...), array_keys($groupIds)));
        $seen = [];
        $entries = [];

        foreach ($rows as $row) {
            $groupId = $row->schedule_group_id === null ? null : (string) $row->schedule_group_id;

            if ($groupId !== null) {
                if (isset($seen[$groupId])) {
                    continue;
                }

                $seen[$groupId] = true;
            }

            $classId = (string) $row->class_id;
            $entries[] = [
                'id' => (string) $row->id,
                'class_subject_id' => (string) $row->class_subject_id,
                'class_id' => $classId,
                'class_name' => (string) $row->class_name,
                'day' => (int) $row->day_of_week,
                'start' => substr((string) $row->start_time, 0, 5),
                'end' => substr((string) $row->end_time, 0, 5),
                'jp' => $row->jp_count === null ? null : (int) $row->jp_count,
                'subject' => (string) $row->subject,
                'teacher' => null,
                'group' => $groupId === null ? [] : array_values(array_filter($members[$groupId] ?? [], fn (array $member): bool => $member['class_id'] !== $classId)),
            ];
        }

        return $entries;
    }

    /**
     * Jam guru ini di lembaga lain yang membuat jadwal yang sedang dibuka bentrok.
     *
     * @return list<Busy>
     */
    public function busy(string $tenantId, string $organizationId, AcademicYear $year, string $teacherId, ?SchedulePeriod $period): array
    {
        // Draf yang sedang dibuka diperiksa seolah-olah sudah aktif, sama dengan saat akan diaktifkan.
        $periods = $this->effective->periods($tenantId, $period === null ? [] : [$period->id]);
        $own = ['organization_id' => $organizationId, 'academic_year_id' => $year->id, 'schedule_period_id' => $period?->id];
        $yearStart = $year->start_date->toDateString();
        $yearEnd = $year->end_date->toDateString();
        $busy = [];

        foreach (DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.tenant_id', $tenantId)
            ->where('e.organization_id', '<>', $organizationId)
            ->where('cs.teacher_employee_id', $teacherId)
            ->where('y.start_date', '<=', $yearEnd)
            ->where('y.end_date', '>=', $yearStart)
            ->where(fn ($query) => $query->whereNull('e.schedule_period_id')->orWhereIn('e.schedule_period_id', array_column($periods, 'id')))
            ->orderBy('e.day_of_week')
            ->orderBy('e.start_time')
            ->orderBy('o.name')
            ->get(['e.day_of_week', 'e.start_time', 'e.end_time', 'e.organization_id', 'e.academic_year_id', 'e.schedule_period_id', 'y.start_date as year_start', 'y.end_date as year_end', 'o.name as organization']) as $row) {
            $other = [
                'organization_id' => (string) $row->organization_id,
                'academic_year_id' => (string) $row->academic_year_id,
                'schedule_period_id' => $row->schedule_period_id === null ? null : (string) $row->schedule_period_id,
            ];
            $day = (int) $row->day_of_week;

            if (! EffectiveSchedule::meet($periods, $own, $other, $day, max($yearStart, substr((string) $row->year_start, 0, 10)), min($yearEnd, substr((string) $row->year_end, 0, 10)))) {
                continue;
            }

            $item = ['day' => $day, 'start' => substr((string) $row->start_time, 0, 5), 'end' => substr((string) $row->end_time, 0, 5), 'organization' => (string) $row->organization];
            // Gabungan beberapa kelas di jam yang sama cukup disebut sekali.
            $busy[implode('|', $item)] = $item;
        }

        return array_values($busy);
    }
}
