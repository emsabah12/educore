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
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Bagian Asrama di detail siswa/pegawai & portal orang tua (PRD-010 DM-8).
 *
 * 1 Des 2026. "Asrama Putra Unit 1" → Gedung A → A-101 (santri + pengawas). Ahmad tinggal (bed B01), Budi rencana
 * masuk 2026-12-10, Citra tidak berasrama. Ustadz Hasan pengawas tinggal di A-101; akun `guru` (nama orangnya "Guru MA & MDA") wali
 * kamar A-101. Orang tua Ahmad: akun portal tertaut ke Ahmad.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => CoreFixtures::node($this->tenant, 'PONPES-U1')->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.rooms.store', ['building' => (string) DB::table('dm_buildings')->value('id')]), [
        'code' => 'A-101', 'capacity_basis' => 'BED', 'composition' => 'SANTRI_PENGAWAS', 'supervisor_slots' => '1',
    ])->assertSessionHasNoErrors();
    $this->room = Room::query()->sole();
    $this->post(route('dormitory.resources.store', ['room' => $this->room->id]), ['kind' => 'bed', 'prefix' => 'B', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();

    $this->student = [];

    foreach (['Ahmad', 'Budi', 'Citra'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $this->student[$name] = DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->first(['s.id', 's.membership_id']);
    }

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = fn (string $name, ?string $membershipId) => app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membershipId, name: $name, gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $this->hasan = $employee('Ustadz Hasan', null);
    $guruMembership = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', DevAccounts::user('guru')->person_id)->value('id');
    $this->guruEmployee = $employee('Ustadz Guru', $guruMembership);

    $place = fn (string $membershipId, string $category, string $mode, string $date) => $this->post(route('dormitory.placements.store', ['room' => $this->room->id]), [
        'membership_id' => $membershipId, 'category' => $category, 'mode' => $mode, 'date' => $date,
    ])->assertSessionHasNoErrors();
    $place($this->student['Ahmad']->membership_id, 'PENGHUNI', 'langsung', '2026-11-20');
    $place($this->student['Budi']->membership_id, 'PENGHUNI', 'rencana', '2026-12-10');
    $place($this->hasan->membership_id, 'PENGAWAS', 'langsung', '2026-11-20');
    $this->post(route('dormitory.supervisors.store', ['room' => $this->room->id]), ['membership_id' => $guruMembership, 'date' => '2026-11-20'])->assertSessionHasNoErrors();

    // Orang tua Ahmad dengan akun portal.
    $this->parent = User::factory()->create();
    $parentMembership = CoreFixtures::member($this->parent, $this->tenant);
    DB::table('ac_student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->student['Ahmad']->id,
        'guardian_membership_id' => $parentMembership->id, 'relation' => 'AYAH', 'is_primary_contact' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

test('detail siswa & pegawai: bagian Asrama bagi yang boleh melihat penghuni', function () {
    $this->get(route('academic.students.show', ['student' => $this->student['Ahmad']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.title', 'Asrama')
            ->where('profileSections.0.items.0.title', 'Asrama Putra Unit 1 · Kamar A-101')
            ->where('profileSections.0.items.0.badges.0.label', 'Aktif')
            ->where('profileSections.0.items.0.rows', [
                ['label' => 'Gedung', 'value' => 'Gedung A'],
                ['label' => 'Bed', 'value' => 'B01'],
                ['label' => 'Tinggal sejak', 'value' => '20 November 2026'],
                ['label' => 'Wali kamar', 'value' => 'Guru MA & MDA'],
            ])
            ->where('profileSections.0.items.0.href', '/asrama/kamar/'.$this->room->id)
            ->where('profileSections.0.link.label', 'Riwayat hunian (0 selesai)'));

    $this->get(route('academic.students.show', ['student' => $this->student['Budi']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.items.0.badges.0.label', 'Direncanakan')
            ->where('profileSections.0.items.0.rows.2', ['label' => 'Rencana masuk', 'value' => '10 Desember 2026']));

    $this->get(route('academic.students.show', ['student' => $this->student['Citra']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('profileSections', []));

    $this->get(route('hr.employees.show', ['employee' => $this->hasan->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.items.0.badges.1.label', 'Pengawas'));
    $this->get(route('hr.employees.show', ['employee' => $this->guruEmployee->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.items.0.title', 'Wali kamar A-101')
            ->where('profileSections.0.items.0.subtitle', 'Asrama Putra Unit 1 · Gedung A'));

    // Sesudah keluar asrama: tinggal riwayat.
    $this->post(route('dormitory.placements.check-out', ['placement' => Placement::query()->where('membership_id', $this->student['Ahmad']->membership_id)->sole()->id]), [
        'date' => '2026-11-30', 'end_reason' => 'KELUAR_ASRAMA',
    ])->assertSessionHasNoErrors();
    $this->get(route('academic.students.show', ['student' => $this->student['Ahmad']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.items', [])
            ->where('profileSections.0.empty', 'Tidak sedang tinggal di asrama.')
            ->where('profileSections.0.link', ['label' => 'Riwayat hunian (1 selesai)', 'href' => '/asrama/penghuni/'.$this->student['Ahmad']->membership_id]));
});

test('tanpa izin lihat penghuni asrama: bagian tidak tampil', function () {
    $operator = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($operator, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MA')), 'operator-akademik');
    $this->flushSession();

    $this->actingAs($operator)->get(route('academic.students.show', ['student' => $this->student['Ahmad']->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('profileSections', []));
});

test('portal orang tua: asrama, gedung, kamar, tanggal, nama wali kamar — tanpa bed & tanpa tautan', function () {
    $this->flushSession();

    $this->actingAs($this->parent)->get(route('academic.my-children.show', ['student' => $this->student['Ahmad']->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileSections.0.items.0', [
                'title' => 'Asrama Putra Unit 1 · Kamar A-101',
                'subtitle' => null,
                'badges' => [],
                'rows' => [
                    ['label' => 'Gedung', 'value' => 'Gedung A'],
                    ['label' => 'Tinggal sejak', 'value' => '20 November 2026'],
                    ['label' => 'Wali kamar', 'value' => 'Guru MA & MDA'],
                ],
                'href' => null,
            ])
            ->where('profileSections.0.link', null));

    $this->actingAs($this->parent)->get(route('academic.my-children.show', ['student' => $this->student['Budi']->id]))->assertNotFound();
});
