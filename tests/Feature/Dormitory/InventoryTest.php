<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Inventaris aset kamar (PRD-010 DM-12, OD-DA-16 s.d. OD-DA-18).
 *
 * Selasa 1 Des 2026 09.00. Susunan sama dengan PermitTest: A-101 (wali kamar akun `guru`) dan A-102. Pengurus (Pengurus
 * Asrama, kelola fasilitas) dan Kepala (Kepala Asrama, hanya lihat fasilitas) di PONPES-U1.
 */

beforeEach(function () {
    dmbAt($this, '2026-12-01 09:00');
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

    $this->flushSession();
});

function dmbAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function dmbItem(string $name): object
{
    return DB::table('dm_inventory_items')->where('name', $name)->sole();
}

/**
 * @param  array<string, string>  $data
 */
function dmbAdd(mixed $test, User $user, string $room, array $data): mixed
{
    return $test->actingAs($user)->post(route('dormitory.inventory.store', ['room' => $test->room[$room]]), array_merge(['code' => '', 'note' => ''], $data));
}

test('pengurus menambah, mengubah jumlah per kondisi, dan menghapus barang; riwayat tercatat', function () {
    dmbAdd($this, $this->kepala, 'A-101', ['name' => 'Lemari', 'quantity' => '4'])->assertForbidden();
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'L', 'quantity' => '4'])->assertSessionHasErrors(['name' => 'Nama barang 2–100 karakter.']);
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Lemari', 'quantity' => '0'])->assertSessionHasErrors(['quantity' => 'Jumlah barang 1–500.']);

    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Lemari 2 pintu', 'quantity' => '4', 'code' => 'INV-001'])->assertRedirect()->assertSessionHasNoErrors();
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Kipas angin', 'quantity' => '2'])->assertSessionHasNoErrors();
    // Nomor inventaris unik per asrama (tanpa beda huruf besar/kecil), juga antar kamar.
    dmbAdd($this, $this->pengurus, 'A-102', ['name' => 'Meja', 'quantity' => '1', 'code' => 'inv-001'])
        ->assertSessionHasErrors(['code' => 'Nomor inventaris ini sudah dipakai barang lain di asrama ini.']);

    $lemari = dmbItem('Lemari 2 pintu');
    expect((int) $lemari->good_qty)->toBe(4);
    $update = route('dormitory.inventory.update', ['room' => $this->room['A-101'], 'item' => $lemari->id]);
    $this->actingAs($this->pengurus)->patch($update, ['name' => 'Lemari 2 pintu', 'code' => 'INV-001', 'note' => '', 'good' => '0', 'minor' => '0', 'major' => '0', 'lost' => '0'])
        ->assertSessionHasErrors(['good' => 'Jumlah barang (total semua kondisi) 1–500.']);
    $this->actingAs($this->pengurus)->patch($update, ['name' => 'Lemari 2 pintu', 'code' => 'INV-001', 'note' => 'Engsel longgar', 'good' => '3', 'minor' => '1', 'major' => '0', 'lost' => '1'])
        ->assertSessionHasNoErrors();
    $lemari = dmbItem('Lemari 2 pintu');
    expect([(int) $lemari->good_qty, (int) $lemari->minor_qty, (int) $lemari->lost_qty])->toBe([3, 1, 1]);

    $kipas = dmbItem('Kipas angin');
    $remove = route('dormitory.inventory.remove', ['room' => $this->room['A-101'], 'item' => $kipas->id]);
    $this->actingAs($this->pengurus)->post($remove, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->pengurus)->post($remove, ['reason' => 'Dipindah ke A-102'])->assertSessionHasNoErrors();

    $this->actingAs($this->kepala)->get(route('dormitory.rooms.show', ['room' => $this->room['A-101'], 'tab' => 'inventaris']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/room')
            ->has('inventory.items', 1)
            ->where('inventory.items.0.name', 'Lemari 2 pintu')
            ->where('inventory.items.0.total', 5)
            ->where('inventory.items.0.lost', 1)
            ->where('inventory.lastCheck', null)
            ->where('inventory.history.0.kind', 'HAPUS')
            ->where('inventory.history.1.kind', 'UBAH')
            ->where('inventory.history.1.before.good', 4)
            ->where('inventory.history.1.after.lost', 1));
    $this->actingAs($this->kepala)->get(route('dormitory.rooms.show', ['room' => $this->room['A-101']]))
        ->assertInertia(fn (Assert $page) => $page->where('inventory', null));

    $audit = DB::table('audit_logs')->where('action', 'like', 'dormitory.inventory_%')->pluck('changes')->implode(' ');
    expect($audit)->toContain('Lemari 2 pintu')->not->toContain('Engsel longgar')->not->toContain('Dipindah ke A-102');
});

