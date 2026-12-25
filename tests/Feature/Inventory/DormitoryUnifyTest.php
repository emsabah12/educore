<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Penyatuan inventaris kamar asrama ke Sarpras IV-10a (PRD-013 §14.2–§14.3, OD-IV-45 s.d. OD-IV-47).
 *
 * Asrama Putra Unit 1 (PONPES-U1): gedung A (kamar A-101, A-102) dan gedung B (kamar B-201). Pohon Sarpras PONPES-U1 sudah
 * punya gedung berkode A (belum tertaut) → ditautkan; gedung B dibuat baru.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ponpes = CoreFixtures::node($this->tenant, 'PONPES-U1');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->furniture = (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'FUR')->value('id');
    $this->existingA = app(ManageLocations::class)->create($this->tenant->id, $this->ponpes->id, null, LocationLevel::Building, 'A', 'Gedung Asrama A', null);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('dormitory.dormitories.store'), ['organization_id' => $this->ponpes->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $this->dorm = Dormitory::query()->sole();
    $this->room = [];

    foreach (['A' => ['A-101', 'A-102'], 'B' => ['B-201']] as $building => $rooms) {
        $this->post(route('dormitory.buildings.store', ['dormitory' => $this->dorm->id]), ['code' => $building, 'name' => "Gedung {$building}", 'gender' => 'L'])->assertSessionHasNoErrors();
        $buildingId = (string) DB::table('dm_buildings')->where('code', $building)->value('id');

        foreach ($rooms as $code) {
            ivzRoom($this, $buildingId, $code);
        }
    }

    $this->sarpras = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sarpras, $this->tenant), $this->ponpes), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
});

function ivzRoom(mixed $test, string $buildingId, string $code): void
{
    $test->actingAs($test->admin)->post(route('dormitory.rooms.store', ['building' => $buildingId]), ['code' => $code, 'capacity_basis' => 'BED', 'composition' => 'KHUSUS_SANTRI'])->assertSessionHasNoErrors();
    $test->room[$code] = (string) DB::table('dm_rooms')->where('code', $code)->value('id');
}

/**
 * Barang DM-12 dengan jumlah per kondisi.
 *
 * @param  array{good?: int, minor?: int, major?: int, lost?: int}  $counts
 */
function ivzItem(mixed $test, string $room, string $name, array $counts, string $code = ''): string
{
    $total = array_sum($counts);
    $test->actingAs($test->admin)->post(route('dormitory.inventory.store', ['room' => $test->room[$room]]), ['name' => $name, 'quantity' => (string) $total, 'code' => $code, 'note' => ''])->assertSessionHasNoErrors();
    $id = (string) DB::table('dm_inventory_items')->where('name', $name)->value('id');
    $test->patch(route('dormitory.inventory.update', ['room' => $test->room[$room], 'item' => $id]), [
        'name' => $name, 'code' => $code, 'note' => '',
        'good' => (string) ($counts['good'] ?? 0), 'minor' => (string) ($counts['minor'] ?? 0), 'major' => (string) ($counts['major'] ?? 0), 'lost' => (string) ($counts['lost'] ?? 0),
    ])->assertSessionHasNoErrors();

    return $id;
}

function ivzLinkAll(mixed $test): void
{
    $test->actingAs($test->sarpras)->post(route('inventory.dormitories.locations.store', ['dormitory' => $test->dorm->id]))->assertSessionHasNoErrors();
}

