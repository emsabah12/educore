<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\RoomPic;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Pohon lokasi & PIC ruangan IV-1 (PRD-013 §5.2–§5.3).
 *
 * Data uji (hari ini 12 Des 2026): pohon milik Unit 1 (PONPES-U1): Gedung A (GA) → Lantai 2 (L2) → Kelas 8A (8A).
 * Pegawai: Rina & Hendra (MA Unit 1).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    $this->building = ivlAdd($this, ['level' => 'GEDUNG', 'code' => 'ga', 'name' => 'Gedung A']);
    $this->floor = ivlAdd($this, ['level' => 'LANTAI', 'parent_id' => $this->building->id, 'code' => 'L2', 'name' => 'Lantai 2']);
    $this->room = ivlAdd($this, ['level' => 'RUANGAN', 'parent_id' => $this->floor->id, 'code' => '8A', 'name' => 'Kelas 8A', 'room_type' => 'KELAS']);

    $this->rina = ivlEmployee($this, 'Rina Kartika');
    $this->hendra = ivlEmployee($this, 'Hendra Wijaya');
});

function ivlAdd(mixed $test, array $data): Location
{
    $test->post(route('inventory.locations.store'), array_merge(['organization_id' => $test->unit1->id], $data))
        ->assertRedirect()->assertSessionHasNoErrors();

    return Location::query()->latest('id')->firstOrFail();
}

function ivlEmployee(mixed $test, string $name): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($test->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
}

function ivlUserWithRole(mixed $test, string $nodeCode, string $roleKey): User
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), CoreFixtures::node($test->tenant, $nodeCode)), $roleKey);
    $test->flushSession();

    return $user;
}

test('pohon lokasi: kode dirapikan, turunan mewarisi lembaga pemilik, halaman menampilkan pohon', function () {
    expect($this->building->code)->toBe('GA')
        ->and($this->room->organization_id)->toBe($this->unit1->id)
        ->and($this->room->room_type?->value)->toBe('KELAS');

    // Ruangan langsung di bawah gedung (mis. Masjid) boleh.
    ivlAdd($this, ['level' => 'RUANGAN', 'parent_id' => $this->building->id, 'code' => 'GDG', 'name' => 'Gudang', 'room_type' => 'GUDANG']);

    $this->get(route('inventory.locations.index', ['lembaga' => $this->unit1->id, 'lokasi' => $this->room->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/locations')
            ->where('filters.lembaga', $this->unit1->id)
            ->where('filters.lokasi', $this->room->id)
            ->where('canManage', true)
            ->has('nodes', 4)
            ->where('moveTargets', fn ($targets) => collect($targets)->pluck('label')->contains('Gedung A')));

    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::LOCATION_CREATED)->count())->toBe(4);
});

