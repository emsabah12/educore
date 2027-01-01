<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\HR\Contracts\ActiveEmployees;
use stdClass;

/**
 * Bentrok guru untuk seluruh jadwal beberapa lembaga sekaligus (PRD-002 §27.2, AC-14c-1b), dipakai saat
 * periode jadwal khusus ditinjau, diaktifkan, digeser, atau dikembalikan ke draf.
 *
 * Aturannya sama dengan ScheduleConflicts (jam beririsan, ada tanggal ketika keduanya berlaku, gabungan yang
 * sama dikecualikan), tetapi diperiksa untuk semua baris dalam satu query. Pasangan reguler–reguler tidak
 * dilaporkan: sudah dijaga saat jadwal disimpan dan tidak berubah karena periode.
 *
 * @phpstan-import-type Period from EffectiveSchedule
 */
final class PeriodClashes
{
    public function __construct(
        private readonly ActiveEmployees $employees,
    ) {}

    /**
     * Guru yang mengajar di lembaga-lembaga ini, urut ID (urutan kunci tetap agar tidak saling menunggu).
     *
     * @param  list<string>  $organizationIds
     * @return list<string>
     */
    public function teacherIds(string $tenantId, array $organizationIds): array
    {
        return array_values(array_map('strval', DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.organization_id', $organizationIds)
            ->whereNotNull('cs.teacher_employee_id')
            ->distinct()
            ->orderBy('cs.teacher_employee_id')
            ->pluck('cs.teacher_employee_id')
            ->all()));
    }

    /**
     * @param  list<string>  $organizationIds  hanya pasangan yang menyangkut lembaga ini
     * @param  list<Period>  $periods  periode yang dianggap aktif
     * @return list<string> pesan bentrok, siap ditampilkan
     */
    public function find(string $tenantId, array $organizationIds, array $periods): array
    {
        $teacherIds = $this->teacherIds($tenantId, $organizationIds);

        if ($teacherIds === [] || $periods === []) {
            return [];
        }

        $rows = DB::table('ac_schedule_entries as e')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->leftJoin('ac_schedule_periods as sp', 'sp.id', '=', 'e.schedule_period_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('cs.teacher_employee_id', $teacherIds)
            ->where(fn ($query) => $query->whereNull('e.schedule_period_id')->orWhereIn('e.schedule_period_id', array_column($periods, 'id')))
            ->orderBy('cs.teacher_employee_id')
            ->orderBy('e.day_of_week')
            ->orderBy('e.start_time')
            ->orderBy('e.id')
            ->get([
                'e.organization_id', 'e.academic_year_id', 'e.schedule_period_id', 'e.schedule_group_id', 'e.day_of_week', 'e.start_time', 'e.end_time',
                'cs.teacher_employee_id', 's.name as subject', 'c.name as class_name', 'o.name as organization', 'sp.name as period',
                'y.start_date as year_start', 'y.end_date as year_end',
            ])
            ->all();

        $names = $this->employees->describe($tenantId, $teacherIds);
        $messages = [];
        $count = count($rows);

        for ($i = 0; $i < $count; $i++) {
            $a = $rows[$i];

            for ($j = $i + 1; $j < $count; $j++) {
                $b = $rows[$j];

                // Urut guru, hari, jam mulai: begitu tidak beririsan lagi, sisanya juga tidak.
                if ($b->teacher_employee_id !== $a->teacher_employee_id || $b->day_of_week !== $a->day_of_week || $b->start_time >= $a->end_time) {
                    break;
                }

                if ($this->clash($a, $b, $organizationIds, $periods)) {
                    $teacher = $names[(string) $a->teacher_employee_id]['name'] ?? 'Pengampu';
                    $messages[] = "{$teacher}, ".ScheduleEntry::dayName((int) $a->day_of_week).': '.self::describe($a).' bentrok dengan '.self::describe($b).'.';
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /**
     * @param  list<string>  $organizationIds
     * @param  list<Period>  $periods
     */
    private function clash(stdClass $a, stdClass $b, array $organizationIds, array $periods): bool
    {
        if ($a->schedule_period_id === null && $b->schedule_period_id === null) {
            return false;
        }

        if ($a->schedule_group_id !== null && $a->schedule_group_id === $b->schedule_group_id) {
            return false;
        }

        if (! in_array((string) $a->organization_id, $organizationIds, true) && ! in_array((string) $b->organization_id, $organizationIds, true)) {
            return false;
        }

        return EffectiveSchedule::meet(
            $periods,
            self::scope($a),
            self::scope($b),
            (int) $a->day_of_week,
            max(substr((string) $a->year_start, 0, 10), substr((string) $b->year_start, 0, 10)),
            min(substr((string) $a->year_end, 0, 10), substr((string) $b->year_end, 0, 10)),
        );
    }

    /**
     * @return array{organization_id: string, academic_year_id: string, schedule_period_id: string|null}
     */
    private static function scope(stdClass $row): array
    {
        return [
            'organization_id' => (string) $row->organization_id,
            'academic_year_id' => (string) $row->academic_year_id,
            'schedule_period_id' => $row->schedule_period_id === null ? null : (string) $row->schedule_period_id,
        ];
    }

    private static function describe(stdClass $row): string
    {
        $time = ScheduleEntry::displayTime((string) $row->start_time).'–'.ScheduleEntry::displayTime((string) $row->end_time);

        return "{$time} {$row->subject} {$row->class_name} ({$row->organization}, ".($row->period ?? 'jadwal reguler').')';
    }
}
