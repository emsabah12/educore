<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;

/**
 * Data halaman Jadwal khusus (PRD-002 §27.2, AC-14c-1b). Hanya membaca.
 *
 * @phpstan-type PeriodRow array{id: string, name: string, organization_id: string, organization: string, start: string, end: string, status: string, state: string, state_label: string, entries: int}
 * @phpstan-type TimeRow array{key: string, start: string, end: string, count: int, new_start: string|null, new_end: string|null, skipped: bool}
 * @phpstan-type EntryRow array{id: string, day: int, start: string, end: string, source: string|null, subject: string, teacher: string|null, grouped: bool}
 */
final class SchedulePeriodQuery
{
    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly EffectiveSchedule $effective,
        private readonly PeriodClashes $clashes,
        private readonly ManageSchedulePeriods $periods,
    ) {}

    /**
     * @param  list<string>  $organizationIds
     * @return list<PeriodRow> terbaru dulu
     */
    public function list(string $tenantId, array $organizationIds): array
    {
        $rows = DB::table('ac_schedule_periods as p')
            ->join('organizations as o', 'o.id', '=', 'p.organization_id')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('p.organization_id', $organizationIds)
            ->orderByDesc('p.start_date')
            ->orderBy('o.name')
            ->select(['p.*', 'o.name as organization'])
            ->selectSub(fn ($query) => $query->from('ac_schedule_entries as e')->selectRaw('count(*)')->whereColumn('e.schedule_period_id', 'p.id'), 'entries')
            ->get();

        $list = [];

        foreach ($rows as $row) {
            $start = substr((string) $row->start_date, 0, 10);
            $end = substr((string) $row->end_date, 0, 10);
            [$state, $label] = self::state((string) $row->status, $start, $end);

            $list[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'organization_id' => (string) $row->organization_id,
                'organization' => (string) $row->organization,
                'start' => $start,
                'end' => $end,
                'status' => (string) $row->status,
                'state' => $state,
                'state_label' => $label,
                'entries' => (int) $row->entries,
            ];
        }

        return $list;
    }

    /**
     * Jam reguler yang berbeda-beda di lembaga ini, beserta jam baru dari penyalinan terakhir.
     *
     * @return list<TimeRow>
     */
    public function times(SchedulePeriod $period): array
    {
        $copied = [];

        foreach (DB::table('ac_schedule_entries')->where('schedule_period_id', $period->id)->whereNotNull('source_start_time')
            // Yang paling banyak dipakai dulu: baris yang digeser satu per satu (AC-14c-2) tidak menentukan isian ulang.
            ->groupBy('source_start_time', 'source_end_time', 'start_time', 'end_time')
            ->orderByRaw('count(*) desc')
            ->orderBy('start_time')
            ->get(['source_start_time', 'source_end_time', 'start_time', 'end_time']) as $row) {
            $copied[ManageSchedulePeriods::timeKey((string) $row->source_start_time, (string) $row->source_end_time)] ??= [
                substr((string) $row->start_time, 0, 5), substr((string) $row->end_time, 0, 5),
            ];
        }

        $times = [];

        foreach ($this->periods->regularRows($period) as $row) {
            $key = ManageSchedulePeriods::timeKey((string) $row->start_time, (string) $row->end_time);
            $times[$key] ??= [
                'key' => $key,
                'start' => substr((string) $row->start_time, 0, 5),
                'end' => substr((string) $row->end_time, 0, 5),
                'count' => 0,
                'new_start' => $copied[$key][0] ?? null,
                'new_end' => $copied[$key][1] ?? null,
                // Sudah pernah disalin tetapi jam ini tidak ikut = dulu sengaja dilewati.
                'skipped' => $copied !== [] && ! isset($copied[$key]),
            ];
            $times[$key]['count']++;
        }

        return array_values($times);
    }

    /**
     * Isi periode per kelas aktif (juga kelas yang belum punya jadwal), urut hari & jam.
     *
     * @return list<array{id: string, name: string, entries: list<EntryRow>}>
     */
    public function classes(SchedulePeriod $period): array
    {
        $rows = DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->where('e.schedule_period_id', $period->id)
            ->orderBy('e.day_of_week')
            ->orderBy('e.start_time')
            ->orderBy('e.id')
            ->get(['e.*', 's.name as subject', 'cs.teacher_employee_id']);

        $teacherIds = [];

        foreach ($rows as $row) {
            if ($row->teacher_employee_id !== null) {
                $teacherIds[] = (string) $row->teacher_employee_id;
            }
        }

        $teachers = $this->employees->describe($period->tenant_id, array_values(array_unique($teacherIds)));
        $byClass = [];

        foreach ($rows as $row) {
            $byClass[(string) $row->class_id][] = [
                'id' => (string) $row->id,
                'day' => (int) $row->day_of_week,
                'start' => substr((string) $row->start_time, 0, 5),
                'end' => substr((string) $row->end_time, 0, 5),
                'source' => $row->source_start_time === null ? null : ManageSchedulePeriods::timeKey((string) $row->source_start_time, (string) $row->source_end_time),
                'subject' => (string) $row->subject,
                'teacher' => $row->teacher_employee_id === null ? null : ($teachers[(string) $row->teacher_employee_id]['name'] ?? null),
                'grouped' => $row->schedule_group_id !== null,
            ];
        }

        $classes = [];

        foreach ($this->classOptions($period) as $class) {
            $classes[] = ['id' => $class['value'], 'name' => $class['label'], 'entries' => $byClass[$class['value']] ?? []];
        }

        return $classes;
    }

    /**
     * Kelas aktif di lembaga & tahun ajaran periode, urut tingkat lalu nama.
     *
     * @return list<array{value: string, label: string}>
     */
    public function classOptions(SchedulePeriod $period): array
    {
        return ClassDirectory::activeOptions($period->tenant_id, $period->organization_id, $period->academic_year_id);
    }

    /**
     * Pilihan periode jadwal khusus di menu Jadwal pelajaran (AC-15a), terbaru dulu.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(string $organizationId, string $yearId, bool $withDrafts): array
    {
        $options = [];

        foreach (DB::table('ac_schedule_periods')
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $yearId)
            ->when(! $withDrafts, fn ($query) => $query->where('status', SchedulePeriod::ACTIVE))
            ->orderByDesc('start_date')
            ->get(['id', 'name', 'status', 'start_date', 'end_date']) as $row) {
            [, $label] = self::state((string) $row->status, substr((string) $row->start_date, 0, 10), substr((string) $row->end_date, 0, 10));
            $options[] = ['value' => (string) $row->id, 'label' => "{$row->name} ({$label})"];
        }

        return $options;
    }

    /**
     * Peringatan bentrok bila periode ini diaktifkan sendirian; $className = hanya yang menyangkut kelas itu.
     *
     * @return list<string>
     */
    public function warnings(SchedulePeriod $period, ?string $className = null): array
    {
        $warnings = $this->clashes->find($period->tenant_id, [$period->organization_id], $this->effective->periods($period->tenant_id, [$period->id]));

        return $className === null
            ? $warnings
            : array_values(array_filter($warnings, fn (string $warning): bool => str_contains($warning, " {$className} (")));
    }

    /**
     * Periode aktif lembaga yang sedang atau akan berjalan di tahun ajaran itu (untuk pemberitahuan di detail kelas).
     *
     * @return array{id: string, name: string, start: string, end: string, running: bool}|null
     */
    public function upcoming(string $organizationId, string $yearId): ?array
    {
        $today = BusinessClock::todayString();
        $row = DB::table('ac_schedule_periods')
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $yearId)
            ->where('status', SchedulePeriod::ACTIVE)
            ->where('end_date', '>=', $today)
            ->orderBy('start_date')
            ->first(['id', 'name', 'start_date', 'end_date']);

        if ($row === null) {
            return null;
        }

        $start = substr((string) $row->start_date, 0, 10);

        return ['id' => (string) $row->id, 'name' => (string) $row->name, 'start' => $start, 'end' => substr((string) $row->end_date, 0, 10), 'running' => $start <= $today];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function state(string $status, string $start, string $end): array
    {
        $today = BusinessClock::todayString();

        return match (true) {
            $status === SchedulePeriod::DRAFT => ['draf', 'Draf'],
            $end < $today => ['selesai', 'Selesai'],
            $start <= $today => ['berjalan', 'Sedang berlaku'],
            default => ['akan', 'Akan berlaku'],
        };
    }
}
