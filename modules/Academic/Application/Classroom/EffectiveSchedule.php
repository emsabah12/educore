<?php

namespace Modules\Academic\Application\Classroom;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;

/**
 * Satu-satunya tempat yang menentukan baris jadwal mana yang berlaku pada sebuah tanggal (PRD-002 AC-14c).
 *
 * - Tanggal di dalam periode AKTIF lembaga → hanya baris milik periode itu.
 * - Tanggal lain → hanya baris reguler (`schedule_period_id` kosong).
 * - Periode DRAF tidak pernah berlaku.
 *
 * Semua pembaca `ac_schedule_entries` wajib memakai on() (berdasar tanggal) atau regular() (jadwal reguler
 * saja); tanpa itu jadwal Ramadan dan reguler tampil bersamaan. Hari & tahun ajaran tetap disaring pemanggil.
 *
 * @phpstan-type Period array{id: string, organization_id: string, academic_year_id: string, start: string, end: string}
 */
final class EffectiveSchedule
{
    /**
     * Saring query ke baris yang berlaku pada $date. $alias = alias tabel ac_schedule_entries.
     */
    public static function on(Builder $query, string $date, string $alias = 'e'): Builder
    {
        $active = fn (Builder $period): Builder => $period
            ->from('ac_schedule_periods as sp')
            ->selectRaw('1')
            ->where('sp.status', SchedulePeriod::ACTIVE)
            ->where('sp.start_date', '<=', $date)
            ->where('sp.end_date', '>=', $date);

        return $query->where(fn (Builder $either) => $either
            ->where(fn (Builder $regular) => $regular
                ->whereNull($alias.'.schedule_period_id')
                ->whereNotExists(fn (Builder $period) => $active($period)
                    ->whereColumn('sp.organization_id', $alias.'.organization_id')
                    ->whereColumn('sp.academic_year_id', $alias.'.academic_year_id')))
            ->orWhereExists(fn (Builder $period) => $active($period)->whereColumn('sp.id', $alias.'.schedule_period_id')));
    }

    /**
     * Hanya jadwal reguler, apa pun tanggalnya (mis. pengaturan jadwal di detail kelas).
     */
    public static function regular(Builder $query, string $alias = 'e'): Builder
    {
        return $query->whereNull($alias.'.schedule_period_id');
    }

    /**
     * Apakah baris jadwal ini berlaku pada tanggal itu (hari dalam pekan tidak diperiksa).
     */
    public function isEffective(ScheduleEntry $entry, string $date): bool
    {
        return self::on(DB::table('ac_schedule_entries as e')->where('e.id', $entry->id), $date)->exists();
    }

    /**
     * Periode yang dianggap aktif di satu yayasan: yang berstatus AKTIF ditambah $assumeActive (draf yang
     * sedang diperiksa sebelum diaktifkan).
     *
     * @param  list<string>  $assumeActive
     * @return list<Period>
     */
    public function periods(string $tenantId, array $assumeActive = []): array
    {
        $periods = [];

        $rows = DB::table('ac_schedule_periods')
            ->where('tenant_id', $tenantId)
            ->where(fn (Builder $query) => $query->where('status', SchedulePeriod::ACTIVE)->orWhereIn('id', $assumeActive))
            ->orderBy('start_date')
            ->get(['id', 'organization_id', 'academic_year_id', 'start_date', 'end_date']);

        foreach ($rows as $row) {
            $periods[] = [
                'id' => (string) $row->id,
                'organization_id' => (string) $row->organization_id,
                'academic_year_id' => (string) $row->academic_year_id,
                'start' => substr((string) $row->start_date, 0, 10),
                'end' => substr((string) $row->end_date, 0, 10),
            ];
        }

        return $periods;
    }

    /**
     * Versi PHP dari on(), untuk memeriksa banyak tanggal sekaligus.
     *
     * @param  list<Period>  $periods  dari periods()
     */
    public static function appliesOn(array $periods, string $organizationId, string $yearId, ?string $periodId, string $date): bool
    {
        foreach ($periods as $period) {
            if ($period['organization_id'] === $organizationId && $period['academic_year_id'] === $yearId
                && $date >= $period['start'] && $date <= $period['end']) {
                return $period['id'] === $periodId;
            }
        }

        return $periodId === null;
    }

    /**
     * Ada tanggal pada hari $day di [$start, $end] ketika kedua baris sama-sama berlaku.
     *
     * @param  list<Period>  $periods
     * @param  array{organization_id: string, academic_year_id: string, schedule_period_id: string|null}  $a
     * @param  array{organization_id: string, academic_year_id: string, schedule_period_id: string|null}  $b
     */
    public static function meet(array $periods, array $a, array $b, int $day, string $start, string $end): bool
    {
        if ($a['schedule_period_id'] === null && $b['schedule_period_id'] === null && $periods === []) {
            return true;
        }

        $date = CarbonImmutable::parse($start);

        while ($date->dayOfWeekIso !== $day) {
            $date = $date->addDay();
        }

        for (; $date->toDateString() <= $end; $date = $date->addWeek()) {
            $value = $date->toDateString();

            if (self::appliesOn($periods, $a['organization_id'], $a['academic_year_id'], $a['schedule_period_id'], $value)
                && self::appliesOn($periods, $b['organization_id'], $b['academic_year_id'], $b['schedule_period_id'], $value)) {
                return true;
            }
        }

        return false;
    }
}
