<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Settings\ScopedSetting;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\Supply;
use Modules\Inventory\Domain\Writeoff\Writeoff;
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

test('IV9-5: KIR Kelas 8A — urut kategori lalu kode, keterangan dipinjam, tanpa nilai rupiah, tanpa barang Dihapuskan; tercatat di audit', function () {
    DB::table('inv_assets')->where('id', $this->chairs->id)->update(['qty_loaned' => 10]);

    $this->get(route('inventory.reports.room-cards'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/reports/room-cards')
        ->where('rooms.0.path', 'Gedung A › Kelas 8A')
        ->where('rooms.0.items', 43)
        ->where('canViewReports', true));

    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->classroom->id]]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('print/room-cards')
        ->where('cards.0.path', 'Gedung A › Kelas 8A')
        ->where('cards.0.codes', 4)
        ->where('cards.0.rows.0.name', 'Kursi siswa')
        ->where('cards.0.rows.0.quantity', 40)
        ->where('cards.0.rows.0.minor', 2)
        ->where('cards.0.rows.0.note', '10 dipinjam')
        ->where('cards.0.rows.1.code', $this->laptops[0]->code)
        ->where('cards.0.rows.1.note', 'Dipinjam')
        ->where('cards.0.rows', fn ($rows) => collect($rows)->every(fn ($row) => ! array_key_exists('unit_value', $row)) && collect($rows)->pluck('code')->doesntContain('U1-MTS-KOM-2026-0099')));
    expect(DB::table('audit_logs')->where('action', 'inventory.room_cards_printed')->count())->toBe(1);

    // Kepala Unit 1 tidak melihat proyektor milik SMK walau ada di ruangan yang sama.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->classroom->id]]))->assertInertia(fn (Assert $page) => $page->where('cards.0.codes', 3));
});

test('IV9-6: PIC 8A mencetak KIR 8A dari menu KIR; KIR ruangan lain 404; tanpa tautan Ringkasan aset', function () {
    $this->seed(HrCatalogSeeder::class);
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $membershipId = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: 'Rina Kartika', gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $this->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
    $rina = User::factory()->create(['person_id' => DB::table('memberships')->where('id', $membershipId)->value('person_id')]);
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->classroom->id, $membershipId, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
    $lab = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);

    $this->flushSession();
    $this->actingAs($rina);
    $this->get(route('inventory.reports.room-cards'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canViewReports', false)
        ->where('rooms', fn ($rooms) => collect($rooms)->pluck('id')->all() === [$this->classroom->id]));
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->classroom->id]]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cards.0.pic', 'Rina Kartika')->where('cards.0.codes', 4));
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$lab->id]]))->assertNotFound();
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->classroom->id, $lab->id]]))->assertNotFound();
    $this->get(route('inventory.reports.summary'))->assertForbidden();
});

test('IV9-7: rekap habis pakai Desember — saldo awal + masuk bersih − keluar = saldo akhir = saldo stok; pemakaian & rincian; unduh', function () {
    $atk = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'ATK')->firstOrFail();
    $warehouse = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);
    $this->post(route('inventory.supplies.store'), ['category_id' => $atk->id, 'name' => 'Kertas HVS A4', 'unit' => 'rim'])->assertSessionHasNoErrors();
    $paper = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Kertas HVS A4')->firstOrFail();
    $receive = fn (string $date, string $qty) => $this->post(route('inventory.receipts.store-supplies'), [
        'organization_id' => $this->mts->id, 'location_id' => $warehouse->id, 'received_on' => $date, 'source' => 'PEMBELIAN',
        'document_number' => 'INV/'.$date, 'lines' => [['supply_id' => $paper->id, 'quantity' => $qty]],
    ])->assertSessionHasNoErrors();

    $receive('2026-11-20', '10');
    $receive('2026-12-05', '20');
    $receive('2026-12-06', '5');
    $voided = DB::table('inv_receipts')->where('document_number', 'INV/2026-12-06')->value('id');
    $this->post(route('inventory.receipts.void', ['receipt' => $voided]), ['reason' => 'Salah catat jumlah'])->assertSessionHasNoErrors();
    $this->post(route('inventory.issues.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $warehouse->id, 'issued_on' => '2026-12-10', 'recipient_id' => '',
        'recipient_name' => 'Panitia Class Meeting', 'purpose' => 'Lomba poster class meeting', 'lines' => [['supply_id' => $paper->id, 'quantity' => '6']],
    ])->assertSessionHasNoErrors();

    $this->get(route('inventory.reports.supplies', ['bulan' => '2026-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/reports/supplies')
        ->where('period.dari', '2026-12-01')
        ->where('period.sampai', '2026-12-25')
        ->where('report.rows.0.opening', 10)
        ->where('report.rows.0.in', 20)
        ->where('report.rows.0.out', 6)
        ->where('report.rows.0.closing', 24)
        ->where('report.usage.0.recipient', 'Panitia Class Meeting')
        ->where('report.usage.0.quantity', 6)
        ->where('report.movement_count', 4)
        ->where('options.warehouses.0.label', 'Gudang ATK'));
    expect((int) DB::table('inv_stock_balances')->where('supply_id', $paper->id)->value('quantity'))->toBe(24);

    $this->get(route('inventory.reports.supplies', ['bulan' => '2026-11']))->assertInertia(fn (Assert $page) => $page
        ->where('report.rows.0.opening', 0)->where('report.rows.0.in', 10)->where('report.rows.0.closing', 10));
    $this->get(route('inventory.reports.supplies', ['dari' => '2025-01-01', 'sampai' => '2026-12-25']))->assertInertia(fn (Assert $page) => $page
        ->where('period.bulan', '2026-12')->where('period.notice', fn ($notice) => str_contains((string) $notice, '12 bulan')));

    $rows = ivySheetRows($this->get(route('inventory.reports.supplies.export', ['bulan' => '2026-12']))->assertOk());
    expect($rows[1])->toBe([$this->mts->name, 'Gudang ATK', 'Kertas HVS A4', 'ATK', 'rim', '10', '20', '6', '0', '24', '', '']);
    expect(DB::table('audit_logs')->where('action', 'inventory.report_exported')->value('changes'))->toContain('rekap_habis_pakai');
});

