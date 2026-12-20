<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Domain\Stock\Supply;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Barang habis pakai IV-4a (PRD-013 §8.1–§8.3). Hari ini 20 Des 2026. Pohon Unit 1: Gedung A → Gudang ATK (GDG,
 * berjenis Gudang) & Kelas 8A. Pohon Unit 3: Gedung SMK → Gudang SMK. Pemilik stok: MTs Unit 1.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->category = fn (string $code): Category => Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->warehouse = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smk = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $this->smkWarehouse = $locations->create($this->tenant->id, $unit3->id, $smk->id, LocationLevel::Room, 'GDS', 'Gudang SMK', RoomType::Warehouse);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    $this->post(route('inventory.supplies.store'), ['category_id' => ($this->category)('ATK')->id, 'name' => 'Kertas HVS A4', 'unit' => 'rim'])->assertSessionHasNoErrors();
    $this->post(route('inventory.supplies.store'), ['category_id' => ($this->category)('ATK')->id, 'name' => 'Spidol papan', 'unit' => 'box'])->assertSessionHasNoErrors();
    $this->paper = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Kertas HVS A4')->firstOrFail();
    $this->marker = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Spidol papan')->firstOrFail();
});

/**
 * @param  array<string, mixed>  $overrides
 * @param  list<array<string, mixed>>|null  $lines
 * @return array<string, mixed>
 */
function ivsPayload(mixed $test, array $overrides = [], ?array $lines = null): array
{
    return array_merge([
        'organization_id' => $test->mts->id,
        'location_id' => $test->warehouse->id,
        'received_on' => '2026-12-18',
        'source' => 'PEMBELIAN',
        'document_number' => 'INV/ATK/0091',
        'supplier' => 'Toko Sinar',
        'lines' => $lines ?? [
            ['supply_id' => $test->paper->id, 'quantity' => '20', 'unit_price' => '52000'],
            ['supply_id' => $test->marker->id, 'quantity' => '5', 'unit_price' => ''],
        ],
    ], $overrides);
}

test('katalog: nama ganda (beda huruf), kategori aset tetap ditolak; ubah; jenis kategori terpakai terkunci; tanpa izin kelola 403', function () {
    $this->post(route('inventory.supplies.store'), ['category_id' => ($this->category)('ATK')->id, 'name' => 'kertas hvs a4', 'unit' => 'rim'])
        ->assertSessionHasErrorsIn('supply', ['name' => 'kertas hvs a4 sudah ada di katalog.']);
    $this->post(route('inventory.supplies.store'), ['category_id' => ($this->category)('KOM')->id, 'name' => 'Mouse', 'unit' => 'pcs'])
        ->assertSessionHasErrorsIn('supply', ['category_id']);

    $this->patch(route('inventory.supplies.update', ['supply' => $this->marker->id]), ['category_id' => ($this->category)('ATK')->id, 'name' => 'Spidol whiteboard', 'unit' => 'box'])
        ->assertSessionHasNoErrors();
    expect($this->marker->fresh()->name)->toBe('Spidol whiteboard')
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::SUPPLY_UPDATED)->count())->toBe(1);

    // Jenis kategori tidak bisa diubah sesudah dipakai barang (PRD-013 §5.1).
    expect(fn () => app(ManageCategories::class)->update(($this->category)('ATK'), 'ATK', CategoryKind::Asset))
        ->toThrow(InventoryException::class, 'Jenis ATK tidak bisa diubah karena sudah dipakai barang.');

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.supplies.store'), ['category_id' => ($this->category)('ATK')->id, 'name' => 'Lakban', 'unit' => 'roll'])->assertForbidden();
});

