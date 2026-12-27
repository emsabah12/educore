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
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Application\Report\PrintProfiles;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\FundSource;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * IV-17b (PRD-013 §21.4–§21.5): KIR format pemerintah & jumlah barang per tahun perolehan. Hari ini 28 Des 2026.
 * Lab Komputer (pohon Unit 1, milik MTs): 20 komputer per unit identik (BOS, Rp5.000.000, 2024) + 1 komputer beda harga +
 * 40 kursi kolektif (2 rusak berat, Komite) + 1 meja tanpa nilai. Kelas 8A: 440 kursi 2005 + 32 kursi 2012 + 1 meja 2008.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    app(ManageFundSources::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $fund = fn (string $code): string => (string) FundSource::query()->withoutGlobalScope('tenant')->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $this->unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->lab = $locations->create($this->tenant->id, $this->unit1->id, $building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);
    $this->classroom = $locations->create($this->tenant->id, $this->unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $receive = function (string $locationId, string $date, ?string $fundId, array $lines): void {
        $this->post(route('inventory.receipts.store'), [
            'organization_id' => $this->mts->id, 'location_id' => $locationId, 'received_on' => $date, 'source' => 'HIBAH',
            'fund_source_id' => $fundId, 'lines' => $lines,
        ])->assertSessionHasNoErrors();
    };

    // Penerimaan dibatasi 1 tahun ke belakang; tahun masuk lama diatur langsung sesudahnya.
    $receive($this->lab->id, '2026-12-20', $fund('BOS'), [
        ['category_id' => $category('KOM'), 'name' => 'Komputer PC', 'brand_model' => 'Lenovo M70', 'size' => '21"', 'tracking' => 'UNIT', 'quantity' => '20', 'unit_value' => '5000000', 'condition' => 'BAIK'],
        ['category_id' => $category('KOM'), 'name' => 'Komputer PC', 'brand_model' => 'Lenovo M70', 'size' => '21"', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '6500000', 'serials' => ['SN-77'], 'condition' => 'BAIK'],
    ]);
    $receive($this->lab->id, '2026-12-20', $fund('KOMITE'), [
        ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'material' => 'Besi', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '300000', 'qty_major' => '2'],
        ['category_id' => $category('FUR'), 'name' => 'Meja guru', 'tracking' => 'UNIT', 'quantity' => '1', 'condition' => 'BAIK'],
    ]);
    DB::table('inv_assets')->where('name', 'Komputer PC')->update(['acquired_on' => '2024-07-15']);

    $receive($this->classroom->id, '2026-12-20', null, [
        ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '440', 'unit_value' => '150000'],
        ['category_id' => $category('FUR'), 'name' => 'kursi  Siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '32', 'unit_value' => '200000'],
        ['category_id' => $category('FUR'), 'name' => 'Meja tulis', 'tracking' => 'UNIT', 'quantity' => '1', 'condition' => 'BAIK'],
    ]);
    $classAssets = Asset::query()->withoutGlobalScope('tenant')->where('location_id', $this->classroom->id)->orderBy('code')->get();
    DB::table('inv_assets')->where('id', $classAssets[0]->id)->update(['acquired_on' => '2005-07-01']);
    DB::table('inv_assets')->where('id', $classAssets[1]->id)->update(['acquired_on' => '2012-07-01']);
    DB::table('inv_assets')->where('id', $classAssets[2]->id)->update(['acquired_on' => '2008-07-01']);

    // Satu komputer dipinjam.
    $first = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Komputer PC')->where('unit_value', 5000000)->orderBy('code')->firstOrFail();
    DB::table('inv_assets')->where('id', $first->id)->update(['status' => 'DIPINJAM']);

    app(PrintProfiles::class)->save($this->tenant->id, $this->unit1->id, [
        'title' => 'YAYASAN UJI', 'header_lines' => [['label' => 'UPB', 'value' => 'Ponpes Unit 1']], 'location_code' => '12.01.03',
        'city' => 'Karawang', 'left_name' => 'H. Ahmad', 'left_number' => '1970', 'right_name' => 'Siti',
    ]);
});

