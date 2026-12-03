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
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Pelanggaran & poin asrama (PRD-010 DM-11, OD-DA-03, OD-DA-13 s.d. OD-DA-15).
 *
 * Selasa 1 Des 2026 09.00. Susunan sama dengan PermitTest: asrama milik PONPES-U1, A-101 (Ahmad, Budi, pengawas
 * Ustadz Hasan; wali kamar akun `guru`), A-102 (Eko); Fajar santri tanpa kamar. Pengurus & Pengurus2 (Pengurus Asrama),
 * Kepala (Kepala Asrama). Orang tua: Salim Hidayat (Ayah Ahmad).
 */

beforeEach(function () {
    dmoAt($this, '2026-12-01 09:00');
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

    // Orang tua Ahmad (berakun portal); pengurus kedua untuk membatalkan catatan pengurus pertama.
    $this->salim = dmoGuardian($this, 'Salim Hidayat', ['Ahmad' => 'AYAH']);
    $this->pengurus2 = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->pengurus2, $this->tenant), $ponpes), 'pengurus-asrama');
    $this->owner = $ponpes->id;

    $this->flushSession();
});

function dmoAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

/**
 * Orang tua/wali berakun, ditautkan langsung ke siswa (pembuatan lewat form diuji di modul Akademik).
 *
 * @param  array<string, string>  $children  nama siswa => hubungan
 */
function dmoGuardian(mixed $test, string $name, array $children, bool $primary = true): User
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

function dmoPlacement(string $membershipId): string
{
    return (string) Placement::query()->where('membership_id', $membershipId)->where('status', 'AKTIF')->value('id');
}

function dmoType(mixed $test, string $name): string
{
    return (string) DB::table('dm_violation_types')->where('organization_id', $test->owner)->where('name', $name)->value('id');
}

/**
 * @param  array<string, string>  $data
 */
function dmoRecord(mixed $test, User $user, string $membershipId, string $type, array $data = []): mixed
{
    return $test->actingAs($user)->post(route('dormitory.violations.store'), array_merge([
        'placement_id' => dmoPlacement($membershipId), 'type_id' => dmoType($test, $type), 'date' => '2026-12-01', 'note' => 'Kronologi rahasia',
    ], $data));
}

/**
 * Katalog contoh + batas sanksi 20 (Teguran) & 50 (Panggil orang tua) oleh pengurus.
 */
function dmoSetup(mixed $test): void
{
    $base = ['organization' => $test->owner];
    $test->actingAs($test->pengurus)->post(route('dormitory.violation-types.samples', $base))->assertSessionHasNoErrors();
    $test->actingAs($test->pengurus)->post(route('dormitory.sanction-levels.store', $base), ['min_points' => '20', 'name' => 'Teguran'])->assertSessionHasNoErrors();
    $test->actingAs($test->pengurus)->post(route('dormitory.sanction-levels.store', $base), ['min_points' => '50', 'name' => 'Panggil orang tua'])->assertSessionHasNoErrors();
}

