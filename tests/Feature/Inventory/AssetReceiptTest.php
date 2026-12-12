<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Aset tetap & penerimaan barang IV-2a (PRD-013 §6.1–§6.4).
 *
 * Data uji (hari ini 12 Des 2026): kategori contoh; pohon Unit 1: Gedung A → Lantai 2 → Kelas 8A & Lab IPA;
 * pohon Unit 3: Gedung SMK → Bengkel. Barang milik MTs Unit 1 (U1-MTS).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->category = fn (string $code): Category => Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $this->unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $floor = $locations->create($this->tenant->id, $this->unit1->id, $building->id, LocationLevel::Floor, 'L2', 'Lantai 2', null);
    $this->floor = $floor;
    $this->room = $locations->create($this->tenant->id, $this->unit1->id, $floor->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->lab = $locations->create($this->tenant->id, $this->unit1->id, $floor->id, LocationLevel::Room, 'LAB', 'Lab IPA', RoomType::Lab);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smk = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $this->workshop = $locations->create($this->tenant->id, $unit3->id, $smk->id, LocationLevel::Room, 'BKL', 'Bengkel', RoomType::Workshop);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
});

/**
 * @param  array<string, mixed>  $overrides
 * @param  list<array<string, mixed>>|null  $lines
 * @return array<string, mixed>
 */
function ivaPayload(mixed $test, array $overrides = [], ?array $lines = null): array
{
    return array_merge([
        'organization_id' => $test->mts->id,
        'location_id' => $test->room->id,
        'received_on' => '2026-12-10',
        'source' => 'PEMBELIAN',
        'document_number' => 'INV/2026/12-0441',
        'supplier' => 'CV Sinar Komputindo',
        'lines' => $lines ?? [
            ['category_id' => ($test->category)('KOM')->id, 'name' => 'Laptop Asus Vivobook 14', 'tracking' => 'UNIT', 'quantity' => '3', 'unit_value' => '7.850.000', 'serials' => ['SN-1', 'SN-2', ''], 'condition' => 'BAIK'],
            ['category_id' => ($test->category)('FUR')->id, 'name' => 'Kursi lipat', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '185000', 'qty_minor' => '2', 'qty_major' => ''],
        ],
    ], $overrides);
}

function ivaEmployee(mixed $test, string $name): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $test->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
}

test('penerimaan: 3 laptop per unit + 40 kursi kolektif → 4 barang dengan kode berurutan (IV2-1)', function () {
    Storage::fake('local');

    $this->post(route('inventory.receipts.store'), ivaPayload($this) + ['file' => UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n%uji\n")])
        ->assertRedirect()->assertSessionHasNoErrors();

    $receipt = Receipt::query()->sole();
    $assets = Asset::query()->orderBy('code')->get();

    expect($assets)->toHaveCount(4)
        ->and($assets->pluck('code')->all())->toBe(['U1-MTS-FUR-2026-0001', 'U1-MTS-KOM-2026-0001', 'U1-MTS-KOM-2026-0002', 'U1-MTS-KOM-2026-0003'])
        ->and($receipt->file_name)->toBe('nota.pdf');

    $laptops = $assets->where('category_id', ($this->category)('KOM')->id)->values();
    expect($laptops->pluck('serial_number')->all())->toBe(['SN-1', 'SN-2', null])
        ->and($laptops[0]->unit_value)->toBe(7850000)
        ->and($laptops[0]->quantity())->toBe(1);

    $chairs = $assets->firstWhere('tracking.value', 'KOLEKTIF');
    expect($chairs->quantity())->toBe(40)->and($chairs->qty_good)->toBe(38)->and($chairs->qty_minor)->toBe(2)
        ->and(DB::table('inv_asset_events')->where('type', 'DITERIMA')->count())->toBe(4);

    // Penerimaan kedua di tahun yang sama melanjutkan nomor.
    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [
        ['category_id' => ($this->category)('KOM')->id, 'name' => 'PC', 'tracking' => 'UNIT', 'quantity' => '1'],
    ]))->assertSessionHasNoErrors();
    expect(Asset::query()->where('name', 'PC')->value('code'))->toBe('U1-MTS-KOM-2026-0004');

    $this->get(route('inventory.receipts.show', ['receipt' => $receipt->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/receipts/show')->has('assets', 4)->where('canManage', true));
});

test('kode barang: pesanan nomor berurutan tanpa kembar (IV2-2)', function () {
    $codes = app(AssetCodes::class);
    $first = $codes->reserve($this->tenant->id, 'U1-MTS', 'ELK', 2026, 2);
    $second = $codes->reserve($this->tenant->id, 'U1-MTS', 'ELK', 2026, 3);

    expect($first)->toBe(['U1-MTS-ELK-2026-0001', 'U1-MTS-ELK-2026-0002'])
        ->and($second)->toBe(['U1-MTS-ELK-2026-0003', 'U1-MTS-ELK-2026-0004', 'U1-MTS-ELK-2026-0005'])
        ->and($codes->reserve($this->tenant->id, 'U1-MTS', 'ELK', 2027, 1))->toBe(['U1-MTS-ELK-2027-0001']);
});

test('penerimaan: kategori habis pakai/nonaktif, lantai, ruangan nonaktif, ruangan pohon lain ditolak (IV2-3, IV2-4)', function () {
    $line = fn (string $category, array $extra = []): array => array_merge(['category_id' => ($this->category)($category)->id, 'name' => 'Barang', 'tracking' => 'UNIT', 'quantity' => '1'], $extra);

    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [$line('ATK')]))->assertSessionHasErrors(['lines.0.category_id']);

    app(ManageCategories::class)->setActive(($this->category)('AUD'), false);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [$line('ELK'), $line('AUD')]))->assertSessionHasErrors(['lines.1.category_id']);

    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['location_id' => $this->floor->id], [$line('ELK')]))->assertSessionHasErrors(['location_id']);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['location_id' => $this->workshop->id], [$line('ELK')]))->assertSessionHasErrors(['location_id']);

    app(ManageLocations::class)->setActive($this->lab, false);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['location_id' => $this->lab->id], [$line('ELK')]))->assertSessionHasErrors(['location_id']);

    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['document_number' => ''], [$line('ELK')]))->assertSessionHasErrors(['document_number']);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['received_on' => '2026-12-13'], [$line('ELK')]))->assertSessionHasErrors(['received_on']);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [$line('ELK', ['tracking' => 'KOLEKTIF', 'quantity' => '5', 'qty_minor' => '4', 'qty_major' => '2'])]))->assertSessionHasErrors(['lines.0.qty_minor']);
    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [$line('ELK', ['quantity' => '201'])]))->assertSessionHasErrors(['lines.0.quantity']);

    expect(Receipt::query()->count())->toBe(0)->and(Asset::query()->count())->toBe(0);
});