test('IV17-3: KIR format pemerintah menggabungkan unit identik, B/KB/RB angka, jumlah harga, identitas cetak lembaga pohon lokasi', function () {
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->lab->id], 'format' => 'pemerintah']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('print/room-cards-government')
            ->has('cards', 1)
            ->where('cards.0.path', 'Gedung A › Lab Komputer')
            ->where('cards.0.profile.title', 'YAYASAN UJI')
            ->where('cards.0.profile.location_code', '12.01.03')
            ->where('cards.0.profile.left_title', 'Kepala Unit Kerja')
            ->has('cards.0.rows', 4)
            ->where('cards.0.rows.0.name', 'Kursi siswa')
            ->where('cards.0.rows.0.material', 'Besi')
            ->where('cards.0.rows.0.good', 38)
            ->where('cards.0.rows.0.major', 2)
            ->where('cards.0.rows.0.total', 12000000)
            ->where('cards.0.rows.0.note', 'Komite')
            ->where('cards.0.rows.1.name', 'Meja guru')
            ->where('cards.0.rows.1.unit_value', null)
            ->where('cards.0.rows.1.total', null)
            ->where('cards.0.rows.2.name', 'Komputer PC')
            ->where('cards.0.rows.2.quantity', 20)
            ->where('cards.0.rows.2.unit_value', 5000000)
            ->where('cards.0.rows.2.total', 100000000)
            ->where('cards.0.rows.2.year', 2024)
            ->where('cards.0.rows.2.size', '21"')
            ->where('cards.0.rows.2.serial', null)
            ->where('cards.0.rows.2.good', 20)
            ->where('cards.0.rows.2.note', 'BOS · 1 dipinjam')
            ->where('cards.0.rows.3.quantity', 1)
            ->where('cards.0.rows.3.serial', 'SN-77')
            ->where('cards.0.rows.3.unit_value', 6500000)
            ->where('cards.0.items', 62)
            ->where('cards.0.total', 118500000)
            ->where('cards.0.unvalued', 1));

    expect(DB::table('audit_logs')->where('action', 'inventory.room_cards_printed')->latest('id')->value('changes'))->toContain('pemerintah');

    // Format sederhana tetap.
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->lab->id]]))->assertInertia(fn (Assert $page) => $page->component('print/room-cards'));
});

test('IV17-5: PIC ruangan tanpa izin lihat boleh mencetak format pemerintah ruangannya, ruangan lain 404', function () {
    $this->seed(HrCatalogSeeder::class);
    $pic = User::factory()->create();
    $membership = CoreFixtures::member($pic, $this->tenant);
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membership->id, name: 'Pak Lab', gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MTS')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $adminMembership = (string) DB::table('memberships')->where('tenant_id', $this->tenant->id)->where('person_id', $this->admin->person_id)->value('id');
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->lab->id, $membership->id, '2026-12-01', null, $adminMembership);
    $this->flushSession();
    $this->actingAs($pic);

    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->lab->id], 'format' => 'pemerintah']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cards.0.items', 62));
    $this->get(route('inventory.reports.room-cards.print', ['ruang' => [$this->classroom->id], 'format' => 'pemerintah']))->assertNotFound();
});

test('IV17-6: jumlah barang per tahun perolehan per nama barang & kategori; .xlsx sama', function () {
    $this->get(route('inventory.reports.year-recap'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/reports/year-recap')->where('recap', null));

    $this->get(route('inventory.reports.year-recap', ['lembaga' => $this->mts->id, 'dari' => '2005']))->assertOk()
        ->assertInertia(function (Assert $page) {
            $recap = $page->toArray()['props']['recap'];
            expect($recap['years'])->toBe(range(2005, 2026))
                ->and($recap['first_year'])->toBe(2005)
                ->and(array_column($recap['groups'], 'category'))->toBe(['Furnitur', 'Komputer']);
            $furniture = collect($recap['groups'][0]['rows'])->keyBy('name');
            expect($furniture['Kursi siswa']['counts']['2005'])->toBe(440)
                ->and($furniture['Kursi siswa']['counts']['2012'])->toBe(32)
                ->and($furniture['Kursi siswa']['counts']['2026'])->toBe(40)
                ->and($furniture['Kursi siswa']['total'])->toBe(512)
                ->and($furniture['Meja tulis']['counts']['2008'])->toBe(1)
                ->and($recap['groups'][1]['rows'][0]['counts']['2024'])->toBe(21)
                ->and($recap['totals']['2005'])->toBe(440)
                ->and($recap['total'])->toBe(535);
        });

    // Rentang dibatasi 30 tahun.
    $this->get(route('inventory.reports.year-recap', ['lembaga' => $this->mts->id, 'dari' => '1950']))->assertInertia(fn (Assert $page) => $page->where('recap.years', range(1997, 2026)));

    $response = $this->get(route('inventory.reports.year-recap.export', ['lembaga' => $this->mts->id, 'dari' => '2005']))->assertOk();
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn (mixed $value): string => (string) $value, $row->toArray());
        }

        break;
    }

    $reader->close();
    expect($rows[0][1])->toContain('MTs Unit 1')
        ->and($rows[0][2])->toBe('2005')
        ->and(end($rows))->toBe(['', 'JUMLAH SELURUHNYA', ...array_map('strval', [440, 0, 0, 1, 0, 0, 0, 32, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 21, 0, 41]), '535']);
    expect(DB::table('audit_logs')->where('action', 'inventory.report_exported')->latest('id')->value('changes'))->toContain('per_tahun_perolehan');

    $this->get(route('inventory.reports.year-recap.export'))->assertNotFound();
});