test('IV10-1 buat lokasi dari asrama: gedung yang ada ditautkan, sisanya dibuat; jalankan ulang tidak dobel', function () {
    $this->actingAs($this->sarpras)->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/dormitories/locations')
            ->where('plan.errors', 0)
            ->where('plan.actions', 5)
            ->where('plan.buildings.0.action', 'TAUTKAN')
            ->where('plan.buildings.0.rooms.0.action', 'BUAT')
            ->where('plan.buildings.1.action', 'BUAT'));

    $this->post(route('inventory.dormitories.locations.store', ['dormitory' => $this->dorm->id]))
        ->assertRedirect(route('inventory.locations.index', ['lembaga' => $this->ponpes->id]))
        ->assertSessionHasNoErrors();

    expect(Location::query()->withoutGlobalScope('tenant')->whereNotNull('dormitory_building_id')->count())->toBe(2)
        ->and(Location::query()->withoutGlobalScope('tenant')->where('level', 'GEDUNG')->count())->toBe(2)
        ->and((string) Location::query()->withoutGlobalScope('tenant')->where('id', $this->existingA->id)->value('dormitory_building_id'))->toBe((string) DB::table('dm_buildings')->where('code', 'A')->value('id'));

    $room = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->sole();
    expect($room->parent_id)->toBe($this->existingA->id)
        ->and($room->room_type)->toBe(RoomType::Bedroom)
        ->and($room->code)->toBe('A-101')
        ->and($room->name)->toBe('Kamar A-101');

    // Jalankan ulang: semua sudah tertaut.
    $this->post(route('inventory.dormitories.locations.store', ['dormitory' => $this->dorm->id]))
        ->assertSessionHasErrors(['form' => 'Semua gedung dan kamar aktif asrama ini sudah tertaut.']);

    // Kamar baru di asrama → hanya kamar itu yang dibuat.
    ivzRoom($this, (string) DB::table('dm_buildings')->where('code', 'B')->value('id'), 'B-202');
    $this->actingAs($this->sarpras)->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('plan.actions', 1)->where('plan.linked', 5));
    ivzLinkAll($this);
    expect(Location::query()->withoutGlobalScope('tenant')->whereNotNull('dormitory_room_id')->count())->toBe(4);

    expect(DB::table('audit_logs')->where('action', 'inventory.dormitory_locations_linked')->count())->toBe(2);
});

test('IV10-1 kode bentrok dengan lokasi bukan kamar → Salah, simpan ditolak', function () {
    app(ManageLocations::class)->create($this->tenant->id, $this->ponpes->id, $this->existingA->id, LocationLevel::Room, 'A-102', 'Gudang A', RoomType::Warehouse);

    $this->actingAs($this->sarpras)->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('plan.errors', 1)->where('plan.buildings.0.rooms.1.action', 'SALAH'));
    $this->post(route('inventory.dormitories.locations.store', ['dormitory' => $this->dorm->id]))->assertSessionHasErrors('form');

    expect(Location::query()->withoutGlobalScope('tenant')->whereNotNull('dormitory_room_id')->count())->toBe(0);
});

test('IV10-2 tanpa izin kelola di lembaga pemilik asrama 403; asrama di luar cakupan 404', function () {
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->ponpes), 'kepala-lembaga');
    $this->actingAs($kepala)->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))->assertForbidden();
    $this->actingAs($kepala)->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]))->assertForbidden();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->actingAs($smk)->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))->assertNotFound();
    $this->actingAs($smk)->get(route('inventory.dormitories.index'))
        ->assertInertia(fn (Assert $page) => $page->has('dormitories', 0));

    $this->actingAs($this->sarpras)->get(route('inventory.dormitories.index'))
        ->assertInertia(fn (Assert $page) => $page->has('dormitories', 1)->where('dormitories.0.rooms', 3)->where('dormitories.0.linked_rooms', 0));
});

