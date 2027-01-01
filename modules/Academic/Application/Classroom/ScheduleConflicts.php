<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\HR\Contracts\ActiveEmployees;
use stdClass;

/**
 * Pemeriksaan bentrok jadwal (PRD-002 §16 AC-3c) [OWNER, 2026-10-21]:
 * - Bentrok kelas: kelas yang sama punya dua baris yang jamnya beririsan di hari yang sama.
 * - Bentrok guru: guru pengampu yang sama mengajar di dua tempat yang jamnya beririsan di hari yang
 *   sama, di seluruh yayasan, pada tahun ajaran yang tanggalnya beririsan.
 *
 * - Jadwal gabungan (AC-12, PRD-002 §25): baris dalam gabungan yang sama tidak saling bentrok guru.
 *
 * - Periode jadwal khusus (AC-14c): dua baris hanya bentrok bila ada tanggal ketika keduanya sama-sama
 *   berlaku. Jadwal reguler lembaga yang sedang Ramadan tidak bentrok dengan jadwal Ramadan-nya.
 *
 * Jam "beririsan" = mulai A < selesai B dan mulai B < selesai A (07.00–08.00 lalu 08.00–09.00 tidak bentrok).
 * Pemanggil wajib di dalam transaksi dan sudah mengunci kelas (bentrok kelas) serta memanggil
 * lockTeacher() (bentrok guru) agar dua penyimpanan bersamaan tidak lolos.
 */
final class ScheduleConflicts
{
    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly EffectiveSchedule $effective,
    ) {}

    /**
     * Kunci per guru sampai transaksi selesai.
     */
    public function lockTeacher(string $teacherEmployeeId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ac-teacher-schedule:'.$teacherEmployeeId]);
    }

    /**
     * Satu kelas hanya dibandingkan di dalam jadwal yang sama: reguler ($periodId null) atau periode itu,
     * karena keduanya tidak pernah berlaku bersamaan.
     *
     * @return string|null pesan bentrok, atau null bila aman
     */
    public function classClash(string $classId, int $day, string $start, string $end, ?string $exceptEntryId, ?string $periodId = null): ?string
    {
        $query = DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->where('e.class_id', $classId)
            ->where('e.day_of_week', $day)
            ->where('e.start_time', '<', $end)
            ->where('e.end_time', '>', $start)
            ->orderBy('e.start_time');

        if ($exceptEntryId !== null) {
            $query->where('e.id', '<>', $exceptEntryId);
        }

        $periodId === null ? EffectiveSchedule::regular($query) : $query->where('e.schedule_period_id', $periodId);

        $clash = $query->first(['e.day_of_week', 'e.start_time', 'e.end_time', 's.name']);

        if ($clash === null) {
            return null;
        }

        return 'Bentrok dengan jadwal kelas ini: '.$this->slot($clash).' '.(string) $clash->name.'.';
    }

    /**
     * @param  list<string>  $exceptClassSubjectIds  mapel kelas yang sedang diganti pengampunya (jadwalnya sendiri tidak dihitung)
     * @param  string|null  $exceptGroupId  gabungan yang sedang disimpan (baris anggotanya tidak dihitung)
     * @param  string|null  $periodId  periode milik baris yang diperiksa (null = reguler)
     * @param  list<string>  $assumeActive  periode draf yang diperiksa seolah-olah sudah aktif
     * @return string|null pesan bentrok, atau null bila aman
     */
    public function teacherClash(
        string $tenantId,
        string $organizationId,
        string $teacherEmployeeId,
        AcademicYear $year,
        int $day,
        string $start,
        string $end,
        ?string $exceptEntryId,
        array $exceptClassSubjectIds = [],
        ?string $exceptGroupId = null,
        ?string $periodId = null,
        array $assumeActive = [],
    ): ?string {
        $periods = $this->effective->periods($tenantId, $assumeActive);
        $query = DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.tenant_id', $tenantId)
            ->where('cs.teacher_employee_id', $teacherEmployeeId)
            ->where('e.day_of_week', $day)
            ->where('e.start_time', '<', $end)
            ->where('e.end_time', '>', $start)
            ->where('y.start_date', '<=', $year->end_date->toDateString())
            ->where('y.end_date', '>=', $year->start_date->toDateString())
            ->where(fn ($inner) => $inner->whereNull('e.schedule_period_id')->orWhereIn('e.schedule_period_id', array_column($periods, 'id')))
            ->orderBy('e.start_time');

        if ($exceptEntryId !== null) {
            $query->where('e.id', '<>', $exceptEntryId);
        }

        if ($exceptClassSubjectIds !== []) {
            $query->whereNotIn('e.class_subject_id', $exceptClassSubjectIds);
        }

        if ($exceptGroupId !== null) {
            $query->where(fn ($inner) => $inner->whereNull('e.schedule_group_id')->orWhere('e.schedule_group_id', '<>', $exceptGroupId));
        }

        $own = ['organization_id' => $organizationId, 'academic_year_id' => $year->id, 'schedule_period_id' => $periodId];
        $clash = null;

        $rows = $query->get([
            'e.day_of_week', 'e.start_time', 'e.end_time', 'e.organization_id', 'e.academic_year_id', 'e.schedule_period_id',
            'y.start_date as year_start', 'y.end_date as year_end', 's.name', 'c.name as class_name', 'o.name as organization_name',
        ]);

        foreach ($rows as $row) {
            $other = [
                'organization_id' => (string) $row->organization_id,
                'academic_year_id' => (string) $row->academic_year_id,
                'schedule_period_id' => $row->schedule_period_id === null ? null : (string) $row->schedule_period_id,
            ];
            $from = max($year->start_date->toDateString(), substr((string) $row->year_start, 0, 10));
            $until = min($year->end_date->toDateString(), substr((string) $row->year_end, 0, 10));

            if (EffectiveSchedule::meet($periods, $own, $other, $day, $from, $until)) {
                $clash = $row;

                break;
            }
        }

        if ($clash === null) {
            return null;
        }

        $teacher = $this->employees->describe($tenantId, [$teacherEmployeeId])[$teacherEmployeeId]['name'] ?? 'pengampu';

        return "Bentrok jadwal guru {$teacher}: ".$this->slot($clash).' '.(string) $clash->name.' di kelas '.(string) $clash->class_name.' ('.(string) $clash->organization_name.').';
    }

    /**
     * "Senin 07.00–08.20".
     */
    private function slot(stdClass $row): string
    {
        return ScheduleEntry::dayName((int) $row->day_of_week).' '
            .ScheduleEntry::displayTime((string) $row->start_time).'–'
            .ScheduleEntry::displayTime((string) $row->end_time);
    }
}
