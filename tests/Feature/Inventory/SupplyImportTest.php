<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Stock\ManageSupplies;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Domain\Stock\Supply;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor stok awal habis pakai IV-16 (PRD-013 §20, OD-IV-69 s.d. OD-IV-72). Hari ini 27 Des 2026. Pohon Unit 1: Gedung
 * A → Gudang ATK (GA/GDG) & Gudang Kebersihan (GA/GKB), Kelas 8A. Pohon Unit 3: Gudang SMK. Pemilik stok: MTs Unit 1.
 * Katalog: Kertas HVS A4 (rim, ATK), Spidol papan (box, ATK), Sabun cair (liter, nonaktif). Spidol sudah bersaldo 4 di
 * Gudang ATK.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->atk = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);
    $this->cleaning = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GKB', 'Gudang Kebersihan', RoomType::Warehouse);
    $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smk = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $locations->create($this->tenant->id, $unit3->id, $smk->id, LocationLevel::Room, 'GDS', 'Gudang SMK', RoomType::Warehouse);

    $supplies = app(ManageSupplies::class);
    $this->paper = $supplies->create($this->tenant->id, $category('ATK'), 'Kertas HVS A4', 'rim');
    $this->marker = $supplies->create($this->tenant->id, $category('ATK'), 'Spidol papan', 'box');
    $soap = $supplies->create($this->tenant->id, $category('KBR'), 'Sabun cair', 'liter');
    $supplies->setActive($soap, false);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->adminMembership = (string) DB::table('memberships')->where('tenant_id', $this->tenant->id)->where('person_id', $this->admin->person_id)->value('id');
    app(StockLedger::class)->apply($this->tenant->id, $this->mts->id, $this->atk->id, $this->marker->id, StockMovementType::In, 4, CarbonImmutable::parse('2026-12-20'), $this->adminMembership);

    $this->actingAs($this->admin);
});

/**
 * @param  list<array<string, string>>  $rows
 */
