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
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Report\PrintProfiles;
use Modules\Inventory\Application\Transfer\MoveAssets;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\FundSource;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * IV-17a (PRD-013 §21.2–§21.3, OD-IV-74/75): sumber dana, ukuran/bahan/sumber dana di aset, identitas cetak per
 * lembaga. Hari ini 28 Des 2026. Pohon Unit 1: Gedung A → Kelas 8A & Lab. Pemilik barang MTs Unit 1.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $this->unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->room = $locations->create($this->tenant->id, $this->unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->lab = $locations->create($this->tenant->id, $this->unit1->id, $building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);

    app(ManageFundSources::class)->fillDefaults($this->tenant->id);
    $this->fund = fn (string $code): FundSource => FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->firstOrFail();

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
});

test('sumber dana: isi contoh, tambah, ubah, nonaktif; IV17-7 yang sudah dipakai tidak bisa dihapus', function () {
    expect(FundSource::query()->withoutGlobalScope('tenant')->pluck('code')->sort()->values()->all())->toBe(['BOS', 'BOSDA', 'HIBAH', 'KOMITE', 'YAYASAN']);

    $this->post(route('inventory.fund-sources.store'), ['code' => 'apbd prov', 'name' => 'APBD Provinsi'])->assertSessionHasNoErrors();
    $apbd = FundSource::query()->withoutGlobalScope('tenant')->where('code', 'APBD-PROV')->firstOrFail();
    $this->post(route('inventory.fund-sources.store'), ['code' => 'BOS', 'name' => 'Dana BOS lain'])->assertSessionHasErrorsIn('fundSource', ['code']);
    $this->put(route('inventory.fund-sources.update', ['fundSource' => $apbd->id]), ['code' => 'APBD', 'name' => 'APBD'])->assertSessionHasNoErrors();
    expect($apbd->fresh()->code)->toBe('APBD');

    $this->post(route('inventory.fund-sources.toggle', ['fundSource' => $apbd->id]))->assertSessionHasNoErrors();
    expect($apbd->fresh()->is_active)->toBeFalse();

    // Dipakai penerimaan → hapus ditolak; yang belum dipakai boleh dihapus.
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->room->id, 'received_on' => '2026-12-20', 'source' => 'HIBAH',
        'fund_source_id' => ($this->fund)('KOMITE')->id,
        'lines' => [['category_id' => ($this->category)('FUR'), 'name' => 'Meja guru', 'tracking' => 'UNIT', 'quantity' => '1', 'condition' => 'BAIK']],
    ])->assertSessionHasNoErrors();
    $this->delete(route('inventory.fund-sources.destroy', ['fundSource' => ($this->fund)('KOMITE')->id]))->assertSessionHasErrors('fund_source');
    $this->delete(route('inventory.fund-sources.destroy', ['fundSource' => $apbd->id]))->assertSessionHasNoErrors();
    expect(FundSource::query()->withoutGlobalScope('tenant')->whereKey($apbd->id)->exists())->toBeFalse();

    // Sumber dana nonaktif tidak bisa dipilih di penerimaan baru.
    $this->post(route('inventory.fund-sources.toggle', ['fundSource' => ($this->fund)('HIBAH')->id]));
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->room->id, 'received_on' => '2026-12-20', 'source' => 'HIBAH',
        'fund_source_id' => ($this->fund)('HIBAH')->id,
        'lines' => [['category_id' => ($this->category)('FUR'), 'name' => 'Meja guru', 'tracking' => 'UNIT', 'quantity' => '1', 'condition' => 'BAIK']],
    ])->assertSessionHasErrors('fund_source_id');
});

