<?php

namespace Modules\Academic\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Calendar\AgendaData;
use Modules\Academic\Application\Calendar\AgendaQuery;
use Modules\Academic\Application\Calendar\ManageAgenda;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Academic\Domain\Calendar\AgendaCategory;
use Modules\Academic\Domain\Calendar\Exceptions\CalendarException;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;

/**
 * Agenda akademik (PRD-002 §24 AC-11a): tampilan bulan + daftar agenda semester untuk lembaga yang
 * terlihat (izin lihat siswa); tambah/ubah/hapus bagi pemilik izin kelola agenda (Admin Yayasan,
 * Operator Akademik). Semua aturan dicek ulang di ManageAgenda.
 */
final class AgendaController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request, StudentVisibility $visibility, AgendaQuery $query, ManageAgenda $agenda): Response
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        $tenantId = $this->tenantContext->require()->tenantId;
        $organizations = $this->organizations($visibility);
        $chosen = $request->query('lembaga');
        $chosen = is_string($chosen) && in_array($chosen, array_column($organizations, 'id'), true) ? $chosen : null;
        $counted = $chosen === null ? array_column($organizations, 'id') : [$chosen];

        $today = BusinessClock::today();
        $month = $this->month($request->query('bulan'), $today);
        $start = $month->startOfMonth()->toDateString();
        $end = $month->endOfMonth()->toDateString();

        $calendarIds = array_values(array_unique($query->calendarsOf($tenantId, $counted)));
        $semester = $this->semester($tenantId, $calendarIds, $today->toDateString());
        $events = $query->between($tenantId, $counted, $start, $end);
        $semesterEvents = $semester === null ? [] : $query->between($tenantId, $counted, $semester['start'], $semester['end']);

        $manageable = array_values(array_filter(
            $organizations,
            fn (array $organization): bool => $this->authorization->allows(AcademicAccess::AGENDA_MANAGE, $organization['id']),
        ));
        $managesAll = $agenda->managesAll();
        $withEdit = fn (array $event): array => [
            ...$event,
            'can_edit' => $agenda->canEdit($event['all_organizations'], array_column($event['organizations'], 'id')),
        ];

        return Inertia::render('academic/agenda', [
            'filters' => ['lembaga' => $chosen, 'bulan' => $month->format('Y-m')],
            'today' => $today->toDateString(),
            'options' => [
                'organizations' => array_map(fn (array $o): array => ['value' => $o['id'], 'label' => $o['name']], $organizations),
                'manageableOrganizations' => array_map(fn (array $o): array => ['value' => $o['id'], 'label' => $o['name']], $manageable),
                'calendars' => $managesAll
                    ? DB::table('ac_academic_calendars')->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name'])
                        ->map(fn ($row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])->all()
                    : [],
                'categories' => AgendaCategory::options(),
            ],
            'events' => array_map($withEdit, $events),
            'semester' => $semester === null ? null : [...$semester, 'events' => array_map($withEdit, $semesterEvents)],
            'holidays' => $query->holidays($tenantId, $calendarIds, $start, $end),
            'weeklyOff' => count($calendarIds) === 1 ? $this->weeklyOff($calendarIds[0]) : [],
            'canManage' => $manageable !== [] || $managesAll,
            'managesAll' => $managesAll,
            'limits' => ['title' => ManageAgenda::TITLE_MAX, 'description' => ManageAgenda::DESCRIPTION_MAX, 'days' => ManageAgenda::MAX_DAYS],
        ]);
    }

    public function store(Request $request, ManageAgenda $agenda): RedirectResponse
    {
        Gate::authorize(AcademicAccess::AGENDA_MANAGE);
        $context = $this->tenantContext->require();
        $data = $this->input($request);

        $this->attempt(fn () => $agenda->add($context->tenantId, $data, $context->membershipId));

        return $this->done("Agenda {$data->title} ditambahkan.");
    }

    public function update(Request $request, string $event, ManageAgenda $agenda): RedirectResponse
    {
        Gate::authorize(AcademicAccess::AGENDA_MANAGE);
        $data = $this->input($request);

        $this->attempt(fn () => $agenda->update($this->tenantContext->require()->tenantId, $event, $data));

        return $this->done('Agenda disimpan.');
    }

    public function destroy(string $event, ManageAgenda $agenda): RedirectResponse
    {
        Gate::authorize(AcademicAccess::AGENDA_MANAGE);

        $title = $this->attempt(fn (): string => $agenda->remove($this->tenantContext->require()->tenantId, $event));

        return $this->done("Agenda {$title} dihapus.");
    }

    private function input(Request $request): AgendaData
    {
        $request->validate([
            'title' => ['required', 'string', 'max:'.ManageAgenda::TITLE_MAX],
            'category' => ['required', 'string'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:'.ManageAgenda::DESCRIPTION_MAX],
            'scope' => ['required', 'in:all,some'],
            'calendar_id' => ['nullable', 'uuid'],
            'organization_ids' => ['nullable', 'array', 'max:'.ManageAgenda::MAX_ORGANIZATIONS],
            'organization_ids.*' => ['uuid'],
        ], [], [
            'title' => 'judul', 'category' => 'jenis', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai',
            'description' => 'keterangan', 'organization_ids' => 'lembaga',
        ]);

        /** @var list<string> $organizationIds */
        $organizationIds = array_values(array_map('strval', (array) $request->input('organization_ids', [])));
        $all = $request->string('scope')->value() === 'all';

        return new AgendaData(
            title: $request->string('title')->value(),
            category: $request->string('category')->value(),
            startDate: $request->string('start_date')->value(),
            endDate: $request->string('end_date')->value(),
            description: $request->filled('description') ? $request->string('description')->value() : null,
            allOrganizations: $all,
            calendarId: $all && $request->filled('calendar_id') ? $request->string('calendar_id')->value() : null,
            organizationIds: $all ? [] : $organizationIds,
            showToGuardians: $request->boolean('show_to_guardians'),
        );
    }

    /**
     * Lembaga aktif yang terlihat dengan izin lihat siswa, urut nama.
     *
     * @return list<array{id: string, name: string}>
     */
    private function organizations(StudentVisibility $visibility): array
    {
        $query = Organization::query()
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name');
        $nodeIds = $visibility->nodeIds(AcademicAccess::STUDENTS_VIEW);

        if ($nodeIds !== null) {
            $query->whereIn('id', $nodeIds);
        }

        $list = [];

        foreach ($query->get() as $organization) {
            $list[] = ['id' => (string) $organization->id, 'name' => (string) $organization->name];
        }

        return $list;
    }

    private function month(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m', $value) ?? $today->startOfMonth();
        }

        return $today->startOfMonth();
    }

    /**
     * Semester berjalan kalender-kalender itu (yang sudah mulai paling akhir per tahun ajaran berjalan),
     * digabung bila kalendernya lebih dari satu.
     *
     * @param  list<string>  $calendarIds
     * @return array{label: string, start: string, end: string}|null
     */
    private function semester(string $tenantId, array $calendarIds, string $today): ?array
    {
        if ($calendarIds === []) {
            return null;
        }

        $terms = DB::table('ac_terms as t')
            ->join('ac_academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->where('t.tenant_id', $tenantId)
            ->whereIn('y.calendar_id', $calendarIds)
            ->where('y.is_current', true)
            ->where('t.start_date', '<=', $today)
            ->orderByDesc('t.start_date')
            ->get(['y.calendar_id', 't.name', 't.start_date', 't.end_date', 'y.name as year'])
            ->unique('calendar_id')
            ->values();

        if ($terms->isEmpty()) {
            return null;
        }

        $names = $terms->map(fn ($term): string => "{$term->name} {$term->year}")->unique()->values();

        return [
            'label' => $names->count() === 1 ? (string) $names->first() : 'semester berjalan',
            'start' => (string) $terms->min('start_date'),
            'end' => (string) $terms->max('end_date'),
        ];
    }

    /**
     * @return list<int> hari libur mingguan kalender (1 = Senin … 7 = Ahad)
     */
    private function weeklyOff(string $calendarId): array
    {
        $raw = DB::table('ac_academic_calendars')->where('id', $calendarId)->value('weekly_off_days');
        $days = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($days) ? array_values(array_map('intval', array_filter($days, 'is_numeric'))) : [];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (CalendarException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