test('IV10-3 pindahkan ditolak bila kamar yang berisi barang belum tertaut', function () {
    ivzItem($this, 'A-101', 'Lemari', ['good' => 1]);
    ivzLinkAll($this);
    $location = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->sole();
    $this->actingAs($this->sarpras)->post(route('inventory.locations.dormitory-room.unlink', ['location' => $location->id]))->assertSessionHasNoErrors();

    $item = (string) DB::table('dm_inventory_items')->value('id');
    $this->get(route('inventory.dormitories.move', ['dormitory' => $this->dorm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('preview.missing_rooms', ['Gedung A › A-101']));
    $this->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => [$item => $this->furniture]])
        ->assertSessionHasErrors(['form' => 'Kamar barang Lemari belum tertaut ke ruangan Sarpras.']);

    expect(Asset::query()->withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(DB::table('dm_dormitories')->value('inventory_unified_at'))->toBeNull();
});

test('IV10-4 pindahkan: per unit, kolektif, aset hilang terpisah + satu pengajuan Hilang', function () {
    $lemari = ivzItem($this, 'A-101', 'Lemari', ['good' => 1], 'INV-01');
    $kursi = ivzItem($this, 'A-101', 'Kursi', ['good' => 7, 'minor' => 1, 'lost' => 2]);
    $kipas = ivzItem($this, 'A-102', 'Kipas angin', ['lost' => 2]);
    ivzLinkAll($this);

    $this->actingAs($this->sarpras)->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => [$lemari => $this->furniture, $kursi => $this->furniture]])
        ->assertSessionHasErrors(['form' => 'Pilih kategori untuk semua barang.']);

    $this->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => [$lemari => $this->furniture, $kursi => $this->furniture, $kipas => $this->furniture]])
        ->assertRedirect(route('inventory.dormitories.index'))
        ->assertSessionHasNoErrors();

    $assets = Asset::query()->withoutGlobalScope('tenant')->orderBy('code')->get();
    expect($assets)->toHaveCount(4);

    $a101 = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->value('id');
    $lemariAsset = $assets->firstWhere('name', 'Lemari');
    expect($lemariAsset->tracking->value)->toBe('UNIT')
        ->and($lemariAsset->qty_good)->toBe(1)
        ->and($lemariAsset->location_id)->toBe($a101)
        ->and($lemariAsset->organization_id)->toBe($this->ponpes->id)
        ->and($lemariAsset->acquisition_source->value)->toBe('INVENTARISASI_AWAL')
        ->and($lemariAsset->specification)->toBe('No. inventaris asrama: INV-01.')
        ->and($lemariAsset->code)->toStartWith('PONPES-U1-FUR-2026-');

    $chairs = $assets->where('name', 'Kursi')->values();
    expect($chairs)->toHaveCount(2)
        ->and($chairs->first(fn (Asset $asset) => $asset->qty_minor === 1)?->qty_good)->toBe(7)
        ->and($chairs->first(fn (Asset $asset) => $asset->qty_minor === 0)?->qty_good)->toBe(2);

    $writeoff = Writeoff::query()->withoutGlobalScope('tenant')->sole();
    expect($writeoff->reason->value)->toBe('HILANG')
        ->and($writeoff->status->value)->toBe('DIAJUKAN')
        ->and($writeoff->submitted_by)->not->toBeNull()
        ->and(DB::table('inv_writeoff_items')->where('writeoff_id', $writeoff->id)->sum('qty_good'))->toBe(4);

    // DM-12: semua barang keluar dari daftar dengan kode aset; asrama disatukan.
    expect(DB::table('dm_inventory_items')->whereNull('removed_at')->count())->toBe(0)
        ->and((string) DB::table('dm_inventory_items')->where('id', $lemari)->value('remove_reason'))->toBe('Dipindah ke Sarpras: '.$lemariAsset->code)
        ->and(DB::table('dm_inventory_events')->where('kind', 'PINDAH')->count())->toBe(3)
        ->and(DB::table('dm_dormitories')->value('inventory_unified_at'))->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'inventory.dormitory_inventory_moved')->count())->toBe(1);

    // Kedua kalinya ditolak.
    $this->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => []])
        ->assertSessionHasErrors(['form' => 'Inventaris asrama ini sudah disatukan ke Sarpras. Muat ulang halaman.']);
});

test('IV10-5 sesudah disatukan DM-12 baca saja; halaman barang kamar asrama terbuka bagi pengurus asrama', function () {
    $kursi = ivzItem($this, 'A-101', 'Kursi', ['good' => 4]);
    ivzLinkAll($this);
    $this->actingAs($this->sarpras)->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => [$kursi => $this->furniture]])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('dormitory.inventory.store', ['room' => $this->room['A-101']]), ['name' => 'Kasur', 'quantity' => '2', 'code' => '', 'note' => ''])
        ->assertSessionHasErrors(['form' => 'Barang kamar asrama ini sudah dikelola di Sarpras.']);
    $this->get(route('dormitory.inventory.sheet', ['room' => $this->room['A-101']]))->assertRedirect('/sarpras/kamar-asrama/'.$this->room['A-101']);
    $this->get(route('dormitory.rooms.show', ['room' => $this->room['A-101'], 'tab' => 'inventaris']))
        ->assertInertia(fn (Assert $page) => $page->where('inventory.unified', true)->has('inventory.items', 0)->where('inventory.history.0.kind', 'PINDAH'));
    $this->get(route('dormitory.inventory.index'))
        ->assertInertia(fn (Assert $page) => $page->where('unifiedDormitories.0.label', 'Asrama Putra Unit 1')->has('rooms', 0));

    // Pengurus asrama (tanpa izin Sarpras) membuka barang kamar; orang lain 404.
    $pengurus = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($pengurus, $this->tenant), $this->ponpes), 'pengurus-asrama');
    $this->actingAs($pengurus)->get(route('inventory.dormitory-rooms.show', ['room' => $this->room['A-101']]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/dormitories/room')
            ->where('room.unified', true)
            ->where('location.locationsUrl', null)
            ->has('assets', 1)
            ->where('assets.0.quantity', 4)
            ->missing('assets.0.unit_value'));

    $outsider = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($outsider, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->actingAs($outsider)->get(route('inventory.dormitory-rooms.show', ['room' => $this->room['A-101']]))->assertNotFound();

    // Tautan ruangan berisi barang dari asrama yang disatukan tidak bisa dilepas.
    $location = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->sole();
    $this->actingAs($this->sarpras)->post(route('inventory.locations.dormitory-room.unlink', ['location' => $location->id]))
        ->assertSessionHasErrors(['form' => 'Inventaris asrama ini sudah disatukan dan ruangan masih berisi 1 barang aktif, jadi tautannya tidak bisa dilepas.'], null, "dormitory-unlink-{$location->id}");
});