test('aset: database menolak jumlah kondisi yang tidak sah dan barang di luar ruangan (IV2-5)', function () {
    $this->post(route('inventory.receipts.store'), ivaPayload($this))->assertSessionHasNoErrors();
    $unit = Asset::query()->where('tracking', 'UNIT')->firstOrFail();
    $collective = Asset::query()->where('tracking', 'KOLEKTIF')->firstOrFail();

    expect(fn () => DB::transaction(fn () => DB::table('inv_assets')->where('id', $unit->id)->update(['qty_good' => 2])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('inv_assets')->where('id', $collective->id)->update(['qty_good' => 1, 'qty_minor' => 0])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('inv_assets')->where('id', $collective->id)->update(['serial_number' => 'X'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('inv_assets')->where('id', $unit->id)->update(['location_id' => $this->floor->id])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('inv_asset_events')->where('asset_id', $unit->id)->delete()))->toThrow(QueryException::class);
});

test('batalkan penerimaan: barang jadi Dibatalkan, hilang dari daftar aktif, kode tidak dipakai ulang (IV2-6)', function () {
    $this->post(route('inventory.receipts.store'), ivaPayload($this))->assertSessionHasNoErrors();
    $receipt = Receipt::query()->sole();

    $this->post(route('inventory.receipts.void', ['receipt' => $receipt->id]), ['reason' => 'x'])
        ->assertSessionHasErrorsIn("void-{$receipt->id}", ['reason']);
    $this->post(route('inventory.receipts.void', ['receipt' => $receipt->id]), ['reason' => 'Salah ruangan penerimaan'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($receipt->refresh()->isVoided())->toBeTrue()
        ->and(Asset::query()->where('status', 'DIBATALKAN')->count())->toBe(4);

    $this->get(route('inventory.assets.index'))->assertInertia(fn (Assert $page) => $page->has('assets', 0)->where('summary.count', 0));
    $this->get(route('inventory.assets.index', ['status' => 'semua']))->assertInertia(fn (Assert $page) => $page->has('assets', 4));

    $this->post(route('inventory.receipts.store'), ivaPayload($this, [], [
        ['category_id' => ($this->category)('KOM')->id, 'name' => 'Laptop pengganti', 'tracking' => 'UNIT', 'quantity' => '1'],
    ]))->assertSessionHasNoErrors();
    expect(Asset::query()->where('name', 'Laptop pengganti')->value('code'))->toBe('U1-MTS-KOM-2026-0004');
});

test('aset: daftar dengan saringan, ubah data, koreksi kondisi tercatat di riwayat', function () {
    $this->post(route('inventory.receipts.store'), ivaPayload($this))->assertSessionHasNoErrors();
    $laptop = Asset::query()->where('code', 'U1-MTS-KOM-2026-0001')->firstOrFail();
    $chairs = Asset::query()->where('tracking', 'KOLEKTIF')->firstOrFail();

    $this->get(route('inventory.assets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/assets/index')
        ->has('assets', 4)
        ->where('summary.value', 3 * 7850000 + 40 * 185000)
        ->where('assets.0.location', 'Gedung A › Lantai 2 › Kelas 8A'));
    $this->get(route('inventory.assets.index', ['q' => 'sn-2']))->assertInertia(fn (Assert $page) => $page->has('assets', 1));
    $this->get(route('inventory.assets.index', ['kondisi' => 'RUSAK_RINGAN']))->assertInertia(fn (Assert $page) => $page->has('assets', 1));
    $this->get(route('inventory.assets.index', ['lokasi' => $this->floor->id]))->assertInertia(fn (Assert $page) => $page->has('assets', 4));
    $this->get(route('inventory.assets.index', ['lokasi' => $this->lab->id]))->assertInertia(fn (Assert $page) => $page->has('assets', 0));

    $this->patch(route('inventory.assets.update', ['asset' => $laptop->id]), [
        'name' => 'Laptop Asus Vivobook 14 X1404', 'brand_model' => 'Asus', 'serial_number' => 'SN-1A', 'specification' => 'i5, 8 GB',
        'category_id' => ($this->category)('ELK')->id, 'acquisition_source' => 'HIBAH', 'unit_value' => '7.500.000',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $laptop->refresh();
    expect($laptop->code)->toBe('U1-MTS-KOM-2026-0001')->and($laptop->unit_value)->toBe(7500000)->and($laptop->serial_number)->toBe('SN-1A');

    $this->post(route('inventory.assets.condition', ['asset' => $chairs->id]), ['qty_minor' => '1', 'qty_major' => '3', 'reason' => 'Salah hitung saat terima'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($chairs->refresh()->qty_good)->toBe(36)->and($chairs->qty_major)->toBe(3);
    $this->post(route('inventory.assets.condition', ['asset' => $laptop->id]), ['condition' => 'RUSAK_RINGAN', 'reason' => 'Layar tergores sejak diterima'])
        ->assertSessionHasNoErrors();
    expect($laptop->refresh()->qty_minor)->toBe(1);

    $this->get(route('inventory.assets.show', ['asset' => $laptop->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/assets/show')
        ->where('canManage', true)
        ->has('history', 3)
        ->where('history.0.type', 'KOREKSI_KONDISI'));
});

test('hak lihat: PIC melihat barang ruangannya saja; lembaga lain 404 (IV2-7, IV2-10)', function () {
    $this->post(route('inventory.receipts.store'), ivaPayload($this))->assertSessionHasNoErrors();
    $this->post(route('inventory.receipts.store'), ivaPayload($this, ['location_id' => $this->lab->id], [
        ['category_id' => ($this->category)('LAB')->id, 'name' => 'Mikroskop', 'tracking' => 'UNIT', 'quantity' => '1'],
    ]))->assertSessionHasNoErrors();
    $microscope = Asset::query()->where('name', 'Mikroskop')->firstOrFail();
    $laptop = Asset::query()->where('code', 'U1-MTS-KOM-2026-0001')->firstOrFail();

    $pic = ivaEmployee($this, 'Rina Kartika');
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->room->id, $pic, '2026-12-01', null, DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
    $user = User::factory()->create(['person_id' => DB::table('memberships')->where('id', $pic)->value('person_id')]);
    $this->flushSession();
    $this->actingAs($user);

    $this->get(route('inventory.assets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('assets', 4)->where('canReceive', false)->where('inventory.roomPic', true));
    $this->get(route('inventory.assets.show', ['asset' => $laptop->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('inventory.assets.show', ['asset' => $microscope->id]))->assertNotFound();
    $this->patch(route('inventory.assets.update', ['asset' => $laptop->id]), ['name' => 'X', 'category_id' => ($this->category)('KOM')->id, 'acquisition_source' => 'PEMBELIAN'])->assertNotFound();

    // Kepala SMK (Unit 3) tidak melihat barang MTs Unit 1.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.assets.show', ['asset' => $laptop->id]))->assertNotFound();
    $this->get(route('inventory.assets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('assets', 0)->where('inventory.roomPic', false));
    $this->post(route('inventory.receipts.store'), ivaPayload($this))->assertNotFound();
});
