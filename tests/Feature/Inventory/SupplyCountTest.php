<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Application\Notification\EmailNotice;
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
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\Supply;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Hitung stok barang habis pakai IV-11 (PRD-013 §15, OD-IV-49 s.d. OD-IV-52).
 *
 * Jumat 25 Des 2026. Gudang ATK & Gudang Kebersihan (pohon Unit 1), stok milik MTs Unit 1: HVS 20 rim, Tinta 5 botol,
 * Spidol (katalog, saldo 0). Petugas: Admin Yayasan & Sari (Admin Sarpras MTs). Rina = PIC Gudang ATK.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $atk = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'ATK')->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->warehouse = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);
    $this->other = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDK', 'Gudang Kebersihan', RoomType::Warehouse);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->supply = [];

    foreach (['HVS' => 'rim', 'Tinta' => 'botol', 'Spidol' => 'pcs'] as $name => $unit) {
        $this->post(route('inventory.supplies.store'), ['category_id' => $atk->id, 'name' => $name, 'unit' => $unit])->assertSessionHasNoErrors();
        $this->supply[$name] = Supply::query()->withoutGlobalScope('tenant')->where('name', $name)->value('id');
    }

    $this->post(route('inventory.receipts.store-supplies'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->warehouse->id, 'received_on' => '2026-12-20', 'source' => 'HIBAH',
        'lines' => [['supply_id' => $this->supply['HVS'], 'quantity' => '20'], ['supply_id' => $this->supply['Tinta'], 'quantity' => '5']],
    ])->assertSessionHasNoErrors();

    $this->sari = User::factory()->create(['email' => 'sari@educore.test']);
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sari, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = fn (string $name): string => app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $this->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
    $rina = $employee('Rina Kartika');
    $this->rina = User::factory()->create(['email' => 'rina@educore.test', 'person_id' => DB::table('memberships')->where('id', $rina)->value('person_id')]);
    $dewi = $employee('Dewi Lestari');
    $this->dewi = User::factory()->create(['email' => 'dewi@educore.test', 'person_id' => DB::table('memberships')->where('id', $dewi)->value('person_id')]);
    $adminMembership = (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id');
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->warehouse->id, $rina, '2026-12-01', null, $adminMembership);
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->other->id, $dewi, '2026-12-01', null, $adminMembership);
    $this->flushSession();
});

function ivgAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivgStart(mixed $test, ?string $warehouse = null): string
{
    ivgAs($test, $test->sari);
    $test->post(route('inventory.supply-counts.store'), ['organization_id' => $test->mts->id, 'warehouse_id' => $warehouse ?? $test->warehouse->id, 'note' => ''])
        ->assertSessionHasNoErrors();

    return (string) DB::table('inv_supply_counts')->orderByDesc('created_at')->value('id');
}

function ivgItem(string $countId, string $supplyId): string
{
    return (string) DB::table('inv_supply_count_items')->where('count_id', $countId)->where('supply_id', $supplyId)->value('id');
}

function ivgRecord(mixed $test, string $countId, string $supplyId, string $quantity): void
{
    $test->postJson(route('inventory.supply-counts.record', ['count' => $countId, 'item' => ivgItem($countId, $supplyId)]), ['counted_qty' => $quantity, 'note' => ''])->assertOk();
}

function ivgBalance(mixed $test, string $supplyId): int
{
    return (int) DB::table('inv_stock_balances')->where('location_id', $test->warehouse->id)->where('supply_id', $supplyId)->value('quantity');
}

test('IV11-1 & IV11-2: sesi berisi barang bersaldo; sesi kedua gudang yang sama ditolak, gudang lain boleh', function () {
    $count = ivgStart($this);

    expect(DB::table('inv_supply_counts')->value('number'))->toBe('HS-2026-0001')
        ->and(DB::table('inv_supply_count_items')->where('count_id', $count)->count())->toBe(2)
        ->and(ivgItem($count, $this->supply['Spidol']))->toBe('');

    $this->post(route('inventory.supply-counts.store'), ['organization_id' => $this->mts->id, 'warehouse_id' => $this->warehouse->id])
        ->assertSessionHasErrors(['warehouse_id' => 'Masih ada sesi hitung stok berjalan untuk Gudang ATK. Tutup atau batalkan dulu.'], null, 'supply-count');
    ivgStart($this, $this->other->id);
    expect(DB::table('inv_supply_counts')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'inventory.supply_count_started')->count())->toBe(2);

    $this->get(route('inventory.stock.index', ['tab' => 'hitung']))
        ->assertInertia(fn (Assert $page) => $page->has('counts', 2)->has('countOwners', 1));
});