function ivsiUpload(mixed $test, array $rows, string $date = '2024-12-31', ?string $organizationId = null): mixed
{
    $columns = ['gudang', 'nama_barang', 'kategori', 'satuan', 'jumlah', 'harga_satuan'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('inventory.supply-import.upload'), [
        'organization_id' => $organizationId ?? $test->mts->id,
        'received_on' => $date,
        'file' => UploadedFile::fake()->createWithContent('stok.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @return array<string, mixed>
 */
function ivsiPreview(mixed $test): array
{
    $preview = null;
    $test->get(route('inventory.supply-import.index'))->assertOk()->assertInertia(function (Assert $page) use (&$preview) {
        $page->component('inventory/supply-import');
        $preview = $page->toArray()['props']['preview'];
    });

    return $preview;
}

function ivsiBalance(mixed $test, string $locationId, string $supplyId): int
{
    return (int) DB::table('inv_stock_balances')->where('organization_id', $test->mts->id)->where('location_id', $locationId)->where('supply_id', $supplyId)->value('quantity');
}

test('IV16-1/8: dua gudang jadi dua penerimaan Inventarisasi awal, barang baru dibuat, tanggal 2 tahun lalu; batal mengembalikan stok', function () {
    ivsiUpload($this, [
        ['gudang' => 'ga/gdg', 'nama_barang' => 'kertas  hvs a4', 'jumlah' => '40', 'harga_satuan' => '52.000'],
        ['gudang' => 'GA/GDG', 'nama_barang' => 'Map plastik', 'kategori' => 'atk', 'satuan' => 'pcs', 'jumlah' => '250'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Map plastik', 'kategori' => 'ATK', 'satuan' => 'PCS', 'jumlah' => '10'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Kertas HVS A4', 'kategori' => 'KBR', 'satuan' => 'Rim', 'jumlah' => '2'],
    ])->assertRedirect(route('inventory.supply-import.index', ['lembaga' => $this->mts->id]))->assertSessionHasNoErrors();

    $preview = ivsiPreview($this);
    expect([$preview['ready'], $preview['warnings'], $preview['errors'], $preview['new_supplies']])->toBe([1, 3, 0, 1])
        ->and($preview['warehouses'])->toBe([
            ['path' => 'GA/GDG', 'name' => 'Gudang ATK', 'lines' => 2, 'quantity' => 290],
            ['path' => 'GA/GKB', 'name' => 'Gudang Kebersihan', 'lines' => 2, 'quantity' => 12],
        ])
        ->and($preview['rows'][0]['name'])->toBe('Kertas HVS A4')
        ->and($preview['rows'][3]['notes'][0])->toContain('kategori di file tidak dipakai');
    expect(Supply::query()->withoutGlobalScope('tenant')->count())->toBe(3);

    $this->post(route('inventory.supply-import.save'))->assertRedirect(route('inventory.stock.index', ['lembaga' => $this->mts->id]))->assertSessionHasNoErrors();

    $map = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Map plastik')->firstOrFail();
    expect($map->unit)->toBe('pcs')
        ->and(ivsiBalance($this, $this->atk->id, $this->paper->id))->toBe(40)
        ->and(ivsiBalance($this, $this->atk->id, $map->id))->toBe(250)
        ->and(ivsiBalance($this, $this->cleaning->id, $map->id))->toBe(10)
        ->and(ivsiBalance($this, $this->cleaning->id, $this->paper->id))->toBe(2);

    $receipts = Receipt::query()->withoutGlobalScope('tenant')->orderBy('created_at')->get();
    expect($receipts)->toHaveCount(2)
        ->and($receipts->map(fn (Receipt $receipt): string => $receipt->source->value)->unique()->values()->all())->toBe([AcquisitionSource::Initial->value])
        ->and($receipts[0]->received_on->toDateString())->toBe('2024-12-31')
        ->and($receipts[0]->note)->toBe('Impor stok awal');

    $movement = DB::table('inv_stock_movements')->where('supply_id', $this->paper->id)->where('location_id', $this->atk->id)->first();
    expect([$movement->type, $movement->happened_on, (int) $movement->unit_price, $movement->receipt_id])->toBe(['MASUK', '2024-12-31', 52000, $receipts->firstWhere('location_id', $this->atk->id)->id]);

    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::STOCK_IMPORTED)->count())->toBe(1)
        ->and(json_decode((string) DB::table('audit_logs')->where('action', InventoryAuditAction::STOCK_IMPORTED)->value('changes'), true))->toMatchArray(['tanggal' => '2024-12-31', 'baris' => 4, 'gudang' => 2, 'barang_baru' => 1])
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::SUPPLY_RECEIPT_CREATED)->count())->toBe(2);

    // IV16-8: penerimaan impor dibatalkan sebelum dipakai → stok kembali 0.
    $cleaningReceipt = $receipts->firstWhere('location_id', $this->cleaning->id);
    $this->post(route('inventory.receipts.void', ['receipt' => $cleaningReceipt->id]), ['reason' => 'Salah gudang'])->assertSessionHasNoErrors();
    expect(ivsiBalance($this, $this->cleaning->id, $map->id))->toBe(0)
        ->and(ivsiBalance($this, $this->cleaning->id, $this->paper->id))->toBe(0);

    // Sesudah dibatalkan, barang itu sudah punya riwayat di gudang tersebut → tidak bisa diimpor ulang.
    ivsiUpload($this, [['gudang' => 'GA/GKB', 'nama_barang' => 'Map plastik', 'jumlah' => '10']]);
    expect(ivsiPreview($this)['rows'][0]['notes'][0])->toContain('sudah pernah punya riwayat');
});

