<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Dashboard, ringkasan aset, dan ekspor daftar aset IV-9a (PRD-013 §13.1–§13.4). Barang MTs Unit 1 di Kelas 8A:
 * 2 laptop (Rp7.000.000) + 40 kursi kolektif (Rp350.000); ditambah 1 laptop Dihapuskan dan 1 proyektor milik SMK.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $this->building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $this->building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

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

    // Laptop A dipinjam, laptop B rusak berat, 2 kursi rusak ringan.
    DB::table('inv_assets')->where('id', $this->laptops[0]->id)->update(['status' => 'DIPINJAM']);
    DB::table('inv_assets')->where('id', $this->laptops[1]->id)->update(['qty_good' => 0, 'qty_major' => 1]);
    DB::table('inv_assets')->where('id', $this->chairs->id)->update(['qty_good' => 38, 'qty_minor' => 2]);

    $gone = $this->laptops[0]->replicate(['verify_token']);
    $gone->forceFill(['code' => 'U1-MTS-KOM-2026-0099', 'status' => 'DIHAPUSKAN'])->save();
    $smkProjector = $this->laptops[0]->replicate(['verify_token']);
    $smkProjector->forceFill(['code' => 'U3-SMK-ELK-2026-0001', 'name' => 'Proyektor SMK', 'organization_id' => $this->smk->id, 'status' => 'AKTIF', 'unit_value' => 5000000])->save();
});

/**
 * @return list<list<string>>
 */
function ivySheetRows(TestResponse $response, int $sheetIndex = 1): array
{
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $rows = [];

    foreach ($reader->getSheetIterator() as $index => $sheet) {
        if ($index !== $sheetIndex) {
            continue;
        }

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn (mixed $value): string => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (string) $value, $row->toArray());
        }
    }

    $reader->close();

    return $rows;
}

test('IV9-1: dashboard Admin Yayasan menghitung aset dimiliki tanpa yang Dihapuskan; kode & jumlah barang terpisah', function () {
    $this->get(route('inventory.dashboard', ['lembaga' => $this->mts->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/dashboard')
        ->where('filters.lembaga', $this->mts->id)
        ->where('dashboard.totals.codes', 3)
        ->where('dashboard.totals.items', 42)
        ->where('dashboard.totals.value', 28000000)
        ->where('dashboard.totals.minor', 2)
        ->where('dashboard.totals.major', 1)
        ->where('dashboard.loaned', 1)
        ->where('dashboard.categories.0.value', 14000000)
        ->where('dashboard.activity.receipts', 1)
        ->where('dashboard.organizations.0.label', $this->mts->name));

    $this->get(route('inventory.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.totals.codes', 4)
        ->where('dashboard.totals.value', 33000000)
        ->has('dashboard.organizations', 2));
});

test('IV9-2: Kepala Unit 1 hanya melihat lembaga dalam cakupannya; lembaga SMK di alamat diabaikan', function () {
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));

    $this->get(route('inventory.dashboard', ['lembaga' => $this->smk->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.lembaga', null)
        ->where('dashboard.totals.codes', 3)
        ->where('dashboard.totals.value', 28000000)
        ->where('organizations', fn ($options) => collect($options)->pluck('value')->all() === [$this->mts->id]));

    $this->get(route('inventory.reports.summary', ['lembaga' => $this->smk->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('summary.totals.codes', 3));
});

test('IV9-3: ringkasan per kategori, lokasi, sumber, tahun; saringan gedung; unduh .xlsx enam lembar & tercatat di audit', function () {
    $this->get(route('inventory.reports.summary', ['lembaga' => $this->mts->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/reports/summary')
        ->where('summary.totals.items', 42)
        ->where('summary.groups.kategori', fn ($rows) => collect($rows)->map(fn ($row) => [$row['label'], $row['items'], $row['value']])->all() === [['Furnitur', 40, 14000000], ['Komputer', 2, 14000000]])
        ->where('summary.groups.lokasi.0.label', 'Gedung A › Kelas 8A')
        ->where('summary.groups.sumber.0.label', 'Hibah/bantuan')
        ->where('summary.groups.tahun.0.label', '2026')
        ->where('options.buildings.0.label', 'Gedung A'));

    $other = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, null, LocationLevel::Building, 'GB', 'Gedung B', null);
    $this->get(route('inventory.reports.summary', ['gedung' => $other->id]))->assertInertia(fn (Assert $page) => $page->where('summary.totals.codes', 0));

    $response = $this->get(route('inventory.reports.summary.export', ['lembaga' => $this->mts->id]))->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');
    $categories = ivySheetRows($response, 2);
    expect($categories[0][0])->toBe('Kategori')
        ->and($categories[1])->toBe(['Furnitur', '1', '40', '38', '2', '0', '14000000', '0'])
        ->and(end($categories)[0])->toBe('Jumlah')
        ->and(ivySheetRows($response, 6)[0][0])->toBe('Laporan');
    expect(DB::table('audit_logs')->where('action', 'inventory.report_exported')->value('changes'))->toContain('ringkasan_aset');
});

test('IV9-4: ekspor daftar aset mengikuti saringan (Rusak berat) dan tercatat di audit', function () {
    $response = $this->get(route('inventory.assets.export', ['kondisi' => 'RUSAK_BERAT']))->assertOk();
    $rows = ivySheetRows($response);

    expect($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe('Kode')
        ->and($rows[1][0])->toBe($this->laptops[1]->code)
        ->and($rows[1][15])->toBe('Gedung A › Kelas 8A')
        ->and($rows[1][20])->toBe('7000000');
    expect(DB::table('audit_logs')->where('action', 'inventory.report_exported')->value('changes'))->toContain('daftar_aset');

    $all = ivySheetRows($this->get(route('inventory.assets.export')));
    expect($all)->toHaveCount(5);
});

test('IV9-9: tanpa izin lihat Sarpras → 403 untuk dashboard, ringkasan, dan unduhan', function () {
    $this->flushSession();
    $user = User::factory()->create();
    CoreFixtures::member($user, $this->tenant);
    $this->actingAs($user);

    foreach (['inventory.dashboard', 'inventory.reports.summary', 'inventory.reports.summary.export', 'inventory.assets.export'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
});
