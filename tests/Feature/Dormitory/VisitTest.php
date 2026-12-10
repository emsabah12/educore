<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Attendance\AttendanceKind;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Visit\Visit;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kunjungan wali santri (PRD-010 DM-10, OD-DA-09 s.d. OD-DA-12).
 *
 * Selasa 1 Des 2026 09.00. Susunan sama dengan PermitTest: A-101 (Ahmad, Budi, pengawas Ustadz Hasan; wali kamar akun
 * `guru`), A-102 (Eko); Fajar santri tanpa kamar. Pengurus (Pengurus Asrama) dan Kepala (Kepala Asrama) di PONPES-U1.
 * Orang tua/wali: Salim Hidayat (Ayah Ahmad & Fajar, berakun) dan Aminah (Ibu Ahmad).
 */

beforeEach(function () {
    dmwAt($this, '2026-12-01 09:00');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $ponpes = CoreFixtures::node($this->tenant, 'PONPES-U1');

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => $ponpes->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $this->room = [];

    foreach ([['A-101', 'SANTRI_PENGAWAS'], ['A-102', 'KHUSUS_SANTRI']] as [$code, $composition]) {
        $this->post(route('dormitory.rooms.store', ['building' => (string) DB::table('dm_buildings')->value('id')]), array_filter([
            'code' => $code, 'capacity_basis' => 'BED', 'composition' => $composition, 'supervisor_slots' => $composition === 'SANTRI_PENGAWAS' ? '1' : null,
        ]))->assertSessionHasNoErrors();
        $room = Room::query()->where('code', $code)->sole();
        $this->post(route('dormitory.resources.store', ['room' => $room->id]), ['kind' => 'bed', 'prefix' => 'B', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();
        $this->room[$code] = $room->id;
    }

    $this->member = [];

    foreach (['Ahmad', 'Budi', 'Eko', 'Fajar'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $this->member[$name] = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.membership_id');
    }

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = fn (string $name, ?string $membershipId) => app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membershipId, name: $name, gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $this->member['Hasan'] = $employee('Ustadz Hasan', null)->membership_id;
    $this->guru = DevAccounts::user('guru');
    $guruMembership = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->value('id');
    $employee('Wali', $guruMembership);

    foreach ([['Ahmad', 'A-101', 'PENGHUNI'], ['Budi', 'A-101', 'PENGHUNI'], ['Hasan', 'A-101', 'PENGAWAS'], ['Eko', 'A-102', 'PENGHUNI']] as [$name, $room, $category]) {
        $this->post(route('dormitory.placements.store', ['room' => $this->room[$room]]), [
            'membership_id' => $this->member[$name], 'category' => $category, 'mode' => 'langsung', 'date' => '2026-11-20',
        ])->assertSessionHasNoErrors();
    }

    $this->post(route('dormitory.supervisors.store', ['room' => $this->room['A-101']]), ['membership_id' => $guruMembership, 'date' => '2026-11-20'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $dorm->id]), ['name' => 'Subuh', 'open_from' => '04:00', 'open_until' => '05:30'])->assertSessionHasNoErrors();
    $this->subuh = (string) AttendanceKind::query()->value('id');

    foreach (['pengurus' => 'pengurus-asrama', 'kepala' => 'kepala-asrama'] as $key => $role) {
        $this->{$key} = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->{$key}, $this->tenant), $ponpes), $role);
    }

    // Orang tua/wali tercatat: Pak Salim (Ayah Ahmad & Fajar, punya akun portal), Bu Aminah (Ibu Ahmad).
    $this->salim = dmwGuardian($this, 'Salim Hidayat', ['Ahmad' => 'AYAH', 'Fajar' => 'AYAH'], primary: true);
    $this->aminah = dmwGuardian($this, 'Aminah', ['Ahmad' => 'IBU']);

    $this->flushSession();
});

function dmwAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

/**
 * Orang tua/wali berakun, ditautkan langsung ke siswa (pembuatan lewat form diuji di modul Akademik).
 *
 * @param  array<string, string>  $children  nama siswa => hubungan
 */