test('IV17-1: penerimaan dengan sumber dana, ukuran & bahan; Ubah aset; pecahan mutasi mewarisi; ekspor memuat kolom', function () {
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->lab->id, 'received_on' => '2026-12-20', 'source' => 'PEMBELIAN',
        'document_number' => 'INV-77', 'fund_source_id' => ($this->fund)('BOS')->id,
        'lines' => [
            ['category_id' => ($this->category)('KOM'), 'name' => 'Laptop', 'size' => '14"', 'tracking' => 'UNIT', 'quantity' => '3', 'unit_value' => '8000000', 'condition' => 'BAIK'],
            ['category_id' => ($this->category)('FUR'), 'name' => 'Kursi siswa', 'material' => 'Besi', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '300000'],
        ],
    ])->assertSessionHasNoErrors();

    $receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
    $laptops = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Laptop')->orderBy('code')->get();
    $chairs = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->firstOrFail();
    expect($receipt->fund_source_id)->toBe(($this->fund)('BOS')->id)
        ->and($laptops->pluck('size')->unique()->all())->toBe(['14"'])
        ->and($laptops->pluck('fund_source_id')->unique()->all())->toBe([($this->fund)('BOS')->id])
        ->and([$chairs->material, $chairs->size])->toBe(['Besi', null]);

    $this->get(route('inventory.receipts.show', ['receipt' => $receipt->id]))->assertInertia(fn (Assert $page) => $page->where('receipt.fund_source', 'BOS'));

    // Ubah satu laptop: bahan & sumber dana.
    $laptop = $laptops[0];
    $this->patch(route('inventory.assets.update', ['asset' => $laptop->id]), [
        'name' => 'Laptop', 'category_id' => ($this->category)('KOM'), 'acquisition_source' => 'PEMBELIAN', 'unit_value' => '8000000',
        'size' => '14"', 'material' => 'Aluminium', 'fund_source_id' => ($this->fund)('KOMITE')->id,
    ])->assertSessionHasNoErrors();
    $laptop->refresh();
    expect([$laptop->material, $laptop->fund_source_id])->toBe(['Aluminium', ($this->fund)('KOMITE')->id]);
    expect(DB::table('inv_asset_events')->where('asset_id', $laptop->id)->where('type', 'DIUBAH')->value('details'))->toContain('bahan')->toContain('sumber_dana');

    $this->get(route('inventory.assets.show', ['asset' => $laptop->id]))->assertInertia(fn (Assert $page) => $page
        ->where('asset.material', 'Aluminium')->where('asset.fund_source', 'Komite')
        ->where('options.fundSources', fn ($options) => collect($options)->pluck('label')->contains('Komite')));

    // Pecahan mutasi kursi mewarisi bahan & sumber dana.
    $adminMembership = (string) DB::table('memberships')->where('tenant_id', $this->tenant->id)->where('person_id', $this->admin->person_id)->value('id');
    app(MoveAssets::class)->movePart($this->tenant->id, $chairs->id, $this->room->id, '2026-12-27', 'Pindah kelas', 10, 0, 0, $adminMembership);
    $part = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->where('location_id', $this->room->id)->firstOrFail();
    expect([$part->material, $part->fund_source_id])->toBe(['Besi', ($this->fund)('BOS')->id]);

    // Ekspor daftar aset memuat ukuran, bahan, sumber dana.
    $response = $this->get(route('inventory.assets.export'))->assertOk();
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
    $heading = $rows[0];
    $laptopRow = collect($rows)->first(fn ($row) => $row[0] === $laptop->code);
    expect($laptopRow[array_search('Ukuran', $heading, true)])->toBe('14"')
        ->and($laptopRow[array_search('Bahan', $heading, true)])->toBe('Aluminium')
        ->and($laptopRow[array_search('Sumber dana', $heading, true)])->toBe('Komite');
});