test('wali kamar mengisi lembar cek kamarnya; total barang harus tetap; pemeriksaan tercatat', function () {
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Kasur', 'quantity' => '4'])->assertSessionHasNoErrors();
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Lampu', 'quantity' => '2'])->assertSessionHasNoErrors();
    dmbAdd($this, $this->pengurus, 'A-102', ['name' => 'Kasur', 'quantity' => '3'])->assertSessionHasNoErrors();
    $kasur = (string) DB::table('dm_inventory_items')->where('room_id', $this->room['A-101'])->where('name', 'Kasur')->value('id');
    $lampu = dmbItem('Lampu')->id;

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->get(route('dormitory.inventory.sheet', ['room' => $this->room['A-101']]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/inventory-check')->has('items', 2)->where('backUrl', '/kamar-saya'));
    $this->actingAs($this->guru)->get(route('dormitory.inventory.sheet', ['room' => $this->room['A-102']]))->assertNotFound();

    $check = route('dormitory.inventory.check', ['room' => $this->room['A-101']]);
    $this->actingAs($this->guru)->post($check, ['items' => [
        $kasur => ['good' => '3', 'minor' => '0', 'major' => '0', 'lost' => '0'],
        $lampu => ['good' => '2', 'minor' => '0', 'major' => '0', 'lost' => '0'],
    ]])->assertSessionHasErrors(["items.{$kasur}" => 'Jumlah Kasur harus tetap 4. Tambah/kurangi unit lewat Ubah barang.']);
    $this->actingAs($this->guru)->post($check, ['items' => [$kasur => ['good' => '4']]])
        ->assertSessionHasErrors(['form' => 'Isi kondisi semua barang. Muat ulang halaman bila daftar barang berubah.']);

    $this->actingAs($this->guru)->post($check, ['note' => 'Satu kasur sobek', 'items' => [
        $kasur => ['good' => '3', 'minor' => '1', 'major' => '0', 'lost' => '0'],
        $lampu => ['good' => '2', 'minor' => '0', 'major' => '0', 'lost' => '0'],
    ]])->assertRedirect('/kamar-saya')->assertSessionHasNoErrors();

    $saved = DB::table('dm_inventory_checks')->sole();
    expect((int) $saved->items)->toBe(2)->and((int) $saved->problem_units)->toBe(1)->and((string) $saved->checked_on)->toBe('2026-12-01');
    expect(DB::table('dm_inventory_events')->where('kind', 'CEK')->count())->toBe(1)
        ->and((int) DB::table('dm_inventory_items')->where('id', $kasur)->value('minor_qty'))->toBe(1);

    $this->actingAs($this->guru)->get(route('dormitory.my-rooms.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("inventory.{$this->room['A-101']}.items", 2)
            ->where("inventory.{$this->room['A-101']}.problem_units", 1)
            ->where("inventory.{$this->room['A-101']}.last_checked_on", '2026-12-01'));
});

test('ringkasan inventaris per asrama, saringan barang bermasalah, dan unduhan .xlsx', function () {
    dmbAdd($this, $this->pengurus, 'A-101', ['name' => 'Kasur', 'quantity' => '4'])->assertSessionHasNoErrors();
    dmbAdd($this, $this->pengurus, 'A-102', ['name' => 'Kasur', 'quantity' => '3'])->assertSessionHasNoErrors();
    $item = (string) DB::table('dm_inventory_items')->where('room_id', $this->room['A-102'])->value('id');
    $this->actingAs($this->pengurus)->patch(route('dormitory.inventory.update', ['room' => $this->room['A-102'], 'item' => $item]), [
        'name' => 'Kasur', 'code' => '', 'note' => '', 'good' => '1', 'minor' => '0', 'major' => '2', 'lost' => '0',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->kepala)->get(route('dormitory.inventory.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/inventory')
            ->has('rooms', 2)
            ->where('rooms.0.room', 'A-101')
            ->where('rooms.0.problem_units', 0)
            ->where('rooms.1.problem_units', 2)
            ->where('rooms.1.last_checked_on', null));
    $this->actingAs($this->kepala)->get(route('dormitory.inventory.index', ['bermasalah' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('rooms', 1)->where('rooms.0.room', 'A-102'));

    $response = $this->actingAs($this->kepala)->get(route('dormitory.inventory.export'));
    $response->assertOk()->assertDownload('inventaris-asrama-2026-12-01.xlsx');

    // Pengguna tanpa hak asrama.
    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->get(route('dormitory.inventory.index'))->assertForbidden();
});