test('IV9-8: rekap kegiatan — biaya perawatan Rp550.000, penghapusan disetujui Rp7.000.000, penerimaan; unduh 8 lembar', function () {
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->chairs->id, 'kind' => 'PERBAIKAN', 'qty_minor' => '2', 'handled_by' => 'VENDOR', 'vendor_name' => 'CV Sinar Teknik', 'started_on' => '2026-12-20'])->assertSessionHasNoErrors();
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->chairs->id, 'kind' => 'SERVIS_RUTIN', 'qty_good' => '3', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-21'])->assertSessionHasNoErrors();
    $ids = DB::table('inv_maintenances')->orderBy('started_on')->pluck('id');
    $this->post(route('inventory.maintenance.finish', ['maintenance' => $ids[0]]), ['finished_on' => '2026-12-22', 'result_good' => '2', 'result_minor' => '0', 'result_major' => '0', 'cost' => '350.000'])->assertSessionHasNoErrors();
    $this->post(route('inventory.maintenance.finish', ['maintenance' => $ids[1]]), ['finished_on' => '2026-12-23', 'result_good' => '3', 'result_minor' => '0', 'result_major' => '0', 'cost' => '200.000'])->assertSessionHasNoErrors();

    ScopedSetting::query()->create(['tenant_id' => $this->tenant->id, 'organization_id' => $this->mts->id, 'jenjang' => null, 'key' => 'inventory.writeoff_approval_limit', 'value' => 0, 'is_enforced' => false]);
    $this->post(route('inventory.writeoffs.store'), ['items' => [['asset_id' => $this->laptops[1]->id]], 'reason' => 'RUSAK_BERAT', 'explanation' => 'Sudah diservis, tidak bisa diperbaiki lagi.', 'method' => 'DIMUSNAHKAN'])->assertSessionHasNoErrors();
    $writeoff = Writeoff::query()->withoutGlobalScope('tenant')->latest('created_at')->firstOrFail();
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();
    expect($writeoff->fresh()->status->value)->toBe('DISETUJUI');

    $section = fn (array $sections, string $key): array => collect($sections)->firstWhere('key', $key);
    $value = fn (array $section, string $label): ?string => collect($section['summary'])->firstWhere('label', $label)['value'] ?? null;

    $this->get(route('inventory.reports.activity', ['bulan' => '2026-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/reports/activity')
        ->has('sections', 7)
        ->where('sections', function ($sections) use ($section, $value) {
            $sections = collect($sections)->map(fn ($item) => (array) $item)->all();
            $maintenance = $section($sections, 'perawatan');
            $writeoffs = $section($sections, 'penghapusan');

            return $value($maintenance, 'Total biaya') === 'Rp550.000'
                && $value($maintenance, 'Biaya CV Sinar Teknik') === 'Rp350.000'
                && $maintenance['total_rows'] === 2
                && $value($writeoffs, 'Nilai perolehan dihapus') === 'Rp7.000.000'
                && $value($section($sections, 'penerimaan'), 'Penerimaan') === '1'
                && $section($sections, 'peminjaman')['total_rows'] === 0;
        }));

    $response = $this->get(route('inventory.reports.activity.export', ['bulan' => '2026-12']))->assertOk();
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $names = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $names[] = $sheet->getName();
    }
    $reader->close();
    expect($names)->toBe(['Ringkasan', 'Penerimaan', 'Mutasi', 'Peminjaman', 'Kerusakan', 'Perawatan', 'Penghapusan', 'Opname'])
        ->and(ivySheetRows($response, 6)[1][6])->toBe('350000');
});