test('pohon lokasi: tingkat induk dijaga aplikasi dan database (IV1-3)', function () {
    $this->post(route('inventory.locations.store'), ['organization_id' => $this->unit1->id, 'level' => 'LANTAI', 'code' => 'L1', 'name' => 'Lantai 1'])
        ->assertSessionHasErrorsIn('location', ['parent_id']);
    $this->post(route('inventory.locations.store'), ['organization_id' => $this->unit1->id, 'level' => 'RUANGAN', 'parent_id' => $this->room->id, 'code' => 'X', 'name' => 'Sudut', 'room_type' => 'LAINNYA'])
        ->assertSessionHasErrorsIn('location', ['parent_id']);
    $this->post(route('inventory.locations.store'), ['organization_id' => $this->unit1->id, 'level' => 'RUANGAN', 'parent_id' => $this->floor->id, 'code' => '8B', 'name' => 'Kelas 8B'])
        ->assertSessionHasErrorsIn('location', ['room_type']);

    $insert = fn (array $row) => DB::table('inv_locations')->insert(array_merge([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'organization_id' => $this->unit1->id,
        'code' => 'ZZ', 'name' => 'Uji', 'is_active' => true,
    ], $row));

    expect(fn () => DB::transaction(fn () => $insert(['level' => 'LANTAI', 'parent_id' => $this->floor->id])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $insert(['level' => 'RUANGAN', 'parent_id' => $this->room->id, 'room_type' => 'KELAS'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $insert(['level' => 'RUANGAN', 'parent_id' => $this->floor->id])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $insert(['level' => 'LANTAI', 'parent_id' => null])))->toThrow(QueryException::class);
});

test('pohon lokasi: kode unik per induk (IV1-4), ubah, nonaktifkan (IV1-5), hapus lokasi kosong', function () {
    $this->post(route('inventory.locations.store'), ['organization_id' => $this->unit1->id, 'level' => 'RUANGAN', 'parent_id' => $this->floor->id, 'code' => '8a', 'name' => 'Lain', 'room_type' => 'KELAS'])
        ->assertSessionHasErrorsIn('location', ['code']);
    $floor1 = ivlAdd($this, ['level' => 'LANTAI', 'parent_id' => $this->building->id, 'code' => 'L1', 'name' => 'Lantai 1']);
    $other = ivlAdd($this, ['level' => 'RUANGAN', 'parent_id' => $floor1->id, 'code' => '8A', 'name' => 'Ruang 8A lantai 1', 'room_type' => 'KANTOR']);

    $this->patch(route('inventory.locations.update', ['location' => $this->room->id]), ['code' => '8A', 'name' => 'Kelas 8 A', 'room_type' => 'LAB'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->room->refresh()->name)->toBe('Kelas 8 A')->and($this->room->room_type?->value)->toBe('LAB');

    $this->post(route('inventory.locations.deactivate', ['location' => $this->building->id]))
        ->assertSessionHasErrorsIn("status-{$this->building->id}", ['form']);
    expect($this->building->refresh()->is_active)->toBeTrue();

    $this->delete(route('inventory.locations.destroy', ['location' => $this->floor->id]))
        ->assertSessionHasErrorsIn("delete-{$this->floor->id}", ['form']);
    $this->delete(route('inventory.locations.destroy', ['location' => $other->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect(Location::query()->find($other->id))->toBeNull();

    $this->post(route('inventory.locations.deactivate', ['location' => $this->room->id]))->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('inventory.locations.deactivate', ['location' => $this->floor->id]))->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('inventory.locations.activate', ['location' => $this->room->id]))
        ->assertSessionHasErrorsIn("status-{$this->room->id}", ['form']);
});

test('pohon lokasi: pindahkan hanya di pohon lembaga yang sama (IV1-6)', function () {
    $floor1 = ivlAdd($this, ['level' => 'LANTAI', 'parent_id' => $this->building->id, 'code' => 'L1', 'name' => 'Lantai 1']);
    $this->post(route('inventory.locations.move', ['location' => $this->room->id]), ['parent_id' => $floor1->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->room->refresh()->parent_id)->toBe($floor1->id);

    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $this->post(route('inventory.locations.store'), ['organization_id' => $unit3->id, 'level' => 'GEDUNG', 'code' => 'GS', 'name' => 'Gedung SMK'])->assertSessionHasNoErrors();
    $smk = Location::query()->where('organization_id', $unit3->id)->sole();

    $this->post(route('inventory.locations.move', ['location' => $this->room->id]), ['parent_id' => $smk->id])
        ->assertSessionHasErrorsIn('move', ['parent_id']);
    $this->post(route('inventory.locations.move', ['location' => $this->building->id]), ['parent_id' => $smk->id])
        ->assertSessionHasErrorsIn('move', ['parent_id']);
});

test('PIC ruangan: tugaskan, ganti, akhiri; hanya ruangan & pegawai aktif (IV1-8)', function () {
    $this->post(route('inventory.locations.pic.store', ['location' => $this->room->id]), ['membership_id' => $this->rina, 'date' => '2026-07-14', 'note' => 'Wali kelas'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $first = RoomPic::query()->sole();
    expect($first->isActive())->toBeTrue();

    $this->post(route('inventory.locations.pic.store', ['location' => $this->room->id]), ['membership_id' => $this->rina, 'date' => '2026-12-12'])
        ->assertSessionHasErrorsIn('pic', ['membership_id']);
    $this->post(route('inventory.locations.pic.store', ['location' => $this->room->id]), ['membership_id' => $this->hendra, 'date' => '2026-12-13'])
        ->assertSessionHasErrorsIn('pic', ['date']);
    $this->post(route('inventory.locations.pic.store', ['location' => $this->floor->id]), ['membership_id' => $this->hendra, 'date' => '2026-12-12'])
        ->assertSessionHasErrorsIn('pic', ['form']);
    $notEmployee = DB::table('memberships')->where('tenant_id', $this->tenant->id)->where('person_id', DevAccounts::user('admin.yayasan')->person_id)->value('id');
    $this->post(route('inventory.locations.pic.store', ['location' => $this->room->id]), ['membership_id' => $notEmployee, 'date' => '2026-12-12'])
        ->assertSessionHasErrorsIn('pic', ['membership_id']);

    // Ganti PIC: Rina berakhir pada tanggal mulai Hendra.
    $this->post(route('inventory.locations.pic.store', ['location' => $this->room->id]), ['membership_id' => $this->hendra, 'date' => '2026-12-01'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($first->refresh()->end_on?->toDateString())->toBe('2026-12-01');
    $second = RoomPic::query()->whereNull('end_on')->sole();
    expect($second->membership_id)->toBe($this->hendra);

    $this->get(route('inventory.locations.index', ['lembaga' => $this->unit1->id]))->assertInertia(fn (Assert $page) => $page
        ->where('nodes', fn ($nodes) => collect($nodes)->firstWhere('id', $this->room->id)['pic']['name'] === 'Hendra Wijaya'
            && count(collect($nodes)->firstWhere('id', $this->room->id)['pic_history']) === 1));

    $this->post(route('inventory.pics.end', ['pic' => $second->id]), ['date' => '2026-12-12'])->assertRedirect()->assertSessionHasNoErrors();
    expect(RoomPic::query()->whereNull('end_on')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::PIC_ENDED)->count())->toBe(2);

    // Lokasi dengan riwayat PIC tidak bisa dihapus.
    $this->delete(route('inventory.locations.destroy', ['location' => $this->room->id]))
        ->assertSessionHasErrorsIn("delete-{$this->room->id}", ['form']);
});

test('PIC ruangan: database menjaga satu PIC aktif per ruangan (IV1-7)', function () {
    $insert = fn (string $membership) => DB::table('inv_room_pics')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'organization_id' => $this->unit1->id,
        'location_id' => $this->room->id, 'membership_id' => $membership, 'start_on' => '2026-12-01',
    ]);

    $insert($this->rina);

    expect(fn () => DB::transaction(fn () => $insert($this->hendra)))->toThrow(QueryException::class);
});

test('hak akses: Admin Sarpras mengelola lembaganya; lembaga lain 404; Kepala Lembaga hanya lihat (IV1-9)', function () {
    $sarpras = ivlUserWithRole($this, 'PONPES-U1', InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->actingAs($sarpras);

    $this->get(route('inventory.locations.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', true));
    $this->post(route('inventory.locations.store'), ['organization_id' => $this->unit1->id, 'level' => 'RUANGAN', 'parent_id' => $this->floor->id, 'code' => '8B', 'name' => 'Kelas 8B', 'room_type' => 'KELAS'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $this->post(route('inventory.locations.store'), ['organization_id' => $unit3->id, 'level' => 'GEDUNG', 'code' => 'GS', 'name' => 'Gedung SMK'])->assertNotFound();

    // Kepala SMK (Unit 3) tidak melihat pohon Unit 1.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->patch(route('inventory.locations.update', ['location' => $this->room->id]), ['code' => '8A', 'name' => 'X', 'room_type' => 'KELAS'])->assertNotFound();

    // Kepala Unit 1: lihat saja.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.locations.index', ['lembaga' => $this->unit1->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->patch(route('inventory.locations.update', ['location' => $this->room->id]), ['code' => '8A', 'name' => 'X', 'room_type' => 'KELAS'])->assertForbidden();
});