test('katalog & batas sanksi per lembaga pemilik: contoh, tambah, ubah, aturan isian; hanya pengelola fasilitas', function () {
    $base = ['organization' => $this->owner];
    $this->actingAs($this->kepala)->post(route('dormitory.violation-types.samples', $base))->assertForbidden();
    dmoSetup($this);
    $this->actingAs($this->pengurus)->post(route('dormitory.violation-types.samples', $base))->assertSessionHasErrors(['form' => 'Contoh hanya bisa diisi bila katalog masih kosong.']);

    $store = route('dormitory.violation-types.store', $base);
    $this->actingAs($this->pengurus)->post($store, ['name' => 'Berkelahi', 'category' => 'BERAT', 'points' => '10'])->assertSessionHasErrors(['name' => 'Nama jenis pelanggaran ini sudah ada.']);
    $this->actingAs($this->pengurus)->post($store, ['name' => 'Merokok', 'category' => 'BERAT', 'points' => '101'])->assertSessionHasErrors(['points' => 'Poin 1–100.']);
    $this->actingAs($this->pengurus)->post($store, ['name' => 'Merokok', 'category' => 'SEDANG', 'points' => '25'])->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->patch(route('dormitory.violation-types.update', $base + ['type' => dmoType($this, 'Merokok')]), ['name' => 'Merokok', 'category' => 'BERAT', 'points' => '30', 'is_active' => '0'])->assertSessionHasNoErrors();

    $levels = route('dormitory.sanction-levels.store', $base);
    $this->actingAs($this->pengurus)->post($levels, ['min_points' => '50', 'name' => 'Skors'])->assertSessionHasErrors(['min_points' => 'Sudah ada batas sanksi untuk 50 poin.']);
    foreach ([75, 100, 150] as $points) {
        $this->actingAs($this->pengurus)->post($levels, ['min_points' => (string) $points, 'name' => "Batas {$points}"])->assertSessionHasNoErrors();
    }
    $this->actingAs($this->pengurus)->post($levels, ['min_points' => '200', 'name' => 'Dikeluarkan'])->assertSessionHasErrors(['min_points' => 'Batas sanksi paling banyak 5.']);

    $this->actingAs($this->pengurus)->get(route('dormitory.violations.index', ['tab' => 'pengaturan']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/violations')
            ->where('owner', $this->owner)
            ->where('settings.canManage', true)
            ->where('settings.levels.0.name', 'Teguran')
            ->where('settings.types', fn ($types) => collect($types)->firstWhere('name', 'Merokok')['is_active'] === false && collect($types)->firstWhere('name', 'Merokok')['points'] === 30)
            // Jenis nonaktif tidak bisa dipilih saat mencatat.
            ->where("catalogs.{$this->owner}", fn ($types) => ! collect($types)->contains('name', 'Merokok')));

    // Lembaga yang tidak memiliki asrama → 404.
    $this->actingAs($this->pengurus)->post(route('dormitory.violation-types.samples', ['organization' => CoreFixtures::node($this->tenant, 'U1-MA')->id]))->assertNotFound();
});

test('catat pelanggaran: poin disalin, total per tahun ajaran, tanda sanksi; batal oleh orang lain dengan alasan', function () {
    dmoSetup($this);

    // Aturan isian.
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi', ['date' => '2026-12-02'])->assertSessionHasErrors(['date' => 'Tanggal kejadian tidak boleh di masa depan.']);
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi', ['date' => '2026-10-15'])->assertSessionHasErrors(['date' => 'Tanggal kejadian paling lama 30 hari yang lalu.']);
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi', ['date' => '2026-11-10'])->assertSessionHasErrors(['date' => 'Tanggal kejadian sebelum santri masuk kamar ini.']);
    dmoRecord($this, $this->pengurus, $this->member['Hasan'], 'Berkelahi')->assertSessionHasErrors(['placement_id' => 'Pelanggaran hanya dicatat untuk santri, bukan pengawas.']);
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi', ['type_id' => (string) Str::uuid7()])->assertSessionHasErrors('type_id');
    dmoRecord($this, $this->kepala, $this->member['Ahmad'], 'Berkelahi')->assertForbidden();

    // Ahmad: Berkelahi 40 → Teguran; Terlambat 5 → 45; Mencuri 50 → 95 (Panggil orang tua).
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi')->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->patch(route('dormitory.violation-types.update', ['organization' => $this->owner, 'type' => dmoType($this, 'Berkelahi')]), ['name' => 'Berkelahi', 'category' => 'BERAT', 'points' => '10', 'is_active' => '1'])->assertSessionHasNoErrors();
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Terlambat kembali ke asrama', ['date' => '2026-11-25'])->assertSessionHasNoErrors();
    dmoRecord($this, $this->pengurus, $this->member['Budi'], 'Tidak menjaga kebersihan kamar')->assertSessionHasNoErrors();

    $first = DB::table('dm_violations')->where('membership_id', $this->member['Ahmad'])->where('type_name', 'Berkelahi')->sole();
    expect((int) $first->points)->toBe(40)
        ->and($first->academic_year_name)->not->toBe('')
        ->and($first->category)->toBe('BERAT');
    $year = (string) $first->academic_year_name;

    $this->actingAs($this->pengurus)->get(route('dormitory.violations.index', ['tab' => 'rekap']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('recap.year', $year)
            ->where('recap.rows.0.name', 'Ahmad')
            ->where('recap.rows.0.points', 45)
            ->where('recap.rows.0.count', 2)
            ->where('recap.rows.0.sanction', 'Teguran')
            ->where('recap.rows.0.room', 'A-101')
            ->where('recap.rows.1.points', 3));

    // Batal: pencatat sendiri ditolak; pengurus lain boleh dengan alasan; kepala juga punya hak batal.
    $cancel = route('dormitory.violations.cancel', ['violation' => $first->id]);
    $this->actingAs($this->pengurus)->post($cancel, ['reason' => 'Salah santri'])->assertSessionHasErrors(['form' => 'Pencatat tidak bisa membatalkan catatannya sendiri. Minta Pengurus/Kepala Asrama lain.']);
    $this->actingAs($this->pengurus2)->post($cancel, ['reason' => 'x'])->assertSessionHasErrors(['reason' => 'Tulis alasan pembatalan (5–300 karakter).']);
    $this->actingAs($this->kepala)->get(route('dormitory.violations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 3)->where('records.data', fn ($rows) => collect($rows)->firstWhere('id', $first->id)['can_cancel'] === true));
    $this->actingAs($this->kepala)->post($cancel, ['reason' => 'Salah santri'])->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus2)->post($cancel, ['reason' => 'Salah santri'])->assertSessionHasErrors(['form' => 'Catatan ini sudah dibatalkan. Muat ulang halaman.']);

    $this->actingAs($this->pengurus)->get(route('dormitory.violations.index', ['tab' => 'rekap']))
        ->assertInertia(fn (Assert $page) => $page->where('recap.rows.0.points', 5)->where('recap.rows.0.sanction', null));

    // Kartu Beranda: Mencuri 50 + 5 → Ahmad mencapai batas.
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Mencuri')->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'dormitory.violations_sanction')['value'] === 1));

    // Audit tanpa kronologi & alasan.
    $audit = DB::table('audit_logs')->where('action', 'like', 'dormitory.violation_%')->pluck('changes')->implode(' ');
    expect($audit)->toContain('Berkelahi')->not->toContain('Kronologi rahasia')->not->toContain('Salah santri');
});

test('wali kamar mencatat dari Kamar saya untuk santri kamarnya saja; poin tampil di Kamar saya', function () {
    dmoSetup($this);
    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');

    dmoRecord($this, $this->guru, $this->member['Ahmad'], 'Berkelahi')->assertSessionHasNoErrors();
    dmoRecord($this, $this->guru, $this->member['Eko'], 'Berkelahi')->assertNotFound();

    $this->actingAs($this->guru)->get(route('dormitory.my-rooms.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where("violationStandings.{$this->member['Ahmad']}.points", 40)
            ->where("violationStandings.{$this->member['Ahmad']}.sanction", 'Teguran')
            ->where("violationStandings.{$this->member['Budi']}.points", 0)
            ->has("violationCatalogs.{$this->owner}", 7));

    $this->actingAs($this->guru)->get(route('dormitory.violations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.can_cancel', false));
});

test('portal orang tua: total poin, tanda sanksi, daftar tanpa kronologi; catatan batal tidak tampil', function () {
    dmoSetup($this);
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Berkelahi')->assertSessionHasNoErrors();
    dmoRecord($this, $this->pengurus, $this->member['Ahmad'], 'Terlambat kembali ke asrama')->assertSessionHasNoErrors();
    $late = (string) DB::table('dm_violations')->where('type_name', 'Terlambat kembali ke asrama')->value('id');
    $this->actingAs($this->kepala)->post(route('dormitory.violations.cancel', ['violation' => $late]), ['reason' => 'Ternyata sudah izin'])->assertSessionHasNoErrors();

    $student = fn (string $name): string => (string) DB::table('ac_students')->where('membership_id', $this->member[$name])->value('id');
    $this->flushSession();
    $this->actingAs($this->salim);

    $this->get(route('academic.my-children.show', ['student' => $student('Ahmad')]))
        ->assertInertia(fn (Assert $page) => $page->where('links', fn ($links) => collect($links)->contains('key', 'dormitory.violations')));
    $this->get(route('dormitory.child-violations.index', ['student' => $student('Ahmad')]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/child-violations')
            ->where('years.0.points', 40)
            ->where('years.0.sanction', 'Teguran')
            ->has('years.0.items', 1)
            ->where('years.0.items.0.type_name', 'Berkelahi')
            ->missing('years.0.items.0.note'));
    $this->get(route('dormitory.child-violations.index', ['student' => $student('Eko')]))->assertNotFound();
});
