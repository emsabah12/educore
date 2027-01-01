<?php

namespace Modules\Academic\Application\Teaching;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Classroom\EffectiveSchedule;
use Modules\Academic\Domain\Teaching\TeachingStatus;
use Modules\HR\Contracts\TeachingLoad;
use stdClass;

/**
 * Beban mengajar untuk honor JP HR (PRD-001 §16.2; PRD-002 §16 jadwal, §20 presensi mengajar). Hanya membaca.
 *
 * - weekly: baris jadwal kelas aktif di tahun ajaran yang memuat tanggal itu; pengampu = guru mapel kelas.
 * - taught: catatan presensi mengajar — Mengajar (pengampu) atau Digantikan (pengganti) — di rentang tanggal.
 *
 * Periode jadwal khusus (AC-14c, OD-AC-45):
 * - "Tetap" ($followPeriod false): jam mati dari jadwal reguler; jam hidup memakai durasi reguler asal salinan.
 * - "Ikut jadwal khusus" (true): jam mati dari jadwal yang berlaku pada $date; jam hidup memakai durasi sebenarnya.
 *
 * Jadwal yang diisi lewat slot membawa jumlah JP-nya (AC-14b); yang lain jp = null, dihitung HR dari durasi.
 *
 * Jadwal gabungan (PRD-002 §25, OD-AC-38): beberapa kelas dalam satu gabungan dihitung **sekali** per guru
 * (jam mati: satu baris per gabungan; jam hidup: satu pertemuan per gabungan per tanggal).
 */
final class AcademicTeachingLoad implements TeachingLoad
{
    public function weekly(string $tenantId, array $employeeIds, string $date, bool $followPeriod = false): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $entries = DB::table('ac_schedule_entries as e');
        $rows = ($followPeriod ? EffectiveSchedule::on($entries, $date) : EffectiveSchedule::regular($entries))
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('cs.teacher_employee_id', $employeeIds)
            ->where('c.is_active', true)
            ->where('y.start_date', '<=', $date)
            ->where('y.end_date', '>=', $date)
            ->get(['cs.teacher_employee_id as employee_id', 'c.organization_id', 'e.start_time', 'e.end_time', 'e.jp_count', 'e.schedule_group_id']);

        return $this->group($this->oncePerGroup($rows->all(), fn (stdClass $row): ?string => $row->schedule_group_id === null ? null : (string) $row->schedule_group_id));
    }

    public function taught(string $tenantId, array $employeeIds, string $start, string $end, bool $followPeriod = false): array
    {
        if ($employeeIds === [] || $end < $start) {
            return [];
        }

        // Penanda gabungan: yang disalin di catatan (AC-12b), atau dari baris jadwalnya bila belum disalin.
        $base = fn (): Builder => DB::table('ac_teaching_records as r')
            ->leftJoin('ac_schedule_entries as e', 'e.id', '=', 'r.schedule_entry_id')
            ->where('r.tenant_id', $tenantId)
            ->whereBetween('r.date', [$start, $end]);
        $times = $followPeriod
            ? ['r.start_time', 'r.end_time', 'r.jp_count']
            : [DB::raw('coalesce(r.source_start_time, r.start_time) as start_time'), DB::raw('coalesce(r.source_end_time, r.end_time) as end_time'),
                DB::raw('case when r.source_start_time is null then r.jp_count else r.source_jp_count end as jp_count')];
        $columns = ['r.organization_id', ...$times, 'r.date', DB::raw('coalesce(r.schedule_group_id, e.schedule_group_id) as group_id')];

        $taught = $base()
            ->where('r.status', TeachingStatus::Taught->value)
            ->whereIn('r.teacher_employee_id', $employeeIds)
            ->get(['r.teacher_employee_id as employee_id', ...$columns]);

        $substituting = $base()
            ->where('r.status', TeachingStatus::Substituted->value)
            ->whereIn('r.substitute_employee_id', $employeeIds)
            ->get(['r.substitute_employee_id as employee_id', ...$columns]);

        return $this->group($this->oncePerGroup(
            [...$taught->all(), ...$substituting->all()],
            fn (stdClass $row): ?string => $row->group_id === null ? null : $row->group_id.'|'.(string) $row->date,
        ));
    }

    /**
     * Buang baris kedua dst. dari gabungan yang sama untuk guru yang sama (kunci null = bukan gabungan).
     *
     * @param  array<int, stdClass>  $rows
     * @param  callable(stdClass): ?string  $groupKey
     * @return list<stdClass>
     */
    private function oncePerGroup(array $rows, callable $groupKey): array
    {
        $seen = [];
        $kept = [];

        foreach ($rows as $row) {
            $key = $groupKey($row);

            if ($key !== null) {
                $key = (string) $row->employee_id.'|'.$key;

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
            }

            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * @param  array<int, stdClass>  $rows
     * @return array<string, array<string, list<array{minutes: int, jp: int|null}>>>
     */
    private function group(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $minutes = intdiv(self::seconds((string) $row->end_time) - self::seconds((string) $row->start_time), 60);

            if ($minutes > 0) {
                $result[(string) $row->employee_id][(string) $row->organization_id][] = ['minutes' => $minutes, 'jp' => $row->jp_count === null ? null : (int) $row->jp_count];
            }
        }

        return $result;
    }

    private static function seconds(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [0, 0]);

        return $hour * 3600 + $minute * 60;
    }
}