test('IV11-3 & IV11-4: PIC gudang mengisi lembar tanpa saldo sistem; PIC gudang lain & pegawai lain tidak', function () {
    $count = ivgStart($this);

    ivgAs($this, $this->rina);
    $this->get(route('inventory.supply-counts.sheet', ['count' => $count]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/supply-counts/sheet')
            ->has('items', 2)
            ->missing('items.0.system_qty')
            ->missing('items.0.difference')
            ->missing('review'));
    $response = $this->postJson(route('inventory.supply-counts.record', ['count' => $count, 'item' => ivgItem($count, $this->supply['HVS'])]), ['counted_qty' => '18', 'note' => 'Rak atas'])
        ->assertOk();
    expect($response->json('item'))->not->toHaveKey('system_qty')
        ->and((int) DB::table('inv_supply_count_items')->where('id', ivgItem($count, $this->supply['HVS']))->value('system_qty'))->toBe(20);

    // PIC melihat detail tanpa tinjauan saldo selama berjalan.
    $this->get(route('inventory.supply-counts.show', ['count' => $count]))->assertInertia(fn (Assert $page) => $page->where('review', null)->where('canFill', true));
    $this->post(route('inventory.supply-counts.close', ['count' => $count]))->assertForbidden();

    ivgAs($this, $this->dewi);
    $this->get(route('inventory.supply-counts.sheet', ['count' => $count]))->assertNotFound();
    $this->postJson(route('inventory.supply-counts.record', ['count' => $count, 'item' => ivgItem($count, $this->supply['HVS'])]), ['counted_qty' => '1'])->assertNotFound();
});

test('IV11-5 & IV11-6: selisih terhadap saldo saat diisi; tambah barang; yang belum dihitung tidak berubah', function () {
    $count = ivgStart($this);
    ivgRecord($this, $count, $this->supply['HVS'], '18');

    // 3 rim keluar sesudah HVS dihitung → saldo 17.
    $this->post(route('inventory.issues.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->warehouse->id, 'issued_on' => '2026-12-25',
        'recipient_name' => 'Panitia', 'purpose' => 'Kegiatan akhir tahun', 'lines' => [['supply_id' => $this->supply['HVS'], 'quantity' => '3']],
    ])->assertSessionHasNoErrors();

    $this->post(route('inventory.supply-counts.add', ['count' => $count]), ['supply_id' => $this->supply['Spidol']])->assertSessionHasNoErrors();
    ivgRecord($this, $count, $this->supply['Spidol'], '4');
    $this->postJson(route('inventory.supply-counts.record', ['count' => $count, 'item' => ivgItem($count, $this->supply['HVS'])]), ['counted_qty' => 'abc'])
        ->assertStatus(422)->assertJson(['message' => 'Jumlah fisik harus bilangan bulat 0–1.000.000.']);

    $this->get(route('inventory.supply-counts.show', ['count' => $count]))
        ->assertInertia(fn (Assert $page) => $page->has('review', 3)->where('review', fn ($rows) => collect($rows)->firstWhere('supply', 'HVS')['after'] === 15));

    $this->post(route('inventory.supply-counts.close', ['count' => $count]))->assertSessionHasNoErrors();

    expect(ivgBalance($this, $this->supply['HVS']))->toBe(15)
        ->and(ivgBalance($this, $this->supply['Spidol']))->toBe(4)
        ->and(ivgBalance($this, $this->supply['Tinta']))->toBe(5)
        ->and(DB::table('inv_stock_movements')->where('type', 'PENYESUAIAN')->where('supply_count_id', $count)->orderBy('quantity')->pluck('quantity')->all())->toBe([-2, 4])
        ->and(DB::table('inv_supply_counts')->where('id', $count)->value('status'))->toBe('DITUTUP');

    // Kartu stok & rekap habis pakai.
    $balance = (string) DB::table('inv_stock_balances')->where('location_id', $this->warehouse->id)->where('supply_id', $this->supply['HVS'])->value('id');
    $this->get(route('inventory.stock.card', ['balance' => $balance]))
        ->assertInertia(fn (Assert $page) => $page->where('movements.0.type_label', 'Penyesuaian opname')->where('movements.0.supply_count.number', 'HS-2026-0001'));
    $this->get(route('inventory.reports.supplies', ['bulan' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.adjust', 2)
            ->where('report.rows', fn ($rows) => collect($rows)->firstWhere('supply', 'HVS')['closing'] === 15));

    // Sesudah ditutup: lembar tertutup, isian ditolak.
    $this->get(route('inventory.supply-counts.sheet', ['count' => $count]))->assertNotFound();
    $this->postJson(route('inventory.supply-counts.record', ['count' => $count, 'item' => ivgItem($count, $this->supply['HVS'])]), ['counted_qty' => '1'])
        ->assertStatus(422);
});

test('IV11-7: penyesuaian kurang yang membuat saldo minus dibatasi sampai 0', function () {
    $count = ivgStart($this);
    ivgRecord($this, $count, $this->supply['Tinta'], '1'); // saldo saat itu 5 → selisih −4

    $this->post(route('inventory.issues.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->warehouse->id, 'issued_on' => '2026-12-25',
        'recipient_name' => 'Panitia', 'purpose' => 'Kegiatan akhir tahun', 'lines' => [['supply_id' => $this->supply['Tinta'], 'quantity' => '3']],
    ])->assertSessionHasNoErrors();

    $this->post(route('inventory.supply-counts.close', ['count' => $count]))->assertSessionHasNoErrors();
    expect(ivgBalance($this, $this->supply['Tinta']))->toBe(0)
        ->and((bool) DB::table('inv_supply_count_items')->where('id', ivgItem($count, $this->supply['Tinta']))->value('capped'))->toBeTrue()
        ->and((int) DB::table('inv_supply_count_items')->where('id', ivgItem($count, $this->supply['Tinta']))->value('adjustment'))->toBe(-2);
});

test('IV11-8: penyesuaian menurunkan saldo ke ≤ minimum → Menipis + satu email', function () {
    $balance = (string) DB::table('inv_stock_balances')->where('location_id', $this->warehouse->id)->where('supply_id', $this->supply['HVS'])->value('id');
    ivgAs($this, $this->sari);
    $this->post(route('inventory.stock.minimum', ['balance' => $balance]), ['minimum' => '10'])->assertSessionHasNoErrors();
    $count = ivgStart($this);
    ivgRecord($this, $count, $this->supply['HVS'], '8');

    Notification::fake();
    $this->post(route('inventory.supply-counts.close', ['count' => $count]))->assertSessionHasNoErrors();

    expect(ivgBalance($this, $this->supply['HVS']))->toBe(8)
        ->and(DB::table('inv_stock_balances')->where('id', $balance)->value('low_notified_at'))->not->toBeNull();
    Notification::assertSentOnDemand(EmailNotice::class);
});

test('IV11-9: kepala tidak bisa menutup; batal wajib alasan; batal tanpa perubahan stok', function () {
    $count = ivgStart($this);
    ivgRecord($this, $count, $this->supply['HVS'], '3');

    $kepala = DevAccounts::user('kepala.unit1');
    ivgAs($this, $kepala);
    $this->get(route('inventory.supply-counts.show', ['count' => $count]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('review', null));
    $this->post(route('inventory.supply-counts.close', ['count' => $count]))->assertForbidden();

    ivgAs($this, $this->sari);
    $this->post(route('inventory.supply-counts.cancel', ['count' => $count]), ['reason' => 'x'])
        ->assertSessionHasErrors(['reason' => 'Alasan pembatalan 5–300 karakter.'], null, 'supply-count-cancel');
    $this->post(route('inventory.supply-counts.cancel', ['count' => $count]), ['reason' => 'Salah pilih gudang'])->assertSessionHasNoErrors();

    expect(DB::table('inv_supply_counts')->where('id', $count)->value('status'))->toBe('DIBATALKAN')
        ->and(ivgBalance($this, $this->supply['HVS']))->toBe(20)
        ->and(DB::table('inv_stock_movements')->where('type', 'PENYESUAIAN')->count())->toBe(0);
});

test('Beranda: petugas melihat Hitung stok berjalan; PIC gudang melihat lembarnya sampai Selesai dihitung', function () {
    $count = ivgStart($this);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->contains('key', 'inventory.supply_counts_running')));

    ivgAs($this, $this->rina);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.supply_counts_pic')['href'] === "/sarpras/hitung-stok/{$count}/lembar"));
    $this->post(route('inventory.supply-counts.done', ['count' => $count]), ['done' => true])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => ! collect($cards)->contains('key', 'inventory.supply_counts_pic')));
});
