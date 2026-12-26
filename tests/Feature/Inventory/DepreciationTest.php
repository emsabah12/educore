<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Finance\Domain\Ledger\JournalSource;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Depreciation\DepreciationSchedule;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Penyusutan & nilai buku IV-14a (PRD-013 §18.2–18.3, §18.7). Barang MTs diterima 10 Des 2026; hari ini 5 Feb 2027,
 * jadi nilai buku dihitung s.d. akhir Januari 2027 (penyusutan pertama = Januari).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->category = fn (string $code): Category => Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $room = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $room->id, 'received_on' => '2026-12-10', 'source' => 'HIBAH',
        'lines' => [
            ['category_id' => ($this->category)('KOM')->id, 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '7200000'],
            ['category_id' => ($this->category)('ELK')->id, 'name' => 'Proyektor', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '8000000'],
            ['category_id' => ($this->category)('FUR')->id, 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '350000'],
            ['category_id' => ($this->category)('KOM')->id, 'name' => 'Mouse lama', 'tracking' => 'UNIT', 'quantity' => '1'],
        ],
    ])->assertSessionHasNoErrors();
    $this->asset = fn (string $name): Asset => Asset::query()->withoutGlobalScope('tenant')->where('name', $name)->firstOrFail();

    $this->travelTo(CarbonImmutable::parse('2027-02-05 09:00:00', BusinessClock::timezone()));
});

function ivuBook(mixed $test, Asset $asset): mixed
{
    return $test->get(route('inventory.assets.show', ['asset' => $asset->id]))->assertOk();
}

test('IV14-1: laptop Rp7.200.000 Komputer garis lurus 4 th → Januari Rp150.000, nilai buku Rp7.050.000', function () {
    ivuBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.method', 'GARIS_LURUS')->where('bookValue.life_months', 48)->where('bookValue.inherited', true)
        ->where('bookValue.accumulated', 150000)->where('bookValue.book', 7050000)->where('bookValue.monthly', 150000)
        ->where('bookValue.months_left', 47)->where('bookValue.through', '2027-01')
        ->where('bookValue.history', [['month' => '2027-01', 'amount' => 150000, 'processed' => false]])
        ->where('canSetDepreciation', true));

    // Daftar aset & ekspor memuat nilai buku.
    $this->get(route('inventory.assets.index'))->assertInertia(fn (Assert $page) => $page
        ->where('assets', fn ($rows) => collect($rows)->firstWhere('name', 'Laptop guru')['book_value'] === 7050000
            && collect($rows)->firstWhere('name', 'Mouse lama')['book_value'] === null));
    $response = $this->get(route('inventory.assets.export'))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'ivu').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    $header = array_search('Nilai buku (Rp)', $rows[0], true);
    $laptop = collect($rows)->first(fn (array $row): bool => ($row[1] ?? null) === 'Laptop guru');
    expect($header)->not->toBeFalse()->and((int) $laptop[$header])->toBe(7050000);
});

test('IV14-2 & IV14-3: proyektor saldo menurun 4 th → Rp333.333/bulan; 40 kursi Furnitur 8 th dihitung per satuan', function () {
    $this->post(route('inventory.categories.depreciation', ['category' => ($this->category)('ELK')->id]), ['method' => 'SALDO_MENURUN', 'life_years' => '4'])
        ->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::DEPRECIATION_SETTINGS_SET)->count())->toBe(1);

    ivuBook($this, ($this->asset)('Proyektor'))->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.method', 'SALDO_MENURUN')->where('bookValue.accumulated', 333333)->where('bookValue.monthly', 333333));
    ivuBook($this, ($this->asset)('Kursi siswa'))->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.life_months', 96)->where('bookValue.cost', 14000000)->where('bookValue.accumulated', 3645 * 40));
});

test('mesin hitung: garis lurus habis tepat di residu; saldo menurun menghabiskan sisa di 12 bulan terakhir; tahun buku Juli', function () {
    $start = DepreciationSchedule::index(2027, 1);
    $straight = DepreciationSchedule::run(1000000, 100000, DepreciationMethod::StraightLine, 36, $start, $start + 40, 1);
    expect($straight['accumulated'])->toBe(900000)->and($straight['months_done'])->toBe(36)->and(count($straight['amounts']))->toBe(36);

    $declining = DepreciationSchedule::run(8000000, 0, DepreciationMethod::DecliningBalance, 48, $start, $start + 60, 1);
    expect($declining['amounts'][$start])->toBe(333333)
        ->and($declining['amounts'][$start + 12])->toBe(intdiv((8000000 - 333333 * 12) * 2, 48))
        ->and($declining['accumulated'])->toBe(8000000)->and($declining['months_done'])->toBe(48);

    // Tahun buku Juli–Juni: nilai buku awal tahun buku diperbarui tiap Juli.
    $july = DepreciationSchedule::run(8000000, 0, DepreciationMethod::DecliningBalance, 48, $start, $start + 7, 7);
    expect($july['amounts'][$start + 6])->toBe(intdiv((8000000 - 333333 * 6) * 2, 48));

    // Prospektif: melanjutkan dari keadaan tersimpan sama dengan menghitung sekaligus.
    $half = DepreciationSchedule::run(7200000, 0, DepreciationMethod::StraightLine, 48, $start, $start + 5, 1);
    $rest = DepreciationSchedule::run(7200000, 0, DepreciationMethod::StraightLine, 36, $start + 6, $start + 6, 1, $half);
    expect($half['accumulated'])->toBe(900000)->and($rest['amounts'][$start + 6])->toBe(intdiv(7200000 - 900000, 30));
});

