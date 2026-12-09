<?php

namespace Modules\Academic\Application\Calendar;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Domain\Calendar\AgendaCategory;
use Modules\Academic\Domain\Calendar\Exceptions\CalendarException;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\OrganizationType;
use stdClass;

/**
 * Tambah, ubah, hapus agenda kalender akademik (PRD-002 §24, OD-AC-35/36).
 *
 * - Agenda **seluruh lembaga pemakai kalender** hanya oleh pemegang izin kelola agenda tingkat Yayasan
 *   (Admin Yayasan). Agenda **lembaga tertentu**: semua lembaganya harus di cakupan izin pengguna
 *   (Operator Akademik hanya lembaganya) dan memakai kalender yang sama.
 * - Rentang maks. 31 hari dan di dalam satu tahun ajaran kalender itu.
 * - Ubah/hapus mengikuti aturan yang sama terhadap agenda **lama** dan isian **baru**.
 */
final class ManageAgenda
{
    public const TITLE_MAX = 100;

    public const DESCRIPTION_MAX = 300;

    public const MAX_DAYS = 31;

    public const MAX_ORGANIZATIONS = 50;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AcademicCalendarResolver $calendars,
        private readonly AuditLogger $audit,
    ) {}

    /** Pengguna boleh membuat/mengubah agenda seluruh kalender (izin tingkat Yayasan). */
    public function managesAll(): bool
    {
        return $this->authorization->inspectTarget(AcademicAccess::AGENDA_MANAGE, null, null)->allowed();
    }

    /**
     * Boleh mengubah/menghapus agenda ini: seluruh kalender → izin tingkat Yayasan; lembaga tertentu → semua lembaganya di cakupan.
     *
     * @param  list<string>  $organizationIds
     */
    public function canEdit(bool $allOrganizations, array $organizationIds): bool
    {
        if ($allOrganizations) {
            return $this->managesAll();
        }

        if ($organizationIds === []) {
            return $this->managesAll();
        }

        foreach ($organizationIds as $organizationId) {
            if (! $this->authorization->allows(AcademicAccess::AGENDA_MANAGE, $organizationId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @throws CalendarException
     */
    public function add(string $tenantId, AgendaData $data, ?string $membershipId): string
    {
        $checked = $this->check($tenantId, $data);

        return DB::transaction(function () use ($tenantId, $checked, $membershipId): string {
            $id = (string) Str::uuid7();

            DB::table('ac_agenda_events')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                ...$this->columns($checked),
                'created_by_membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->syncOrganizations($tenantId, $id, $checked['organizations']);

            $this->audit->record(AcademicAuditAction::AGENDA_ADDED, AcademicAuditAction::SUBJECT_AGENDA, $id, $this->snapshot($checked), tenantId: $tenantId);

            return $id;
        });
    }

    /**
     * @throws CalendarException
     */
    public function update(string $tenantId, string $eventId, AgendaData $data): void
    {
        DB::transaction(function () use ($tenantId, $eventId, $data): void {
            [$event, $organizationIds] = $this->lockEditable($tenantId, $eventId);
            $checked = $this->check($tenantId, $data);

            DB::table('ac_agenda_events')->where('id', $event->id)->update([...$this->columns($checked), 'updated_at' => now()]);
            DB::table('ac_agenda_event_organizations')->where('agenda_event_id', $event->id)->delete();
            $this->syncOrganizations($tenantId, (string) $event->id, $checked['organizations']);

            $this->audit->record(AcademicAuditAction::AGENDA_UPDATED, AcademicAuditAction::SUBJECT_AGENDA, (string) $event->id, [
                ...$this->snapshot($checked),
                'lembaga_sebelumnya' => count($organizationIds),
            ], tenantId: $tenantId);
        });
    }

    /**
     * @return string judul agenda yang dihapus
     *
     * @throws CalendarException
     */
    public function remove(string $tenantId, string $eventId): string
    {
        return DB::transaction(function () use ($tenantId, $eventId): string {
            [$event] = $this->lockEditable($tenantId, $eventId);

            DB::table('ac_agenda_events')->where('id', $event->id)->delete();

            $this->audit->record(AcademicAuditAction::AGENDA_REMOVED, AcademicAuditAction::SUBJECT_AGENDA, (string) $event->id, [
                'judul' => (string) $event->title,
                'mulai' => (string) $event->start_date,
                'selesai' => (string) $event->end_date,
            ], tenantId: $tenantId);

            return (string) $event->title;
        });
    }

    /**
     * @return array{0: stdClass, 1: list<string>}
     *
     * @throws CalendarException
     */
    private function lockEditable(string $tenantId, string $eventId): array
    {
        $event = DB::table('ac_agenda_events')->where('tenant_id', $tenantId)->where('id', $eventId)->lockForUpdate()->first();

        if ($event === null) {
            throw new CalendarException('Agenda tidak ditemukan.');
        }

        $organizationIds = DB::table('ac_agenda_event_organizations')
            ->where('agenda_event_id', $event->id)
            ->pluck('organization_id')
            ->map(fn ($id): string => (string) $id)
            ->all();
        $organizationIds = array_values($organizationIds);

        if (! $this->canEdit((bool) $event->all_organizations, $organizationIds)) {
            throw new CalendarException($event->all_organizations
                ? 'Agenda untuk seluruh lembaga hanya bisa diubah Admin Yayasan.'
                : 'Agenda ini juga berlaku untuk lembaga di luar wewenang Anda, jadi tidak bisa diubah dari sini.');
        }

        return [$event, $organizationIds];
    }

    /**
     * @return array{title: string, category: AgendaCategory, start: string, end: string, description: string|null, all: bool, calendar_id: string, calendar: string, year_id: string, organizations: list<array{id: string, name: string}>, guardians: bool}
     *
     * @throws CalendarException
     */
    private function check(string $tenantId, AgendaData $data): array
    {
        $title = trim($data->title);

        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            throw new CalendarException('Judul agenda wajib diisi, maksimal '.self::TITLE_MAX.' karakter.', 'title');
        }

        $category = AgendaCategory::tryFrom($data->category) ?? throw new CalendarException('Pilih jenis agenda.', 'category');
        $start = $this->date($data->startDate, 'start_date');
        $end = $this->date($data->endDate, 'end_date');

        if ($end < $start) {
            throw new CalendarException('Tanggal selesai tidak boleh sebelum tanggal mulai.', 'end_date');
        }

        if ($start->diffInDays($end) + 1 > self::MAX_DAYS) {
            throw new CalendarException('Agenda paling lama '.self::MAX_DAYS.' hari.', 'end_date');
        }

        $description = $data->description === null ? null : trim($data->description);
        $description = $description === '' ? null : $description;

        if ($description !== null && mb_strlen($description) > self::DESCRIPTION_MAX) {
            throw new CalendarException('Keterangan maksimal '.self::DESCRIPTION_MAX.' karakter.', 'description');
        }

        [$calendarId, $organizations] = $data->allOrganizations
            ? $this->wholeCalendar($tenantId, $data->calendarId)
            : $this->someOrganizations($tenantId, $data->organizationIds);

        $calendar = DB::table('ac_academic_calendars')->where('id', $calendarId)->value('name');
        $year = DB::table('ac_academic_years')
            ->where('tenant_id', $tenantId)
            ->where('calendar_id', $calendarId)
            ->where('start_date', '<=', $start->toDateString())
            ->where('end_date', '>=', $end->toDateString())
            ->first(['id']);

        if ($year === null) {
            throw new CalendarException("Tanggal agenda harus berada di dalam satu tahun ajaran {$calendar}. Tambahkan tahun ajarannya dulu di Pengaturan akademik.", 'start_date');
        }

        return [
            'title' => $title,
            'category' => $category,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'description' => $description,
            'all' => $data->allOrganizations,
            'calendar_id' => $calendarId,
            'calendar' => (string) $calendar,
            'year_id' => (string) $year->id,
            'organizations' => $organizations,
            'guardians' => $data->showToGuardians,
        ];
    }

    /**
     * @return array{0: string, 1: list<array{id: string, name: string}>}
     *
     * @throws CalendarException
     */
    private function wholeCalendar(string $tenantId, ?string $calendarId): array
    {
        if (! $this->managesAll()) {
            throw new CalendarException('Agenda untuk seluruh lembaga hanya bisa dibuat Admin Yayasan. Pilih lembaga Anda.', 'organization_ids');
        }

        $exists = $calendarId !== null && DB::table('ac_academic_calendars')->where('tenant_id', $tenantId)->where('id', $calendarId)->exists();

        if (! $exists) {
            throw new CalendarException('Pilih kalender akademik.', 'calendar_id');
        }

        return [(string) $calendarId, []];
    }

    /**
     * @param  list<string>  $organizationIds
     * @return array{0: string, 1: list<array{id: string, name: string}>}
     *
     * @throws CalendarException
     */
    private function someOrganizations(string $tenantId, array $organizationIds): array
    {
        $organizationIds = array_values(array_unique($organizationIds));

        if ($organizationIds === []) {
            throw new CalendarException('Pilih minimal satu lembaga.', 'organization_ids');
        }

        if (count($organizationIds) > self::MAX_ORGANIZATIONS) {
            throw new CalendarException('Paling banyak '.self::MAX_ORGANIZATIONS.' lembaga per agenda.', 'organization_ids');
        }

        $rows = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('type', OrganizationType::Lembaga->value)
            ->whereIn('id', $organizationIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($rows->count() !== count($organizationIds)) {
            throw new CalendarException('Ada lembaga yang tidak ditemukan.', 'organization_ids');
        }

        $calendarIds = [];
        $organizations = [];

        foreach ($rows as $row) {
            $id = (string) $row->id;

            if (! $this->authorization->allows(AcademicAccess::AGENDA_MANAGE, $id)) {
                throw new CalendarException("Anda tidak berwenang mengatur agenda {$row->name}.", 'organization_ids');
            }

            $calendar = $this->calendars->calendarFor($tenantId, $id);

            if ($calendar === null) {
                throw new CalendarException("{$row->name} belum memakai kalender akademik.", 'organization_ids');
            }

            $calendarIds[$calendar->id] = true;
            $organizations[] = ['id' => $id, 'name' => (string) $row->name];
        }

        if (count($calendarIds) > 1) {
            throw new CalendarException('Lembaga yang dipilih memakai kalender akademik berbeda. Buat agenda terpisah untuk tiap kalender.', 'organization_ids');
        }

        return [(string) array_key_first($calendarIds), $organizations];
    }

    /**
     * @throws CalendarException
     */
    private function date(string $value, string $field): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === null || $date->format('Y-m-d') !== $value) {
            throw new CalendarException('Tanggal tidak sah.', $field);
        }

        return $date;
    }

    /**
     * @param  array{title: string, category: AgendaCategory, start: string, end: string, description: string|null, all: bool, calendar_id: string, year_id: string, guardians: bool}  $checked
     * @return array<string, mixed>
     */
    private function columns(array $checked): array
    {
        return [
            'calendar_id' => $checked['calendar_id'],
            'academic_year_id' => $checked['year_id'],
            'title' => $checked['title'],
            'category' => $checked['category']->value,
            'start_date' => $checked['start'],
            'end_date' => $checked['end'],
            'description' => $checked['description'],
            'all_organizations' => $checked['all'],
            'show_to_guardians' => $checked['guardians'],
        ];
    }

    /**
     * @param  list<array{id: string, name: string}>  $organizations
     */
    private function syncOrganizations(string $tenantId, string $eventId, array $organizations): void
    {
        foreach ($organizations as $organization) {
            DB::table('ac_agenda_event_organizations')->insert([
                'tenant_id' => $tenantId,
                'agenda_event_id' => $eventId,
                'organization_id' => $organization['id'],
            ]);
        }
    }

    /**
     * Isi audit tanpa keterangan (bisa memuat informasi internal).
     *
     * @param  array{title: string, category: AgendaCategory, start: string, end: string, all: bool, calendar: string, organizations: list<array{id: string, name: string}>, guardians: bool}  $checked
     * @return array<string, mixed>
     */
    private function snapshot(array $checked): array
    {
        return [
            'judul' => $checked['title'],
            'jenis' => $checked['category']->label(),
            'mulai' => $checked['start'],
            'selesai' => $checked['end'],
            'kalender' => $checked['calendar'],
            'lembaga' => $checked['all'] ? 'semua lembaga pemakai kalender' : implode(', ', array_column($checked['organizations'], 'name')),
            'tampil_ke_orang_tua' => $checked['guardians'],
        ];
    }
}
