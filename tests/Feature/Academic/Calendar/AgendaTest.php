<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Calendar\AgendaQuery;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Agenda kalender akademik (PRD-002 §24 AC-11a/11b, OD-AC-35 s.d. 37).
 *
 * Hari ini 8 Des 2026; tahun ajaran 2026/2027 (1 Jul 2026 – 30 Jun 2027) di Kalender Yayasan.
 * Operator Akademik SMP Unit 3 (`operator.smp`) hanya berwenang di SMP Unit 3.
 */

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-12-08 08:00:00', new DateTimeZone('Asia/Jakarta')));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS')->id;
    $this->mda = CoreFixtures::node($this->tenant, 'U3-MDA')->id;
    $this->calendar = (string) DB::table('ac_academic_calendars')->where('tenant_id', $this->tenant->id)->value('id');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function agdIsian(array $overrides = []): array
{
    return array_merge([
        'title' => 'Penilaian Akhir Semester (PAS)',
        'category' => 'UJIAN',
        'start_date' => '2026-12-08',
        'end_date' => '2026-12-11',
        'description' => 'Jadwal per kelas menyusul.',
        'scope' => 'some',
        'organization_ids' => [],
    ], $overrides);
}

/**
 * Judul agenda yang tampil di halaman Agenda (bulan Desember 2026).
 *
 * @param  array<string, string>  $query
 * @return list<string>
 */
function agdTitles(mixed $test, mixed $user, array $query = []): array
{
    $titles = [];

    $test->actingAs($user)
        ->get(route('academic.agenda.index', ['bulan' => '2026-12', ...$query]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$titles) {
            $titles = array_column($page->toArray()['props']['events'], 'title');
        });

    return $titles;
}

test('Admin Yayasan menambah agenda seluruh kalender; tampil di semua lembaga pemakai kalender, tercatat di audit', function () {
    $this->actingAs($this->admin)
        ->post(route('academic.agenda.store'), agdIsian(['scope' => 'all', 'calendar_id' => $this->calendar, 'show_to_guardians' => '1']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $event = DB::table('ac_agenda_events')->sole();
    expect((bool) $event->all_organizations)->toBeTrue()
        ->and((bool) $event->show_to_guardians)->toBeTrue()
        ->and(agdTitles($this, $this->admin, ['lembaga' => $this->mts]))->toBe(['Penilaian Akhir Semester (PAS)'])
        ->and(DB::table('audit_logs')->where('action', 'academic.agenda_added')->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('academic.agenda.index', ['bulan' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('academic/agenda')
            ->where('events.0.can_edit', true)
            ->where('events.0.category_label', 'Ujian')
            ->where('semester.label', 'Semester Ganjil 2026/2027')
            ->has('semester.events', 1)
            ->where('managesAll', true),
        );
});

test('Operator Akademik hanya bisa mengatur agenda lembaganya sendiri', function () {
    // Lembaganya sendiri: boleh.
    $this->actingAs($this->operator)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->smp]]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    // Seluruh kalender: ditolak.
    $this->actingAs($this->operator)
        ->post(route('academic.agenda.store'), agdIsian(['scope' => 'all', 'calendar_id' => $this->calendar]))
        ->assertSessionHasErrors(['organization_ids' => 'Agenda untuk seluruh lembaga hanya bisa dibuat Admin Yayasan. Pilih lembaga Anda.']);

    // Lembaga lain: ditolak.
    $this->actingAs($this->operator)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->smp, $this->mts]]))
        ->assertSessionHasErrors('organization_ids');

    expect(DB::table('ac_agenda_events')->count())->toBe(1);

    // Agenda seluruh kalender buatan Admin: terlihat Operator, tetapi tidak bisa diubah/dihapus.
    $this->actingAs($this->admin)
        ->post(route('academic.agenda.store'), agdIsian(['title' => 'Batas input nilai', 'category' => 'BATAS_WAKTU', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'scope' => 'all', 'calendar_id' => $this->calendar]))
        ->assertSessionHasNoErrors();
    $adminEvent = DB::table('ac_agenda_events')->where('title', 'Batas input nilai')->sole();

    $this->actingAs($this->operator)
        ->get(route('academic.agenda.index', ['bulan' => '2026-12']))
        ->assertInertia(function (Assert $page) {
            $events = collect($page->toArray()['props']['events'])->keyBy('title');

            expect($events['Penilaian Akhir Semester (PAS)']['can_edit'])->toBeTrue()
                ->and($events['Batas input nilai']['can_edit'])->toBeFalse()
                ->and($page->toArray()['props']['managesAll'])->toBeFalse();
        });

    $this->actingAs($this->operator)
        ->delete(route('academic.agenda.destroy', ['event' => $adminEvent->id]))
        ->assertSessionHasErrors(['form' => 'Agenda untuk seluruh lembaga hanya bisa diubah Admin Yayasan.']);

    // Ubah agenda lembaganya sendiri: boleh.
    $own = DB::table('ac_agenda_events')->where('title', 'Penilaian Akhir Semester (PAS)')->sole();
    $this->actingAs($this->operator)
        ->patch(route('academic.agenda.update', ['event' => $own->id]), agdIsian(['title' => 'PAS Ganjil', 'organization_ids' => [$this->smp]]))
        ->assertSessionHasNoErrors();
    expect(DB::table('ac_agenda_events')->where('id', $own->id)->value('title'))->toBe('PAS Ganjil');

    $this->actingAs($this->operator)
        ->delete(route('academic.agenda.destroy', ['event' => $own->id]))
        ->assertSessionHasNoErrors();
    expect(DB::table('ac_agenda_events')->where('id', $own->id)->exists())->toBeFalse();
});

