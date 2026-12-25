<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Lembar cek kamar asrama IV-10b (PRD-013 §14.4, OD-IV-48).
 *
 * Jumat 25 Des 2026 09.00. Asrama Putra Unit 1 (PONPES-U1), gedung A: A-101 (wali kamar akun `guru`) dan A-102. Barang
 * DM-12 A-101: Kursi 10 Baik, Lemari 1 Baik; A-102: Meja 2 Baik. Sesudah lokasi dibuat dan barang dipindah, asrama
 * sudah disatukan ke Sarpras.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ponpes = CoreFixtures::node($this->tenant, 'PONPES-U1');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $furniture = (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'FUR')->value('id');

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('dormitory.dormitories.store'), ['organization_id' => $this->ponpes->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $this->dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $this->dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $this->room = [];

    foreach (['A-101', 'A-102'] as $code) {
        $this->post(route('dormitory.rooms.store', ['building' => (string) DB::table('dm_buildings')->value('id')]), ['code' => $code, 'capacity_basis' => 'BED', 'composition' => 'KHUSUS_SANTRI'])->assertSessionHasNoErrors();
        $this->room[$code] = (string) DB::table('dm_rooms')->where('code', $code)->value('id');
    }

    // Wali kamar A-101 = akun `guru` (pegawai aktif).
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $this->guru = DevAccounts::user('guru');
    $this->guruMembership = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->value('id');
    app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $this->guruMembership, name: 'Wali', gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $this->post(route('dormitory.supervisors.store', ['room' => $this->room['A-101']]), ['membership_id' => $this->guruMembership, 'date' => '2026-11-20'])->assertSessionHasNoErrors();

    $items = [];

    foreach ([['A-101', 'Kursi', 10], ['A-101', 'Lemari', 1], ['A-102', 'Meja', 2]] as [$room, $name, $qty]) {
        $this->post(route('dormitory.inventory.store', ['room' => $this->room[$room]]), ['name' => $name, 'quantity' => (string) $qty, 'code' => '', 'note' => ''])->assertSessionHasNoErrors();
        $items[(string) DB::table('dm_inventory_items')->where('name', $name)->value('id')] = $furniture;
    }

    $this->sarpras = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sarpras, $this->tenant), $this->ponpes), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
    $this->actingAs($this->sarpras)->post(route('inventory.dormitories.locations.store', ['dormitory' => $this->dorm->id]))->assertSessionHasNoErrors();
    $this->actingAs($this->sarpras)->post(route('inventory.dormitories.move.store', ['dormitory' => $this->dorm->id]), ['categories' => $items])->assertSessionHasNoErrors();

    $this->kursi = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi')->sole();
    $this->lemari = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Lemari')->sole();
    $this->location = Location::query()->withoutGlobalScope('tenant')->where('dormitory_room_id', $this->room['A-101'])->sole();
    $this->flushSession();
});

/**
 * Isian lembar: semua barang sesuai catatan, kecuali yang diubah.
 *
 * @param  array<string, array{good?: int, minor?: int, major?: int, missing?: int}>  $changes
 * @return array<string, array<string, int|string>>
 */
function ivhSheet(mixed $test, array $changes = []): array
{
    $items = [];

    foreach ([$test->kursi, $test->lemari] as $asset) {
        $asset->refresh();
        $base = ['good' => $asset->qty_good, 'minor' => $asset->qty_minor, 'major' => $asset->qty_major, 'missing' => 0];
        $items[$asset->id] = array_merge($base, $changes[$asset->id] ?? [], ['token' => "{$asset->qty_good}-{$asset->qty_minor}-{$asset->qty_major}"]);
    }

    return $items;
}

function ivhAsGuru(mixed $test): void
{
    DevAccounts::chooseWorkspace($test, $test->guru, 'U1-MA');
    $test->actingAs($test->guru);
}

