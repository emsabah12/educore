<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor aset lama IV-2c (PRD-013 §6.6, OD-IV-16). Data (hari ini 12 Des 2026): pohon Unit 1 Gedung A (GA) → Lantai 2
 * (L2) → Kelas 8A (8A) & Gudang lama (GDL, nonaktif); Aula (AULA) langsung di bawah gedung. Pohon Unit 3: Gedung SMK
 * (GS) → Bengkel (BKL). Pemilik barang: MTs Unit 1 (U1-MTS).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $floor = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Floor, 'L2', 'Lantai 2', null);
    $this->room = $locations->create($this->tenant->id, $unit1->id, $floor->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $old = $locations->create($this->tenant->id, $unit1->id, $floor->id, LocationLevel::Room, 'GDL', 'Gudang lama', RoomType::Warehouse);
    $locations->setActive($old, false);
    $this->hall = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'AULA', 'Aula', RoomType::Hall);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smk = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $locations->create($this->tenant->id, $unit3->id, $smk->id, LocationLevel::Room, 'BKL', 'Bengkel', RoomType::Workshop);

    $this->actingAs(DevAccounts::user('admin.yayasan'));
});

/**
 * @param  list<array<string, string>>  $rows
 */
function iviUpload(mixed $test, array $rows, ?string $organizationId = null): mixed
{
    $columns = ['kategori', 'nama', 'merek_tipe', 'nomor_seri', 'spesifikasi', 'dicatat', 'jumlah', 'jumlah_baik', 'jumlah_rusak_ringan', 'jumlah_rusak_berat', 'lokasi', 'tanggal_masuk', 'sumber', 'nilai_satuan', 'nomor_dokumen', 'catatan'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('inventory.import.upload'), [
        'organization_id' => $organizationId ?? $test->mts->id,
        'file' => UploadedFile::fake()->createWithContent('aset.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function iviRow(array $values = []): array
{
    return array_merge(['kategori' => 'KOM', 'nama' => 'Komputer lab', 'dicatat' => 'Unit', 'jumlah' => '1', 'lokasi' => 'GA/L2/8A'], $values);
}

test('impor: unit N → N kode, kolektif → 1 kode, kondisi, tahun dari tanggal masuk, riwayat Diimpor, audit', function () {
    iviUpload($this, [
        iviRow(['nama' => 'Laptop lama', 'jumlah' => '3', 'jumlah_baik' => '2', 'jumlah_rusak_berat' => '1', 'tanggal_masuk' => '2019-07-15', 'nilai_satuan' => '5.500.000']),
        iviRow(['kategori' => 'fur', 'nama' => 'Kursi aula', 'dicatat' => 'kolektif', 'jumlah' => '120', 'jumlah_baik' => '100', 'jumlah_rusak_ringan' => '20', 'jumlah_rusak_berat' => '', 'lokasi' => 'ga / aula', 'sumber' => 'Hibah', 'catatan' => 'Bantuan alumni 2010']),
        iviRow(['nama' => 'Proyektor', 'kategori' => 'ELK', 'nomor_seri' => 'PRJ-778', 'merek_tipe' => 'Epson EB-X51']),
    ])->assertRedirect(route('inventory.import.index', ['lembaga' => $this->mts->id]));

    $this->get(route('inventory.import.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/assets/import')
        ->where('owner.id', $this->mts->id)
        ->where('preview.ready', 3)
        ->where('preview.errors', 0)
        ->where('preview.assets', 5)
        ->where('preview.rows.0.assets', 3)
        ->where('preview.rows.1.location', 'GA/AULA'));
    expect(Asset::query()->withoutGlobalScope('tenant')->count())->toBe(0);

    $this->post(route('inventory.import.save'))->assertRedirect(route('inventory.assets.index', ['lembaga' => $this->mts->id]))->assertSessionHasNoErrors();

    $assets = Asset::query()->withoutGlobalScope('tenant')->orderBy('code')->get();
    expect($assets->pluck('code')->all())->toBe([
        'U1-MTS-ELK-2026-0001',
        'U1-MTS-FUR-2026-0001',
        'U1-MTS-KOM-2019-0001',
        'U1-MTS-KOM-2019-0002',
        'U1-MTS-KOM-2019-0003',
    ]);

    $laptops = $assets->where('name', 'Laptop lama')->values();
    expect($laptops->map(fn (Asset $asset): string => "{$asset->qty_good}{$asset->qty_minor}{$asset->qty_major}")->all())->toBe(['100', '100', '001'])
        ->and($laptops[0]->unit_value)->toBe(5500000)
        ->and($laptops[0]->acquired_on->toDateString())->toBe('2019-07-15')
        ->and($laptops[0]->acquisition_source->value)->toBe('INVENTARISASI_AWAL')
        ->and($laptops[0]->receipt_id)->toBeNull();

    $chairs = $assets->firstWhere('name', 'Kursi aula');
    expect([$chairs->tracking->value, $chairs->qty_good, $chairs->qty_minor, $chairs->qty_major, $chairs->location_id, $chairs->acquisition_source->value])
        ->toBe(['KOLEKTIF', 100, 20, 0, $this->hall->id, 'HIBAH'])
        ->and($assets->firstWhere('name', 'Proyektor')->serial_number)->toBe('PRJ-778');

    $event = DB::table('inv_asset_events')->where('asset_id', $chairs->id)->first();
    expect($event->type)->toBe('DIIMPOR')
        ->and(json_decode((string) $event->details, true))->toEqual(['ruangan' => 'Aula', 'catatan' => 'Bantuan alumni 2010']);

    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::ASSETS_IMPORTED)->get();
    expect($audit)->toHaveCount(1)->and(json_decode((string) $audit[0]->changes, true))->toEqual(['baris' => 3, 'barang' => 5]);

    // File sementara sudah dihapus; halaman impor kembali kosong.
    $this->get(route('inventory.import.index'))->assertInertia(fn (Assert $page) => $page->where('pending', null)->where('preview', null));
});

test('baris salah: lokasi tak dikenal, kategori habis pakai/tak dikenal, kondisi, nomor seri, tanggal; Simpan tidak menyimpan apa pun (IV2-9)', function () {
    iviUpload($this, [
        iviRow(),
        iviRow(['lokasi' => 'GA/L9/XX']),
        iviRow(['kategori' => 'ATK']),
        iviRow(['kategori' => 'ZZZ']),
        iviRow(['dicatat' => 'Kolektif', 'jumlah' => '10', 'jumlah_baik' => '8']),
        iviRow(['jumlah' => '2', 'nomor_seri' => 'SN-1']),
        iviRow(['tanggal_masuk' => '2027-01-01']),
        iviRow(['lokasi' => 'GA/L2']),
        iviRow(['lokasi' => 'GA/L2/GDL']),
        iviRow(['lokasi' => 'GS/BKL']),
        iviRow(['nomor_seri' => 'SN-9']),
        iviRow(['nomor_seri' => 'sn-9']),
        iviRow(['dicatat' => 'Satuan']),
        iviRow(['jumlah' => '2,5']),
    ]);

    $this->get(route('inventory.import.index'))->assertInertia(fn (Assert $page) => $page
        ->where('preview.ready', 2)
        ->where('preview.errors', 12)
        ->where('preview.rows.0.error', null)
        ->where('preview.rows.1.error', 'Lokasi GA/L9/XX tidak dikenal di pohon lokasi lembaga ini (atau induknya).')
        ->where('preview.rows.2.error', 'ATK kategori habis pakai. Impor hanya untuk aset tetap.')
        ->where('preview.rows.3.error', 'Kode kategori ZZZ tidak dikenal.')
        ->where('preview.rows.4.error', 'Jumlah baik + rusak ringan + rusak berat (8) harus sama dengan jumlah (10).')
        ->where('preview.rows.5.error', 'Nomor seri hanya untuk barang Unit dengan jumlah 1.')
        ->where('preview.rows.6.error', 'Tanggal masuk tidak boleh di masa depan.')
        ->where('preview.rows.7.error', 'GA/L2 adalah Lantai; barang hanya bisa ditempatkan di ruangan.')
        ->where('preview.rows.8.error', 'Gudang lama nonaktif. Pilih ruangan lain.')
        ->where('preview.rows.9.error', 'Lokasi GS/BKL tidak dikenal di pohon lokasi lembaga ini (atau induknya).')
        ->where('preview.rows.10.error', null)
        ->where('preview.rows.11.error', 'Nomor seri sn-9 sama dengan baris 12.')
        ->where('preview.rows.12.error', 'Kolom dicatat harus Unit atau Kolektif.')
        ->where('preview.rows.13.error', 'Jumlah harus angka bulat.'));

    $this->post(route('inventory.import.save'))->assertSessionHasErrors(['save' => 'Tidak ada yang disimpan: 12 baris salah. Perbaiki file lalu unggah ulang.']);
    expect(Asset::query()->withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(DB::table('inv_code_counters')->count())->toBe(0);
});

test('file & akses: format & kolom wajib, template berisi kategori & jalur ruangan, lembaga lain 404, tanpa izin kelola 403', function () {
    $this->post(route('inventory.import.upload'), ['organization_id' => $this->mts->id, 'file' => UploadedFile::fake()->createWithContent('a.txt', 'x')])
        ->assertSessionHasErrors('file');
    $this->post(route('inventory.import.upload'), ['organization_id' => $this->mts->id, 'file' => UploadedFile::fake()->createWithContent('a.csv', "kategori;nama\r\nKOM;A\r\n")])
        ->assertSessionHasErrors('file');

    $response = $this->get(route('inventory.import.template', ['lembaga' => $this->mts->id]))->assertOk();
    $reader = new XlsxReader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }

        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();
    $guide = collect($sheets['Petunjuk']);

    expect(array_keys($sheets))->toBe(['Aset', 'Petunjuk'])
        ->and($sheets['Aset'][0][0])->toBe('kategori *')
        ->and($sheets['Aset'][0][12])->toBe('lokasi *')
        ->and(array_slice($guide->first(fn ($row) => ($row[0] ?? null) === 'KOM'), 0, 2))->toBe(['KOM', 'Komputer'])
        ->and($guide->first(fn ($row) => ($row[0] ?? null) === 'ATK'))->toBeNull()
        ->and($guide->first(fn ($row) => ($row[0] ?? null) === 'GA/L2/8A')[1])->toBe('Kelas 8A')
        ->and($guide->first(fn ($row) => ($row[0] ?? null) === 'GA/AULA'))->not->toBeNull()
        ->and($guide->first(fn ($row) => ($row[0] ?? null) === 'GA/L2/GDL'))->toBeNull()
        ->and($guide->first(fn ($row) => ($row[0] ?? null) === 'GS/BKL'))->toBeNull();

    // Kepala SMK (Unit 3) tidak mengelola MTs Unit 1.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.import.template', ['lembaga' => $this->mts->id]))->assertNotFound();
    iviUpload($this, [iviRow()])->assertNotFound();

    // Guru tanpa izin kelola inventaris.
    $this->flushSession();
    $guru = DevAccounts::user('guru');
    $this->actingAs($guru);
    DevAccounts::chooseWorkspace($this, $guru, 'U1-MA');
    $this->get(route('inventory.import.index'))->assertForbidden();
});