function dmwGuardian(mixed $test, string $name, array $children, bool $primary = false): User
{
    $user = User::factory()->create();
    DB::table('persons')->where('id', $user->person_id)->update(['name' => $name]);
    $membership = CoreFixtures::member($user, $test->tenant);

    foreach ($children as $child => $relation) {
        DB::table('ac_student_guardians')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $test->tenant->id,
            'student_id' => (string) DB::table('ac_students')->where('membership_id', $test->member[$child])->value('id'),
            'guardian_membership_id' => $membership->id,
            'relation' => $relation,
            'is_primary_contact' => $primary,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $user;
}

function dmwPlacement(string $membershipId): string
{
    return (string) Placement::query()->where('membership_id', $membershipId)->where('status', 'AKTIF')->value('id');
}

function dmwMembership(mixed $test, User $user): string
{
    return (string) Membership::query()->where('tenant_id', $test->tenant->id)->where('person_id', $user->person_id)->value('id');
}

/**
 * @param  array<string, string>  $data
 */
function dmwRecord(mixed $test, User $user, string $membershipId, array $data = []): mixed
{
    return $test->actingAs($user)->post(route('dormitory.visits.store'), array_merge([
        'placement_id' => dmwPlacement($membershipId), 'guardian_membership_id' => '', 'visitor_name' => 'Paman Rahmat',
        'visitor_relation' => 'KELUARGA', 'visitor_count' => '2', 'note' => 'Membawa titipan makanan',
    ], $data));
}

test('pengurus mencatat kunjungan dari data wali atau tamu lain; satu kunjungan berlangsung per santri; pulang', function () {
    // Aturan isian.
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'], ['visitor_name' => ' '])->assertSessionHasErrors(['visitor_name' => 'Tulis nama pengunjung (minimal 2 karakter).']);
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'], ['visitor_count' => '0'])->assertSessionHasErrors(['visitor_count' => 'Jumlah orang 1–20.']);
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'], ['visitor_relation' => 'TETANGGA'])->assertSessionHasErrors('visitor_relation');
    dmwRecord($this, $this->pengurus, $this->member['Hasan'])->assertSessionHasErrors(['placement_id' => 'Kunjungan hanya dicatat untuk santri, bukan pengawas.']);
    // Wali milik santri lain (Aminah bukan wali Eko).
    dmwRecord($this, $this->pengurus, $this->member['Eko'], ['guardian_membership_id' => dmwMembership($this, $this->aminah)])
        ->assertSessionHasErrors(['guardian_membership_id' => 'Orang tua/wali itu tidak tercatat untuk santri ini.']);

    // Pilih dari data wali: nama & hubungan dari data siswa, isian ketik diabaikan.
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'], ['guardian_membership_id' => dmwMembership($this, $this->aminah), 'visitor_name' => 'Nama lain'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $visit = Visit::query()->sole();
    expect($visit->visitor_name)->toBe('Aminah')
        ->and($visit->visitor_relation->value)->toBe('IBU')
        ->and($visit->visitor_count)->toBe(2)
        ->and($visit->outside_schedule)->toBeFalse()
        ->and($visit->arrived_at->toIso8601String())->toBe('2026-12-01T02:00:00+00:00');
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'])->assertSessionHasErrors(['form' => 'Santri ini sedang dikunjungi. Catat pulang kunjungan sebelumnya dulu.']);

    // Tamu lain diketik, 5 menit kemudian (urutan "sedang berkunjung" = jam datang; tanpa jeda jamnya
    // sama persis dan urutannya bisa berbeda di tiap mesin — penyebab CI gagal 2026-12-10).
    $this->travel(5)->minutes();
    dmwRecord($this, $this->pengurus, $this->member['Eko'])->assertSessionHasNoErrors();
    expect(Visit::query()->where('membership_id', $this->member['Eko'])->sole()->visitor_relation->value)->toBe('KELUARGA');

    // Calon santri: wali tercatat (kontak utama dulu) dan tanda sedang dikunjungi.
    $this->actingAs($this->pengurus)->getJson(route('dormitory.visits.candidates', ['q' => 'ahm']))
        ->assertOk()
        ->assertJsonPath('0.name', 'Ahmad')
        ->assertJsonPath('0.visiting', true)
        ->assertJsonPath('0.guardians.0.name', 'Salim Hidayat')
        ->assertJsonPath('0.guardians.0.relation_label', 'Ayah')
        ->assertJsonPath('0.guardians.1.name', 'Aminah')
        ->assertJsonMissingPath('0.guardians.0.phone');

    $this->actingAs($this->pengurus)->get(route('dormitory.visits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/visits')
            ->where('visits.total', 2)
            ->where('visits.data.0.name', 'Ahmad')
            ->where('visits.data.0.can_end', true)
            ->where('canRecord', true));

    // Kepala Asrama: boleh melihat (lihat penghuni) tetapi tidak mencatat.
    dmwRecord($this, $this->kepala, $this->member['Budi'])->assertForbidden();
    $this->actingAs($this->kepala)->post(route('dormitory.visits.end', ['visit' => $visit->id]))->assertForbidden();
    $this->actingAs($this->kepala)->get(route('dormitory.visits.index'))->assertInertia(fn (Assert $page) => $page->where('visits.data.0.can_end', false)->where('canRecord', false));

    dmwAt($this, '2026-12-01 10:30');
    $this->actingAs($this->pengurus)->post(route('dormitory.visits.end', ['visit' => $visit->id]))->assertSessionHasNoErrors();
    expect($visit->refresh()->left_at?->toIso8601String())->toBe('2026-12-01T03:30:00+00:00');
    $this->actingAs($this->pengurus)->post(route('dormitory.visits.end', ['visit' => $visit->id]))->assertSessionHasErrors(['form' => 'Kunjungan ini sudah dicatat pulang. Muat ulang halaman.']);
    $this->actingAs($this->pengurus)->get(route('dormitory.visits.index', ['tab' => 'riwayat']))->assertInertia(fn (Assert $page) => $page->where('visits.total', 1)->where('visits.data.0.visitor_name', 'Aminah'));

    // Audit tanpa nama pengunjung & catatan.
    $audit = DB::table('audit_logs')->where('action', 'like', 'dormitory.visit_%')->pluck('changes')->implode(' ');
    expect(DB::table('audit_logs')->where('action', 'dormitory.visit_recorded')->count())->toBe(2)
        ->and($audit)->not->toContain('Aminah')->not->toContain('Rahmat')->not->toContain('titipan');
});

test('wali kamar mencatat kunjungan santri kamarnya dari Kamar saya; kamar lain tidak', function () {
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->get(route('dormitory.my-rooms.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/my-rooms')
            ->where("guardians.{$this->member['Ahmad']}.0.name", 'Salim Hidayat')
            ->where('visitOptions.countMax', 20));

    dmwRecord($this, $this->guru, $this->member['Ahmad'], ['guardian_membership_id' => dmwMembership($this, $this->salim)])->assertSessionHasNoErrors();
    dmwRecord($this, $this->guru, $this->member['Eko'])->assertNotFound();

    $this->actingAs($this->guru)->get(route('dormitory.my-rooms.index'))
        ->assertInertia(fn (Assert $page) => $page->where("visits.{$this->member['Ahmad']}.visitor_name", 'Salim Hidayat'));
    $this->actingAs($this->guru)->get(route('dormitory.visits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits.total', 1)->where('visits.data.0.can_end', true));
});

test('jadwal kunjungan opsional: di luar jadwal tetap dicatat dengan tanda', function () {
    $dormitory = (string) Dormitory::query()->value('id');
    $store = route('dormitory.visit-schedules.store', ['dormitory' => $dormitory]);

    // Selasa 1 Des 2026.
    $this->actingAs($this->kepala)->post($store, ['weekday' => '2', 'start' => '08:00', 'end' => '12:00'])->assertForbidden();
    $this->actingAs($this->pengurus)->post($store, ['weekday' => '2', 'start' => '12:00', 'end' => '08:00'])->assertSessionHasErrors(['end' => 'Jam selesai harus sesudah jam mulai.']);
    $this->actingAs($this->pengurus)->post($store, ['weekday' => '9', 'start' => '08:00', 'end' => '12:00'])->assertSessionHasErrors(['weekday' => 'Pilih hari.']);
    $this->actingAs($this->pengurus)->post($store, ['weekday' => '2', 'start' => '08:00', 'end' => '12:00'])->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->post($store, ['weekday' => '2', 'start' => '11:00', 'end' => '13:00'])->assertSessionHasErrors(['start' => 'Bertumpuk dengan jadwal Selasa 08.00–12.00.']);
    $this->actingAs($this->pengurus)->post($store, ['weekday' => '7', 'start' => '08:00', 'end' => '12:00'])->assertSessionHasNoErrors();

    $this->actingAs($this->pengurus)->get(route('dormitory.dormitories.show', ['dormitory' => $dormitory, 'tab' => 'pengaturan']))
        ->assertInertia(fn (Assert $page) => $page->where('visitSchedules.0.label', 'Selasa 08.00–12.00')->where('visitSchedules.1.label', 'Ahad 08.00–12.00'));
    $this->actingAs($this->pengurus)->get(route('dormitory.visits.index'))
        ->assertInertia(fn (Assert $page) => $page->where("scheduleOpen.{$dormitory}", true));

    dmwRecord($this, $this->pengurus, $this->member['Ahmad'])->assertSessionHasNoErrors();
    expect(Visit::query()->sole()->outside_schedule)->toBeFalse();

    dmwAt($this, '2026-12-01 13:00');
    dmwRecord($this, $this->pengurus, $this->member['Budi'])->assertSessionHasNoErrors();
    expect(Visit::query()->where('membership_id', $this->member['Budi'])->sole()->outside_schedule)->toBeTrue();
    $this->actingAs($this->pengurus)->get(route('dormitory.visits.index'))
        ->assertInertia(fn (Assert $page) => $page->where("scheduleOpen.{$dormitory}", false));

    // Kunjungan yang belum dicatat pulang sampai besok bertanda.
    dmwAt($this, '2026-12-02 08:00');
    $this->actingAs($this->pengurus)->get(route('dormitory.visits.index'))
        ->assertInertia(fn (Assert $page) => $page->where('visits.data.0.stale', true));

    $schedule = (string) DB::table('dm_visit_schedules')->where('weekday', 7)->value('id');
    $this->actingAs($this->pengurus)->delete(route('dormitory.visit-schedules.destroy', ['dormitory' => $dormitory, 'schedule' => $schedule]))->assertSessionHasNoErrors();
    expect(DB::table('dm_visit_schedules')->count())->toBe(1);
});

test('portal orang tua: tombol Kunjungan hanya untuk anak yang pernah tinggal di asrama, riwayat anaknya sendiri', function () {
    dmwRecord($this, $this->pengurus, $this->member['Ahmad'], ['guardian_membership_id' => dmwMembership($this, $this->salim), 'note' => 'Catatan petugas'])->assertSessionHasNoErrors();
    dmwRecord($this, $this->pengurus, $this->member['Eko'])->assertSessionHasNoErrors();

    $student = fn (string $name): string => (string) DB::table('ac_students')->where('membership_id', $this->member[$name])->value('id');
    $this->flushSession();
    $this->actingAs($this->salim);

    $this->get(route('academic.my-children.show', ['student' => $student('Ahmad')]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('links', fn ($links) => collect($links)->contains('key', 'dormitory.visits')));
    $this->get(route('academic.my-children.show', ['student' => $student('Fajar')]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('links', fn ($links) => ! collect($links)->contains('key', 'dormitory.visits')));

    $this->get(route('dormitory.child-visits.index', ['student' => $student('Ahmad')]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/child-visits')
            ->where('visits.total', 1)
            ->where('visits.data.0.visitor_name', 'Salim Hidayat')
            ->where('visits.data.0.relation_label', 'Ayah')
            ->missing('visits.data.0.note'));
    $this->get(route('dormitory.child-visits.index', ['student' => $student('Eko')]))->assertNotFound();
});