test('IV14-8 & IV14-9: aset diatur 3 th & residu; tanah tidak disusutkan; aset tanpa nilai tanpa nilai buku', function () {
    $laptop = ($this->asset)('Laptop guru');
    $this->post(route('inventory.assets.depreciation', ['asset' => $laptop->id]), ['life_years' => '3', 'residual_value' => '7.200.000'])
        ->assertSessionHasErrorsIn('depreciation', ['residual_value']);
    $this->post(route('inventory.assets.depreciation', ['asset' => $laptop->id]), ['life_years' => '0'])->assertSessionHasErrorsIn('depreciation', ['life_years']);
    $this->post(route('inventory.assets.depreciation', ['asset' => $laptop->id]), ['life_years' => '3', 'residual_value' => '0'])->assertSessionHasNoErrors();
    ivuBook($this, $laptop)->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.life_months', 36)->where('bookValue.inherited', false)->where('bookValue.monthly', 200000));

    $this->post(route('inventory.assets.depreciation', ['asset' => $laptop->id]), ['method' => 'TIDAK_DISUSUTKAN'])->assertSessionHasNoErrors();
    ivuBook($this, $laptop)->assertInertia(fn (Assert $page) => $page->where('bookValue.accumulated', 0)->where('bookValue.book', 7200000)->where('bookValue.months_left', 0));

    $this->post(route('inventory.categories.depreciation', ['category' => ($this->category)('FUR')->id]), ['method' => 'TIDAK_DISUSUTKAN'])->assertSessionHasNoErrors();
    ivuBook($this, ($this->asset)('Kursi siswa'))->assertInertia(fn (Assert $page) => $page->where('bookValue.accumulated', 0));
    ivuBook($this, ($this->asset)('Mouse lama'))->assertInertia(fn (Assert $page) => $page->where('bookValue', null));

    // Kategori habis pakai tidak punya penyusutan.
    $this->post(route('inventory.categories.depreciation', ['category' => ($this->category)('ATK')->id]), ['method' => 'GARIS_LURUS', 'life_years' => '4'])
        ->assertSessionHasErrors();
});

test('akun kategori dari COA Pembukuan (kontrak LedgerPostings); akun salah ditolak; 5-1800 & sumber ASET tersedia', function () {
    $this->get(route('finance.ledger-settings.index'))->assertOk();
    $ledger = app(LedgerPostings::class);
    $ids = $ledger->accountIdsByCode($this->tenant->id, ['1-2100', '1-2900', '5-1700', '5-1800', '1-1100']);

    expect(array_keys($ids))->toContain('5-1800')
        ->and(collect($ledger->accountOptions($this->tenant->id, 'ASET'))->pluck('code'))->not->toContain('1-1100')
        ->and(collect($ledger->accountOptions($this->tenant->id, 'ASET'))->firstWhere('code', '1-2900')['contra'])->toBeTrue()
        ->and(JournalSource::Asset->value)->toBe('ASET')
        ->and($ledger->fiscalStartMonth($this->tenant->id))->toBe(1);

    $furniture = ($this->category)('FUR');
    $this->post(route('inventory.categories.depreciation', ['category' => $furniture->id]), [
        'method' => 'GARIS_LURUS', 'life_years' => '8', 'asset_account_id' => $ids['1-2900'],
    ])->assertSessionHasErrorsIn("depreciation-{$furniture->id}", ['asset_account_id']);
    $this->post(route('inventory.categories.depreciation', ['category' => $furniture->id]), [
        'method' => 'GARIS_LURUS', 'life_years' => '8', 'asset_account_id' => $ids['1-2100'], 'accumulated_account_id' => $ids['1-2900'], 'expense_account_id' => $ids['5-1700'],
    ])->assertSessionHasNoErrors();
    expect(($this->category)('FUR')->asset_account_id)->toBe($ids['1-2100']);

    $this->get(route('inventory.categories.index'))->assertInertia(fn (Assert $page) => $page
        ->where('depreciation.ledgerReady', true)
        ->where('categories', fn ($rows) => collect($rows)->firstWhere('code', 'FUR')['depreciation']['life_years'] === 8
            && collect($rows)->firstWhere('code', 'ATK')['depreciation'] === null));
});

test('IV14-10: Admin Sarpras tidak mengatur kategori (403) tetapi mengatur aset lembaganya; kepala melihat nilai buku tanpa tombol', function () {
    $officer = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($officer, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
    $this->actingAs($officer);
    $this->post(route('inventory.categories.depreciation', ['category' => ($this->category)('KOM')->id]), ['method' => 'GARIS_LURUS', 'life_years' => '5'])->assertForbidden();
    $this->post(route('inventory.assets.depreciation', ['asset' => ($this->asset)('Laptop guru')->id]), ['life_years' => '5'])->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    ivuBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.monthly', 120000)->where('canSetDepreciation', false));
    $this->post(route('inventory.assets.depreciation', ['asset' => ($this->asset)('Laptop guru')->id]), ['life_years' => '4'])->assertForbidden();
});