test('IV4-1: terima 20 rim + 5 box ke Gudang ATK → saldo, kartu stok, detail penerimaan, audit', function () {
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this))->assertRedirect()->assertSessionHasNoErrors();

    $receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
    $balance = DB::table('inv_stock_balances')->where('supply_id', $this->paper->id)->first();
    expect($receipt->kind->value)->toBe('HABIS_PAKAI')
        ->and((int) $balance->quantity)->toBe(20)
        ->and($balance->location_id)->toBe($this->warehouse->id)
        ->and(DB::table('inv_stock_movements')->where('receipt_id', $receipt->id)->orderBy('quantity')->pluck('quantity')->all())->toBe([5, 20])
        ->and(DB::table('inv_assets')->count())->toBe(0);

    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::SUPPLY_RECEIPT_CREATED)->first();
    expect(json_decode((string) $audit->changes, true))->toMatchArray(['baris' => 2, 'jumlah' => 25, 'gudang' => 'Gudang ATK']);

    $this->get(route('inventory.receipts.show', ['receipt' => $receipt->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receipt.kind', 'HABIS_PAKAI')
        ->has('supplyLines', 2)
        ->where('supplyLines.0.supply', 'Kertas HVS A4')
        ->where('supplyLines.0.unit_price', 52000)
        ->has('assets', 0));
    $this->get(route('inventory.receipts.index'))->assertInertia(fn (Assert $page) => $page
        ->where('receipts.0.kind_label', 'Habis pakai')->where('receipts.0.items', 2)->where('receipts.0.value', 1040000));

    $this->get(route('inventory.stock.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/stock/index')
        ->has('stock', 2)
        ->where('stock.0.supply', 'Kertas HVS A4')
        ->where('stock.0.quantity', 20)
        ->where('stock.0.warehouse', 'Gudang ATK')
        ->has('catalog', 2));
    $this->get(route('inventory.stock.card', ['balance' => $balance->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/stock/card')
        ->where('balance.quantity', 20)
        ->has('movements', 1)
        ->where('movements.0.type_label', 'Masuk')
        ->where('movements.0.balance_after', 20));
});

test('IV4-2: ke ruangan bukan gudang, gudang pohon lembaga lain, barang ganda, barang nonaktif ditolak; tidak ada yang tersimpan', function () {
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this, ['location_id' => $this->classroom->id]))
        ->assertSessionHasErrors(['location_id' => 'Kelas 8A bukan gudang. Barang habis pakai disimpan di ruangan berjenis Gudang.']);
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this, ['location_id' => $this->smkWarehouse->id]))
        ->assertSessionHasErrors('location_id');
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this, [], [
        ['supply_id' => $this->paper->id, 'quantity' => '2'],
        ['supply_id' => $this->paper->id, 'quantity' => '3'],
    ]))->assertSessionHasErrors(['lines.1.supply_id']);
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this, ['document_number' => '']))->assertSessionHasErrors('document_number');

    $this->post(route('inventory.supplies.status', ['supply' => $this->marker->id]), ['active' => '0'])->assertSessionHasNoErrors();
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this))->assertSessionHasErrors(['lines.1.supply_id' => 'Spidol papan nonaktif di katalog.']);

    expect(DB::table('inv_receipts')->count())->toBe(0)
        ->and(DB::table('inv_stock_movements')->count())->toBe(0);
});

test('IV4-3 & IV4-5: saldo tidak pernah minus; batal penerimaan ditolak bila sudah terpakai, boleh bila belum', function () {
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this))->assertSessionHasNoErrors();
    $receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
    $actor = (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id');
    $ledger = app(StockLedger::class);
    $out = fn (int $quantity) => DB::transaction(fn () => $ledger->apply($this->tenant->id, $this->mts->id, $this->warehouse->id, $this->paper->id, StockMovementType::Out, -$quantity, CarbonImmutable::parse('2026-12-19'), $actor, label: 'Kertas HVS A4', unit: 'rim'));

    // IV4-3: 25 rim dari saldo 20 ditolak.
    expect(fn () => $out(25))->toThrow(InventoryException::class, 'Stok Kertas HVS A4 di gudang ini tinggal 20 rim; tidak cukup.');
    // Database juga menolak saldo minus (savepoint agar transaksi test tidak ikut batal).
    expect(fn () => DB::transaction(fn () => DB::table('inv_stock_balances')->where('supply_id', $this->paper->id)->update(['quantity' => -1])))->toThrow(Exception::class);

    // IV4-5: sesudah 15 rim keluar, penerimaan tidak bisa dibatalkan.
    $out(15);
    $this->post(route('inventory.receipts.void', ['receipt' => $receipt->id]), ['reason' => 'Salah gudang'])
        ->assertSessionHasErrorsIn("void-{$receipt->id}", ['reason']);
    expect($receipt->fresh()->isVoided())->toBeFalse();

    // Penerimaan lain yang belum terpakai: boleh dibatalkan, stok kembali.
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this, ['document_number' => 'INV/ATK/0092'], [['supply_id' => $this->marker->id, 'quantity' => '3']]))->assertSessionHasNoErrors();
    $second = Receipt::query()->withoutGlobalScope('tenant')->where('document_number', 'INV/ATK/0092')->firstOrFail();
    $this->post(route('inventory.receipts.void', ['receipt' => $second->id]), ['reason' => 'Nota ganda'])->assertSessionHasNoErrors();

    expect($second->fresh()->isVoided())->toBeTrue()
        ->and((int) DB::table('inv_stock_balances')->where('supply_id', $this->marker->id)->value('quantity'))->toBe(5)
        ->and(DB::table('inv_stock_movements')->where('receipt_id', $second->id)->where('type', 'BATAL_MASUK')->value('quantity'))->toBe(-3);
});

test('hak lihat stok: lembaga lain tidak melihat, PIC gudang melihat gudangnya saja', function () {
    $this->post(route('inventory.receipts.store-supplies'), ivsPayload($this))->assertSessionHasNoErrors();
    $balance = (string) DB::table('inv_stock_balances')->where('supply_id', $this->paper->id)->value('id');

    // PIC Gudang ATK (pegawai biasa, tanpa izin inventaris).
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $pic = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: 'Rina Kartika', gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $this->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->warehouse->id, $pic, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
    $user = User::factory()->create(['person_id' => DB::table('memberships')->where('id', $pic)->value('person_id')]);

    $this->flushSession();
    $this->actingAs($user);
    $this->get(route('inventory.stock.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('stock', 2)->where('canManage', false));
    $this->get(route('inventory.stock.card', ['balance' => $balance]))->assertOk();

    // Kepala SMK (Unit 3): tidak melihat stok MTs Unit 1.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.stock.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('stock', 0));
    $this->get(route('inventory.stock.card', ['balance' => $balance]))->assertNotFound();
});