test('aturan tanggal: maks. 31 hari dan di dalam satu tahun ajaran', function () {
    $this->actingAs($this->admin)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->smp], 'start_date' => '2026-12-01', 'end_date' => '2027-01-05']))
        ->assertSessionHasErrors(['end_date' => 'Agenda paling lama 31 hari.']);

    $this->actingAs($this->admin)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->smp], 'start_date' => '2027-06-28', 'end_date' => '2027-07-02']))
        ->assertSessionHasErrors('start_date');

    $this->actingAs($this->admin)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->smp], 'start_date' => '2026-12-11', 'end_date' => '2026-12-08']))
        ->assertSessionHasErrors(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);

    expect(DB::table('ac_agenda_events')->count())->toBe(0);
});

test('Koordinator MDA hanya melihat agenda yang berlaku untuk MDA', function () {
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'PAS SMP', 'organization_ids' => [$this->smp]]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'Ujian praktik MDA', 'category' => 'PRAKTIK', 'organization_ids' => [$this->mda]]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'Rapat wali', 'category' => 'KEGIATAN', 'scope' => 'all', 'calendar_id' => $this->calendar]))->assertSessionHasNoErrors();

    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);

    expect(agdTitles($this, $koordinator))->toEqualCanonicalizing(['Ujian praktik MDA', 'Rapat wali']);

    $this->actingAs($koordinator)
        ->get(route('academic.agenda.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($koordinator)
        ->post(route('academic.agenda.store'), agdIsian(['organization_ids' => [$this->mda]]))
        ->assertForbidden();
});

// ── Tampil di tempat lain (AC-11b) ───────────────────────────────────────────

test('Dashboard akademik menampilkan agenda 14 hari ke depan; portal orang tua hanya agenda bertanda', function () {
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'PAS', 'organization_ids' => [$this->smp], 'show_to_guardians' => '1']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'Batas input nilai', 'category' => 'BATAS_WAKTU', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'organization_ids' => [$this->smp]]))->assertSessionHasNoErrors();
    // Di luar 14 hari: tidak tampil di dashboard.
    $this->actingAs($this->admin)->post(route('academic.agenda.store'), agdIsian(['title' => 'Pembagian rapor', 'category' => 'RAPOR', 'start_date' => '2026-12-23', 'end_date' => '2026-12-23', 'organization_ids' => [$this->smp], 'show_to_guardians' => '1']))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->get(route('academic.dashboard', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('agenda', 2)
            ->where('agenda.0.title', 'PAS')
            ->where('agenda.1.title', 'Batas input nilai'),
        );

    $query = app(AgendaQuery::class);
    $forGuardians = $query->upcoming($this->tenant->id, [$this->smp], '2026-12-08', 30, 10, guardiansOnly: true);

    expect(array_column($forGuardians, 'title'))->toBe(['PAS', 'Pembagian rapor'])
        ->and($query->upcoming($this->tenant->id, [$this->mts], '2026-12-08', 30, 10))->toBe([]);
});