test('IV10-6 wali kamar mengisi cek: kursi 1 rusak ringan, 1 tidak ada → kondisi berubah, riwayat, aset tidak berkurang', function () {
    ivhAsGuru($this);
    $this->get(route('inventory.dormitory-rooms.check', ['room' => $this->room['A-101']]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inventory/dormitories/check')->has('rows', 2)->missing('rows.0.unit_value'));

    $response = $this->post(route('inventory.dormitory-rooms.check.store', ['room' => $this->room['A-101']]), [
        'items' => ivhSheet($this, [$this->kursi->id => ['good' => 8, 'minor' => 1, 'missing' => 1]]),
        'note' => 'Satu kursi patah kaki.',
    ])->assertSessionHasNoErrors();

    $check = DB::table('inv_room_checks')->sole();
    $response->assertRedirect(route('inventory.room-checks.show', ['check' => $check->id]));
    $this->kursi->refresh();
    expect([$this->kursi->qty_good, $this->kursi->qty_minor, $this->kursi->qty_major])->toBe([9, 1, 0])
        ->and((int) $check->item_count)->toBe(2)
        ->and((int) $check->problem_units)->toBe(1)
        ->and((int) $check->missing_units)->toBe(1)
        ->and($check->checked_by)->toBe($this->guruMembership)
        ->and((int) DB::table('inv_room_check_items')->where('asset_id', $this->kursi->id)->value('missing_good'))->toBe(1)
        ->and(DB::table('inv_asset_events')->where('asset_id', $this->kursi->id)->where('type', 'DICEK_KAMAR')->count())->toBe(1)
        ->and(DB::table('inv_asset_events')->where('asset_id', $this->lemari->id)->where('type', 'DICEK_KAMAR')->count())->toBe(0);

    $audit = DB::table('audit_logs')->where('action', 'inventory.room_checked')->sole();
    expect((string) $audit->changes)->not->toContain('patah kaki');

    // Detail & halaman barang kamar: wali kamar melihat, tanpa tombol ajukan penghapusan.
    $this->get(route('inventory.room-checks.show', ['check' => $check->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('check.missing_units', 1)->where('writeoffUrl', null));
    $this->get(route('inventory.dormitory-rooms.show', ['room' => $this->room['A-101']]))
        ->assertInertia(fn (Assert $page) => $page->where('canCheck', true)->where('checks.0.id', $check->id));
});

test('IV10-7 wali kamar kamar lain / penugasan berakhir 403; orang luar 404', function () {
    ivhAsGuru($this);
    $this->get(route('inventory.dormitory-rooms.check', ['room' => $this->room['A-102']]))->assertNotFound();

    // Penugasan diakhiri → tidak lagi boleh mengecek.
    DB::table('dm_room_supervisors')->where('membership_id', $this->guruMembership)->update(['end_on' => '2026-12-24']);
    $this->get(route('inventory.dormitory-rooms.check', ['room' => $this->room['A-101']]))->assertNotFound();

    // Kepala Lembaga U1 (izin lihat Sarpras) melihat halaman barang kamar, tetapi tidak mengisi lembar.
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->ponpes), 'kepala-lembaga');
    $this->flushSession();
    $this->actingAs($kepala)->get(route('inventory.dormitory-rooms.check', ['room' => $this->room['A-101']]))->assertForbidden();
    $this->actingAs($kepala)->get(route('inventory.dormitory-rooms.show', ['room' => $this->room['A-101']]))
        ->assertInertia(fn (Assert $page) => $page->where('canCheck', false));
});

test('IV10-8 total baris berubah atau aset dikunci sesudah lembar dibuka → ditolak', function () {
    ivhAsGuru($this);
    $store = route('inventory.dormitory-rooms.check.store', ['room' => $this->room['A-101']]);

    $this->post($store, ['items' => ivhSheet($this, [$this->kursi->id => ['good' => 9]])])
        ->assertSessionHasErrors(['items.'.$this->kursi->id => sprintf('Jumlah %s harus tetap 10 (Baik + Rusak ringan + Rusak berat + Tidak ada).', $this->kursi->code)]);

    $sheet = ivhSheet($this);
    // Kursi dipinjam 2 sesudah lembar dibuka.
    DB::table('inv_assets')->where('id', $this->kursi->id)->update(['qty_loaned' => 2]);
    $this->post($store, ['items' => $sheet])
        ->assertSessionHasErrors(['form' => "Barang {$this->kursi->code} berubah sejak lembar dibuka (mis. dipinjam atau dipindah). Muat ulang halaman lalu isi lagi."]);

    expect(DB::table('inv_room_checks')->count())->toBe(0);

    // Lembar baru: yang dipinjam tidak ikut dicek (8 yang bisa dicek).
    $this->get(route('inventory.dormitory-rooms.check', ['room' => $this->room['A-101']]))
        ->assertInertia(fn (Assert $page) => $page->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $this->kursi->id)['checkable']['good'] === 8));
});