test('IV16-2..6/7: baris salah menahan seluruh impor', function () {
    ivsiUpload($this, [
        ['gudang' => 'GA/GDG', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '10'],
        ['gudang' => 'GA/GDG', 'nama_barang' => 'Spidol papan', 'jumlah' => '3'],
        ['gudang' => 'GA/GDG', 'nama_barang' => 'KERTAS HVS A4', 'jumlah' => '5'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Kertas HVS A4', 'satuan' => 'pcs', 'jumlah' => '500'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Tisu', 'satuan' => 'pak', 'jumlah' => '5'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Proyektor', 'kategori' => 'ELK', 'satuan' => 'unit', 'jumlah' => '1'],
        ['gudang' => 'GA/8A', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '1'],
        ['gudang' => 'GS/GDS', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '1'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Sabun cair', 'jumlah' => '4'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Lap', 'kategori' => 'KBR', 'satuan' => 'pcs', 'jumlah' => '0'],
        ['gudang' => 'GA/GKB', 'nama_barang' => 'Pel', 'kategori' => 'KBR', 'satuan' => 'pcs', 'jumlah' => '3'],
        ['gudang' => 'GA/GDG', 'nama_barang' => 'Pel', 'kategori' => 'KBR', 'satuan' => 'buah', 'jumlah' => '3'],
    ]);
    $preview = ivsiPreview($this);

    expect(array_column($preview['rows'], 'status'))->toBe(['ready', 'error', 'error', 'error', 'error', 'error', 'error', 'error', 'error', 'error', 'warning', 'error'])
        ->and($preview['rows'][1]['notes'][0])->toContain('sudah bersaldo 4 box')
        ->and($preview['rows'][2]['notes'][0])->toContain('baris 2')
        ->and($preview['rows'][3]['notes'][0])->toContain('"rim"')
        ->and($preview['rows'][4]['notes'][0])->toContain('kategori wajib')
        ->and($preview['rows'][6]['notes'][0])->toContain('bukan ruangan berjenis Gudang')
        ->and($preview['rows'][7]['notes'][0])->toContain('tidak ditemukan')
        ->and($preview['rows'][8]['notes'][0])->toContain('nonaktif')
        ->and($preview['rows'][9]['notes'][0])->toContain('1–1.000.000')
        ->and($preview['rows'][11]['notes'][0])->toContain('Samakan');
    expect(implode(' ', $preview['rows'][5]['notes']))->toMatch('/aset tetap|tidak dikenal/');

    $receiptsBefore = Receipt::query()->withoutGlobalScope('tenant')->count();
    $this->post(route('inventory.supply-import.save'))->assertSessionHasErrors('save');
    expect(Receipt::query()->withoutGlobalScope('tenant')->count())->toBe($receiptsBefore)
        ->and(Supply::query()->withoutGlobalScope('tenant')->count())->toBe(3)
        ->and(ivsiBalance($this, $this->atk->id, $this->paper->id))->toBe(0);
});

test('IV16-9: tanggal stok awal di masa depan / sebelum 2000 ditolak', function () {
    ivsiUpload($this, [['gudang' => 'GA/GDG', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '1']], '2026-12-28')
        ->assertSessionHasErrors(['received_on' => 'Tanggal stok awal tidak boleh di masa depan.']);
    ivsiUpload($this, [['gudang' => 'GA/GDG', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '1']], '1999-12-31')
        ->assertSessionHasErrors('received_on');
    ivsiUpload($this, [['gudang' => 'GA/GDG', 'nama_barang' => 'Kertas HVS A4', 'jumlah' => '1']], '2026-12-27')->assertSessionHasNoErrors();
});

test('IV16-10: lembaga di luar cakupan 404, tanpa izin kelola 403; template berisi gudang', function () {
    $sarpras = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($sarpras, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
    $this->actingAs($sarpras);

    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $this->get(route('inventory.supply-import.index', ['lembaga' => $unit3->id]))->assertNotFound();
    $this->get(route('inventory.supply-import.template', ['lembaga' => $unit3->id]))->assertNotFound();
    ivsiUpload($this, [['gudang' => 'GS/GDS', 'nama_barang' => 'X', 'jumlah' => '1']], '2026-12-01', $unit3->id)->assertNotFound();
    $this->get(route('inventory.supply-import.index', ['lembaga' => $this->mts->id]))->assertOk();

    $response = $this->get(route('inventory.supply-import.template', ['lembaga' => $this->mts->id]))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('template-impor-stok-awal-u1-mts.xlsx');

    $guest = User::factory()->create();
    CoreFixtures::member($guest, $this->tenant);
    $this->flushSession();
    $this->actingAs($guest);
    $this->get(route('inventory.supply-import.index'))->assertForbidden();
});