test('IV17-2: impor aset dengan sumber_dana tidak dikenal = Salah; dikenal lewat kode atau nama', function () {
    $columns = ['kategori', 'nama', 'ukuran', 'bahan', 'dicatat', 'jumlah', 'lokasi', 'sumber_dana'];
    $csv = implode(';', $columns)."\r\n"
        ."KOM;Komputer;;;Unit;1;GA/LAB;bos\r\n"
        ."FUR;Meja;120x60 cm;Kayu;Kolektif;10;GA/8A;Komite\r\n"
        ."FUR;Lemari;;;Unit;1;GA/8A;APBN\r\n";

    $this->post(route('inventory.import.upload'), [
        'organization_id' => $this->mts->id,
        'file' => UploadedFile::fake()->createWithContent('aset.csv', $csv),
    ])->assertSessionHasNoErrors();

    $this->get(route('inventory.import.index'))->assertInertia(fn (Assert $page) => $page
        ->where('preview.errors', 1)
        ->where('preview.rows.2.error', fn ($error) => str_contains((string) $error, 'APBN')));

    // Baris salah dibuang → tersimpan dengan sumber dana & ukuran/bahan.
    $this->post(route('inventory.import.upload'), [
        'organization_id' => $this->mts->id,
        'file' => UploadedFile::fake()->createWithContent('aset.csv', implode("\r\n", array_slice(explode("\r\n", $csv), 0, 3))."\r\n"),
    ]);
    $this->post(route('inventory.import.save'))->assertSessionHasNoErrors();
    $desk = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Meja')->firstOrFail();
    expect([$desk->size, $desk->material, $desk->fund_source_id])->toBe(['120x60 cm', 'Kayu', ($this->fund)('KOMITE')->id])
        ->and(Asset::query()->withoutGlobalScope('tenant')->where('name', 'Komputer')->value('fund_source_id'))->toBe(($this->fund)('BOS')->id);
});

test('IV17-4/8: identitas cetak per lembaga, induk terdekat, bawaan; hanya pemegang izin pengaturan', function () {
    $profiles = app(PrintProfiles::class);
    DB::table('organizations')->where('id', $this->mts->id)->update(['province' => 'JAWA BARAT', 'regency' => 'KABUPATEN KARAWANG']);

    // Bawaan dari Data resmi lembaga.
    $default = $profiles->effective($this->tenant->id, $this->mts->id);
    expect($default['source'])->toBe('default')
        ->and($default['profile']['header_lines'][0])->toBe(['label' => 'Provinsi', 'value' => 'JAWA BARAT'])
        ->and($default['profile']['city'])->toBe('KABUPATEN KARAWANG')
        ->and($default['profile']['footer_note'])->toContain('MTs Unit 1');

    // Induk (Unit 1) punya pengaturan → MTs memakainya; isian kosong diisi bawaan.
    $this->post(route('inventory.print-profile.save'), [
        'organization_id' => $this->unit1->id,
        'title' => 'YAYASAN UJI',
        'header_lines' => [['label' => 'Bidang', 'value' => 'Pendidikan'], ['label' => '', 'value' => ''], ['label' => 'UPB', 'value' => 'Ponpes Unit 1']],
        'left_name' => 'H. Ahmad', 'left_number' => '19700408 199512 1 001', 'right_name' => 'Siti',
    ])->assertSessionHasNoErrors();
    $inherited = $profiles->effective($this->tenant->id, $this->mts->id);
    expect($inherited['source'])->toBe('parent')
        ->and($inherited['source_name'])->toBe($this->unit1->name)
        ->and($inherited['profile']['title'])->toBe('YAYASAN UJI')
        ->and($inherited['profile']['header_lines'])->toBe([['label' => 'Bidang', 'value' => 'Pendidikan'], ['label' => 'UPB', 'value' => 'Ponpes Unit 1']])
        ->and($inherited['profile']['left_title'])->toBe('Kepala Unit Kerja')
        ->and($inherited['profile']['left_name'])->toBe('H. Ahmad');
    expect(DB::table('audit_logs')->where('action', 'inventory.print_profile_saved')->value('changes'))->not->toContain('Ahmad');

    // Baris kepala tidak berpasangan → salah.
    $this->post(route('inventory.print-profile.save'), [
        'organization_id' => $this->mts->id, 'header_lines' => [['label' => 'Provinsi', 'value' => '']],
    ])->assertSessionHasErrorsIn('printProfile', ['header_lines.0']);

    $this->get(route('inventory.settings.index', ['lembaga' => $this->mts->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('printProfile.organization_id', $this->mts->id)
        ->where('printProfile.own', null)
        ->where('printProfile.effective.source', 'parent'));

    // IV17-8: Admin Sarpras satu lembaga tidak boleh mengubah identitas cetak / sumber dana.
    $sarpras = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($sarpras, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
    $this->actingAs($sarpras);
    $this->post(route('inventory.print-profile.save'), ['organization_id' => $this->mts->id, 'title' => 'X'])->assertForbidden();
    $this->post(route('inventory.fund-sources.store'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
});
