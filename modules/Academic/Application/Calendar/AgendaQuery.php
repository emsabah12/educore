<?php

namespace Modules\Academic\Application\Calendar;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Calendar\AgendaCategory;

/**
 * Membaca agenda kalender akademik (PRD-002 §24) untuk sekumpulan lembaga dan rentang tanggal.
 * Dipakai halaman Agenda akademik (AC-11a), Dashboard akademik, Kelas saya, dan portal orang tua (AC-11b).
 *
 * Agenda berlaku untuk lembaga L bila: agenda seluruh kalender dan L memakai kalender itu, atau L
 * tercantum di daftar lembaga agenda.
 *
 * @phpstan-type AgendaView array{id: string, title: string, category: string, category_label: string, start: string, end: string, description: string|null, all_organizations: bool, calendar: string, organizations: list<array{id: string, name: string}>, show_to_guardians: bool}
 */
final class AgendaQuery
{
    public function __construct(
        private readonly AcademicCalendarResolver $calendars,
    ) {}

    /**
     * Kalender yang dipakai tiap lembaga (lembaga tanpa kalender dilewati).
     *
     * @param  list<string>  $organizationIds
     * @return array<string, string> id lembaga => id kalender
     */
    public function calendarsOf(string $tenantId, array $organizationIds): array
    {
        $map = [];

        foreach ($organizationIds as $organizationId) {
            $calendar = $this->calendars->calendarFor($tenantId, $organizationId);

            if ($calendar !== null) {
                $map[$organizationId] = (string) $calendar->id;
            }
        }

        return $map;
    }

    /**
     * Agenda yang beririsan dengan [$start, $end] dan berlaku untuk salah satu lembaga, urut tanggal mulai.
     *
     * @param  list<string>  $organizationIds
     * @return list<AgendaView>
     */
    public function between(string $tenantId, array $organizationIds, string $start, string $end, bool $guardiansOnly = false): array
    {
        if ($organizationIds === []) {
            return [];
        }

        $calendarIds = array_values(array_unique($this->calendarsOf($tenantId, $organizationIds)));

        $events = DB::table('ac_agenda_events as a')
            ->join('ac_academic_calendars as c', 'c.id', '=', 'a.calendar_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.start_date', '<=', $end)
            ->where('a.end_date', '>=', $start)
            ->when($guardiansOnly, fn ($query) => $query->where('a.show_to_guardians', true))
            ->where(function ($query) use ($calendarIds, $organizationIds): void {
                $query->where(fn ($inner) => $inner->where('a.all_organizations', true)->whereIn('a.calendar_id', $calendarIds))
                    ->orWhereExists(fn ($exists) => $exists->from('ac_agenda_event_organizations as ao')
                        ->whereColumn('ao.agenda_event_id', 'a.id')
                        ->whereIn('ao.organization_id', $organizationIds));
            })
            ->orderBy('a.start_date')
            ->orderBy('a.end_date')
            ->orderBy('a.title')
            ->get(['a.*', 'c.name as calendar']);

        if ($events->isEmpty()) {
            return [];
        }

        $organizations = DB::table('ac_agenda_event_organizations as ao')
            ->join('organizations as o', 'o.id', '=', 'ao.organization_id')
            ->whereIn('ao.agenda_event_id', $events->pluck('id')->all())
            ->orderBy('o.name')
            ->get(['ao.agenda_event_id', 'o.id', 'o.name'])
            ->groupBy('agenda_event_id');

        $views = [];

        foreach ($events as $event) {
            $category = AgendaCategory::tryFrom((string) $event->category) ?? AgendaCategory::Other;
            $views[] = [
                'id' => (string) $event->id,
                'title' => (string) $event->title,
                'category' => $category->value,
                'category_label' => $category->label(),
                'start' => (string) $event->start_date,
                'end' => (string) $event->end_date,
                'description' => $event->description === null ? null : (string) $event->description,
                'all_organizations' => (bool) $event->all_organizations,
                'calendar' => (string) $event->calendar,
                'organizations' => array_values(array_map(
                    fn ($row): array => ['id' => (string) $row->id, 'name' => (string) $row->name],
                    ($organizations[(string) $event->id] ?? collect())->all(),
                )),
                'show_to_guardians' => (bool) $event->show_to_guardians,
            ];
        }

        return $views;
    }

    /**
     * Agenda yang masih berjalan atau dimulai dalam $days hari ke depan (hari ini termasuk), maks. $limit.
     *
     * @param  list<string>  $organizationIds
     * @return list<AgendaView>
     */
    public function upcoming(string $tenantId, array $organizationIds, string $today, int $days, int $limit, bool $guardiansOnly = false): array
    {
        $end = CarbonImmutable::parse($today)->addDays($days)->toDateString();

        return array_slice($this->between($tenantId, $organizationIds, $today, $end, $guardiansOnly), 0, $limit);
    }

    /**
     * Hari libur kalender-kalender itu yang beririsan dengan rentang (untuk ditampilkan abu-abu).
     *
     * @param  list<string>  $calendarIds
     * @return list<array{name: string, start: string, end: string}>
     */
    public function holidays(string $tenantId, array $calendarIds, string $start, string $end): array
    {
        if ($calendarIds === []) {
            return [];
        }

        $rows = DB::table('ac_holidays as h')
            ->join('ac_academic_years as y', 'y.id', '=', 'h.academic_year_id')
            ->where('h.tenant_id', $tenantId)
            ->whereIn('y.calendar_id', $calendarIds)
            ->where('h.start_date', '<=', $end)
            ->where('h.end_date', '>=', $start)
            ->orderBy('h.start_date')
            ->get(['h.name', 'h.start_date', 'h.end_date'])
            ->map(fn ($row): array => ['name' => (string) $row->name, 'start' => (string) $row->start_date, 'end' => (string) $row->end_date])
            ->unique(fn (array $row): string => $row['name'].$row['start'].$row['end'])
            ->all();

        return array_values($rows);
    }
}
