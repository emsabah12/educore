<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stocktake\Stocktake;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Stok opname IV-8a (PRD-013 §12). Hari ini 24 Des 2026. Barang MTs Unit 1: laptop A & 40 kursi di Kelas 8A, laptop B
 * & proyektor di Lab. Sari = Admin Sarpras MTs; Rina = guru MTs, PIC Kelas 8A.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 09:00:00', BusinessClock::timezone()));
    Storage::fake('local');

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->classroom->id, 'received_on' => '2026-12-10', 'source' => 'HIBAH',
        'lines' => [
            ['category_id' => $category('KOM'), 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '2', 'unit_value' => '7000000'],
            ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '350000'],
        ],
    ])->assertSessionHasNoErrors();
    $this->laptops = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Laptop guru')->orderBy('code')->get();
    $this->chairs = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->firstOrFail();

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = function (string $name, string $email, string $organizationId) use ($catalog): array {
        $membershipId = app(CreateEmployee::class)->handle(new NewEmployeeData(
            tenantId: $this->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
            address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
            employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
            organizationId: $organizationId, positionId: $catalog(CatalogKind::Position, 'GURU'),
        ))->membership_id;

        return [$membershipId, User::factory()->create(['email' => $email, 'person_id' => DB::table('memberships')->where('id', $membershipId)->value('person_id')])];
    };
    [$this->rina, $this->rinaUser] = $employee('Rina Kartika', 'rina@educore.test', $this->mts->id);
    [$this->dodi, $this->dodiUser] = $employee('Dodi Saputra', 'dodi@educore.test', CoreFixtures::node($this->tenant, 'U3-SMK')->id);
    $this->sari = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sari, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->lab = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->classroom->parent_id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);
    DB::table('inv_assets')->where('id', $this->laptops[1]->id)->update(['location_id' => $this->lab->id]);
    $this->projector = Asset::query()->withoutGlobalScope('tenant')->findOrFail($this->laptops[1]->id)->replicate(['verify_token']);
    $this->projector->forceFill(['code' => 'U1-MTS-ELK-2026-0001', 'name' => 'Proyektor kelas', 'location_id' => $this->lab->id])->save();
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->classroom->id, $this->rina, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
});

function ivoAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivoAsset(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

function ivoSession(): Stocktake
{
    return Stocktake::query()->withoutGlobalScope('tenant')->latest('created_at')->orderByDesc('id')->firstOrFail();
}

function ivoItem(Stocktake $stocktake, Asset $asset): string
{
    return (string) DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->where('asset_id', $asset->id)->value('id');
}

/**
 * @param  array<string, string>  $input
 */
function ivoRecord(mixed $test, Stocktake $stocktake, string $roomId, Asset $asset, array $input): TestResponse
{
    return $test->postJson(route('inventory.stocktakes.record', ['stocktake' => $stocktake->id, 'room' => $roomId, 'item' => ivoItem($stocktake, $asset)]), $input);
}

function ivoStart(mixed $test): Stocktake
{
    ivoAs($test, $test->sari);
    $test->post(route('inventory.stocktakes.store'), ['organization_id' => $test->mts->id, 'title' => 'Opname akhir semester ganjil'])->assertSessionHasNoErrors();

    return ivoSession();
}

test('IV8-1 & IV8-2: sesi MTs memotret barang aktif; laptop dipinjam tidak dihitung; sesi kedua ditolak', function () {
    ivoAs($this, $this->admin);
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'responsible_id' => '',
        'purpose' => 'Rapat guru', 'loaned_on' => '2026-12-24', 'due_on' => '2026-12-26', 'items' => [['asset_id' => $this->laptops[0]->id, 'quantity' => '1'], ['asset_id' => $this->chairs->id, 'quantity' => '5']],
    ])->assertSessionHasNoErrors();

    ivoAs($this, $this->sari);
    $this->getJson(route('inventory.stocktakes.rooms', ['lembaga' => $this->mts->id]))->assertOk()->assertJsonCount(2, 'rooms');
    $this->post(route('inventory.stocktakes.store'), ['organization_id' => $this->mts->id, 'title' => 'Opn'])->assertSessionHasErrors('title', null, 'stocktake');
    $stocktake = ivoStart($this);

    expect($stocktake->number)->toBe('OP-2026-0001')
        ->and(DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->count())->toBe(3)
        ->and(DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->where('asset_id', $this->chairs->id)->value('expected_good'))->toBe(35)
        ->and(DB::table('inv_stocktake_rooms')->where('stocktake_id', $stocktake->id)->count())->toBe(2);

    $this->get(route('inventory.stocktakes.sheet', ['stocktake' => $stocktake->id, 'room' => $this->classroom->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/stocktakes/sheet')->has('items', 1)->has('excluded', 1)->where('excluded.0.status_label', 'Dipinjam')->where('canFill', true));

    $this->post(route('inventory.stocktakes.store'), ['organization_id' => $this->mts->id, 'title' => 'Opname kedua bersamaan'])->assertSessionHasErrors('organization_id', null, 'stocktake');
    expect(DB::table('inv_stocktakes')->count())->toBe(1);
});

test('IV8-3 & IV8-4: PIC mengisi lembar ruangannya saja; laptop Lab yang ditemukan di 8A tercatat di ruang lain', function () {
    $stocktake = ivoStart($this);

    ivoAs($this, $this->rinaUser);
    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('stocktake.rooms', 1)->where('canManage', false));
    ivoRecord($this, $stocktake, $this->classroom->id, $this->chairs, ['result' => 'ADA', 'qty_good' => '40'])->assertOk()->assertJsonPath('item.result', 'ADA');
    ivoRecord($this, $stocktake, $this->lab->id, $this->projector, ['result' => 'ADA'])->assertForbidden();
    $this->get(route('inventory.stocktakes.sheet', ['stocktake' => $stocktake->id, 'room' => $this->lab->id]))->assertNotFound();

    // Laptop B (seharusnya di Lab) ditemukan di Kelas 8A.
    $this->getJson(route('inventory.stocktakes.search', ['stocktake' => $stocktake->id, 'q' => 'laptop']))->assertOk()->assertJsonCount(2, 'items');
    ivoRecord($this, $stocktake, $this->classroom->id, $this->laptops[1], ['result' => 'ADA'])->assertOk()
        ->assertJsonPath('item.result', 'DI_RUANG_LAIN')->assertJsonPath('item.found_room_id', $this->classroom->id);
    ivoRecord($this, $stocktake, $this->classroom->id, $this->laptops[1], ['result' => 'TIDAK_ADA'])->assertStatus(422);
    ivoRecord($this, $stocktake, $this->classroom->id, $this->chairs, ['result' => 'ADA', 'qty_good' => '0'])->assertStatus(422);

    $this->post(route('inventory.stocktakes.room-done', ['stocktake' => $stocktake->id, 'room' => $this->classroom->id]), ['done' => '1'])->assertSessionHasNoErrors();
    expect(DB::table('inv_stocktake_rooms')->where('location_id', $this->classroom->id)->value('done_at'))->not->toBeNull();

    ivoAs($this, DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertNotFound();
});

test('IV8-6 & IV8-8: tutup → kursi kurang 2, proyektor rusak ringan, laptop B pindah ke 8A, laptop A hilang; satu pengajuan Hilang', function () {
    $stocktake = ivoStart($this);
    ivoRecord($this, $stocktake, $this->classroom->id, $this->chairs, ['result' => 'ADA', 'qty_good' => '36', 'qty_minor' => '2'])->assertOk();
    ivoRecord($this, $stocktake, $this->lab->id, $this->projector, ['result' => 'ADA', 'condition' => 'RUSAK_RINGAN', 'note' => 'Lensa buram'])->assertOk();
    ivoRecord($this, $stocktake, $this->classroom->id, $this->laptops[1], ['result' => 'ADA'])->assertOk();
    ivoRecord($this, $stocktake, $this->classroom->id, $this->laptops[0], ['result' => 'TIDAK_ADA'])->assertOk();

    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertInertia(fn (Assert $page) => $page
        ->where('stocktake.review.missing', 1)->where('stocktake.review.elsewhere', 1)->where('stocktake.review.differs', 2)->where('canManage', true));
    $this->post(route('inventory.stocktakes.close', ['stocktake' => $stocktake->id]))->assertSessionHasNoErrors();

    $stocktake->refresh();
    $chairs = ivoAsset($this->chairs);
    $writeoff = Writeoff::query()->withoutGlobalScope('tenant')->findOrFail($stocktake->writeoff_id);
    expect($stocktake->status->value)->toBe('DITUTUP')
        ->and($chairs->qty_good)->toBe(38)->and($chairs->qty_minor)->toBe(2)->and($chairs->qty_writeoff_good)->toBe(2)
        ->and(ivoAsset($this->projector)->qty_minor)->toBe(1)
        ->and(ivoAsset($this->laptops[1])->location_id)->toBe($this->classroom->id)
        ->and(ivoAsset($this->laptops[0])->status->value)->toBe('DIAJUKAN_DIHAPUS')
        ->and($writeoff->reason->value)->toBe('HILANG')->and($writeoff->status->value)->toBe('DIAJUKAN')
        ->and(DB::table('inv_writeoff_items')->where('writeoff_id', $writeoff->id)->count())->toBe(2)
        ->and($stocktake->summary['moved'])->toBe(1)->and($stocktake->summary['missing'])->toBe(2)
        ->and(DB::table('inv_asset_events')->where('type', 'OPNAME')->count())->toBe(4);

    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertInertia(fn (Assert $page) => $page
        ->where('stocktake.writeoff_number', $writeoff->number)->has('stocktake.findings', 4));
    ivoRecord($this, $stocktake, $this->classroom->id, $this->chairs, ['result' => 'ADA', 'qty_good' => '40'])->assertForbidden();
});

test('IV8-7 & IV8-8: barang dimutasi selama sesi ditandai berubah; barang belum dicek tidak diubah', function () {
    $stocktake = ivoStart($this);
    ivoRecord($this, $stocktake, $this->lab->id, $this->projector, ['result' => 'TIDAK_ADA'])->assertOk();
    $this->post(route('inventory.transfers.store'), ['aset' => [$this->projector->id], 'location_id' => $this->classroom->id, 'moved_on' => '2026-12-24', 'reason' => 'Dipakai di kelas'])->assertSessionHasNoErrors();

    $this->post(route('inventory.stocktakes.close', ['stocktake' => $stocktake->id]))->assertSessionHasNoErrors();
    $stocktake->refresh();
    expect($stocktake->summary['changed'])->toBe(1)->and($stocktake->summary['pending'])->toBe(3)->and($stocktake->writeoff_id)->toBeNull()
        ->and(ivoAsset($this->projector)->status->value)->toBe('AKTIF')
        ->and(ivoAsset($this->chairs)->qty_good)->toBe(40)
        ->and(DB::table('inv_stocktake_items')->where('asset_id', $this->projector->id)->value('outcome'))->toBe('BERUBAH');
});

test('IV8-9 & IV8-10: batal butuh alasan dan tidak mengubah aset; kepala tidak bisa menutup; Admin Sarpras SMK 404', function () {
    $stocktake = ivoStart($this);
    ivoRecord($this, $stocktake, $this->lab->id, $this->projector, ['result' => 'TIDAK_ADA'])->assertOk();

    ivoAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post(route('inventory.stocktakes.close', ['stocktake' => $stocktake->id]))->assertForbidden();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivoAs($this, $smk);
    $this->get(route('inventory.stocktakes.show', ['stocktake' => $stocktake->id]))->assertNotFound();
    $this->post(route('inventory.stocktakes.close', ['stocktake' => $stocktake->id]))->assertNotFound();

    ivoAs($this, $this->sari);
    $this->post(route('inventory.stocktakes.cancel', ['stocktake' => $stocktake->id]), ['reason' => ''])->assertSessionHasErrors('reason', null, 'cancel');
    $this->post(route('inventory.stocktakes.cancel', ['stocktake' => $stocktake->id]), ['reason' => 'Salah pilih lembaga'])->assertSessionHasNoErrors();
    expect($stocktake->fresh()->status->value)->toBe('DIBATALKAN')->and(ivoAsset($this->projector)->status->value)->toBe('AKTIF')
        ->and(DB::table('inv_asset_events')->where('type', 'OPNAME')->count())->toBe(0);

    // Sesudah dibatalkan, sesi baru boleh dibuka.
    $this->post(route('inventory.stocktakes.store'), ['organization_id' => $this->mts->id, 'title' => 'Opname ulang semester ganjil'])->assertSessionHasNoErrors();
    expect(ivoSession()->number)->toBe('OP-2026-0002');
});

function ivoScan(mixed $test, Stocktake $stocktake, string $roomId, string $code): TestResponse
{
    return $test->postJson(route('inventory.stocktakes.scan', ['stocktake' => $stocktake->id, 'room' => $roomId]), ['kode' => $code]);
}

test('IV8-4 & IV8-5 (QR): pindai label → Ada / Di ruang lain; pindai ulang tidak mengubah; barang luar sesi & QR lain ditolak', function () {
    $stocktake = ivoStart($this);
    $link = fn (Asset $asset): string => 'https://educore.test/cek/aset/'.ivoAsset($asset)->verify_token;

    ivoScan($this, $stocktake, $this->classroom->id, $link($this->laptops[0]))->assertOk()->assertJsonPath('message', 'Ada')->assertJsonPath('item.by_qr', true);
    ivoScan($this, $stocktake, $this->classroom->id, $link($this->laptops[1]))->assertOk()
        ->assertJsonPath('item.result', 'DI_RUANG_LAIN')->assertJsonPath('item.found_room_id', $this->classroom->id);

    ivoRecord($this, $stocktake, $this->classroom->id, $this->chairs, ['result' => 'ADA', 'qty_good' => '37', 'qty_minor' => '1'])->assertOk();
    ivoScan($this, $stocktake, $this->classroom->id, strtoupper((string) ivoAsset($this->chairs)->verify_token))->assertOk()->assertJsonPath('already', true);
    expect(DB::table('inv_stocktake_items')->where('id', ivoItem($stocktake, $this->chairs))->value('counted_good'))->toBe(37);

    $other = ivoAsset($this->laptops[0])->replicate(['verify_token']);
    $other->forceFill(['code' => 'U3-SMK-KOM-2026-0001', 'organization_id' => CoreFixtures::node($this->tenant, 'U3-SMK')->id])->save();
    ivoScan($this, $stocktake, $this->classroom->id, $link($other))->assertStatus(422)->assertJsonPath('field', 'kode');
    ivoScan($this, $stocktake, $this->classroom->id, 'https://educore.test/cek/'.str_repeat('a', 32))->assertStatus(422);
    ivoScan($this, $stocktake, $this->classroom->id, 'WIFI:S:sekolah;;')->assertStatus(422);

    ivoAs($this, $this->rinaUser);
    ivoScan($this, $stocktake, $this->lab->id, $link($this->projector))->assertForbidden();
    expect(DB::table('inv_stocktake_items')->where('id', ivoItem($stocktake, $this->projector))->value('result'))->toBe('BELUM');
});

test('IV-8b Beranda: petugas melihat Opname berjalan; PIC melihat lembar ruangannya sampai Selesai dihitung', function () {
    $stocktake = ivoStart($this);
    $card = fn (string $key) => fn (Assert $page) => $page->where('cards', fn ($cards) => (collect($cards)->firstWhere('key', $key)['value'] ?? 0) === 1);

    $this->get(route('dashboard'))->assertInertia($card('inventory.stocktakes_running'));

    ivoAs($this, $this->rinaUser);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.stocktake_rooms_pic')['href'] === '/sarpras/opname/'.$stocktake->id.'/ruang/'.$this->classroom->id));
    $this->post(route('inventory.stocktakes.room-done', ['stocktake' => $stocktake->id, 'room' => $this->classroom->id]), ['done' => '1'])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.stocktake_rooms_pic') === null));
});