test('IV10-9 Admin Sarpras mengajukan penghapusan Hilang dari hasil cek: terisi barang & jumlah, lalu tertaut', function () {
    ivhAsGuru($this);
    $this->post(route('inventory.dormitory-rooms.check.store', ['room' => $this->room['A-101']]), [
        'items' => ivhSheet($this, [$this->kursi->id => ['good' => 8, 'missing' => 2], $this->lemari->id => ['good' => 0, 'missing' => 1]]),
    ])->assertSessionHasNoErrors();
    $checkId = (string) DB::table('inv_room_checks')->value('id');
    expect(Asset::query()->withoutGlobalScope('tenant')->whereKey($this->lemari->id)->value('qty_good'))->toBe(1);

    $this->flushSession();
    $this->actingAs($this->sarpras)->get(route('inventory.room-checks.show', ['check' => $checkId]))
        ->assertInertia(fn (Assert $page) => $page->where('writeoffUrl', '/sarpras/penghapusan/ajukan?cek='.$checkId));
    $this->get('/sarpras/penghapusan/ajukan?cek='.$checkId)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('preselected', 2)
            ->where('prefill.reason', 'HILANG')
            ->where('prefill.quantities.'.$this->kursi->id.'.good', 2)
            ->where('prefill.quantities.'.$this->lemari->id.'.good', 1));

    $this->post(route('inventory.writeoffs.store'), [
        'items' => [
            ['asset_id' => $this->kursi->id, 'qty_good' => 2, 'qty_minor' => 0, 'qty_major' => 0],
            ['asset_id' => $this->lemari->id, 'qty_good' => 1, 'qty_minor' => 0, 'qty_major' => 0],
        ],
        'reason' => 'HILANG',
        'explanation' => 'Tidak ditemukan saat cek barang kamar 2026-12-25.',
        'room_check_id' => $checkId,
    ])->assertSessionHasNoErrors();

    $writeoff = Writeoff::query()->withoutGlobalScope('tenant')->sole();
    expect(DB::table('inv_room_checks')->where('id', $checkId)->value('writeoff_id'))->toBe($writeoff->id);
    $this->get(route('inventory.room-checks.show', ['check' => $checkId]))
        ->assertInertia(fn (Assert $page) => $page->where('writeoffUrl', null)->where('writeoff.number', $writeoff->number));
});

test('Beranda wali kamar: kartu Cek barang kamar sampai kamarnya dicek; Kamar saya & panel lokasi menampilkan cek terakhir', function () {
    ivhAsGuru($this);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->contains('key', 'inventory.room_checks_due')));

    $this->post(route('inventory.dormitory-rooms.check.store', ['room' => $this->room['A-101']]), ['items' => ivhSheet($this)])->assertSessionHasNoErrors();
    expect(DB::table('inv_asset_events')->where('type', 'DICEK_KAMAR')->count())->toBe(0);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => ! collect($cards)->contains('key', 'inventory.room_checks_due')));
    $this->get('/kamar-saya')->assertInertia(fn (Assert $page) => $page->where('inventory.'.$this->room['A-101'].'.unified', true));

    $this->flushSession();
    $this->actingAs($this->sarpras)->get(route('inventory.locations.index', ['lembaga' => $this->ponpes->id, 'lokasi' => $this->location->id]))
        ->assertInertia(fn (Assert $page) => $page->where('nodes', fn ($nodes) => collect($nodes)->firstWhere('id', $this->location->id)['last_check']['checked_on'] === '2026-12-25'));
});