test('tautkan ruangan Kamar asrama ke kamar asrama secara manual dari panel ruangan', function () {
    $bedroom = app(ManageLocations::class)->create($this->tenant->id, $this->ponpes->id, $this->existingA->id, LocationLevel::Room, 'K1', 'Kamar 1', RoomType::Bedroom);
    $classroom = app(ManageLocations::class)->create($this->tenant->id, $this->ponpes->id, $this->existingA->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

    $this->actingAs($this->sarpras)->get(route('inventory.locations.index', ['lembaga' => $this->ponpes->id, 'lokasi' => $bedroom->id]))
        ->assertInertia(fn (Assert $page) => $page->where('dormitoryCount', 1)->has('dormitoryRoomOptions', 3)->where('dormitoryRoomOptions.0.label', 'Asrama Putra Unit 1 › Gedung A › A-101'));

    $this->post(route('inventory.locations.dormitory-room.link', ['location' => $classroom->id]), ['dormitory_room_id' => $this->room['A-101']])
        ->assertSessionHasErrors(['dormitory_room_id' => 'Hanya ruangan berjenis Kamar asrama yang bisa ditautkan.'], null, 'dormitory-link');
    $this->post(route('inventory.locations.dormitory-room.link', ['location' => $bedroom->id]), ['dormitory_room_id' => $this->room['A-101']])->assertSessionHasNoErrors();

    expect(Location::query()->withoutGlobalScope('tenant')->whereKey($bedroom->id)->value('dormitory_room_id'))->toBe($this->room['A-101']);
    $this->get(route('inventory.locations.index', ['lembaga' => $this->ponpes->id, 'lokasi' => $bedroom->id]))
        ->assertInertia(fn (Assert $page) => $page->where('nodes', fn ($nodes) => collect($nodes)->firstWhere('id', $bedroom->id)['dormitory_room']['label'] === 'Asrama Putra Unit 1 › Gedung A › A-101'));

    // Buat lokasi dari asrama kini melewati A-101 (sudah tertaut ke K1).
    $this->get(route('inventory.dormitories.locations', ['dormitory' => $this->dorm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('plan.buildings.0.rooms.0.action', 'TERTAUT')->where('plan.buildings.0.rooms.0.location_id', $bedroom->id));
});

test('ruangan yang pernah berisi barang tidak bisa dihapus (pesan, bukan galat)', function () {
    $kursi = ivzItem($this, 'A-101', 'Kursi', ['good' => 4]);
    ivzLinkAll($this);
    $this->actingAs($this->sarpras)->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => [$kursi => $this->furniture]])->assertSessionHasNoErrors();
    $location = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->sole();

    $this->delete(route('inventory.locations.destroy', ['location' => $location->id]))
        ->assertSessionHasErrors(['form' => 'Kamar A-101 punya riwayat barang, jadi tidak bisa dihapus. Nonaktifkan saja.'], null, "delete-{$location->id}");
    expect(Location::query()->withoutGlobalScope('tenant')->whereKey($location->id)->exists())->toBeTrue();
});
