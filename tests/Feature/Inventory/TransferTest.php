<?php

use Carbon\CarbonImmutable;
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
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Mutasi lokasi IV-3 (PRD-013 §7). Hari ini 20 Des 2026. Pohon Unit 1: Gedung A → Lantai 2 → Kelas 8A (asal),
 * Lab Komputer, Aula. Pohon Unit 3: Gedung SMK → Bengkel. Barang milik MTs Unit 1, diterima 10 Des 2026 di Kelas 8A:
 * 3 laptop per unit + 40 kursi kolektif (38 Baik, 2 Rusak ringan).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $floor = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Floor, 'L2', 'Lantai 2', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $floor->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->lab = $locations->create($this->tenant->id, $unit1->id, $floor->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);
    $this->hall = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'AULA', 'Aula', RoomType::Hall);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smk = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $this->workshop = $locations->create($this->tenant->id, $unit3->id, $smk->id, LocationLevel::Room, 'BKL', 'Bengkel', RoomType::Workshop);

    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id,
        'location_id' => $this->classroom->id,
        'received_on' => '2026-12-10',
        'source' => 'HIBAH',
        'lines' => [
            ['category_id' => $category('KOM'), 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '3', 'unit_value' => '7000000'],
            ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'qty_minor' => '2', 'unit_value' => '350000'],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->laptops = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Laptop guru')->orderBy('code')->get();
    $this->chairs = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->firstOrFail();
    $this->receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
});

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function ivmMove(array $values = []): array
{
    return array_merge(['moved_on' => '2026-12-18', 'reason' => 'Ruang 8A dipakai lab bahasa'], $values);
}

test('IV3-1: pindahkan 3 laptop dari daftar; kode tetap, riwayat Dipindah, mutasi & audit tercatat', function () {
    $response = $this->post(route('inventory.transfers.store'), ivmMove([
        'aset' => $this->laptops->pluck('id')->all(),
        'location_id' => $this->lab->id,
    ]))->assertSessionHasNoErrors();

    $transferId = (string) DB::table('inv_transfers')->value('id');
    $response->assertRedirect(route('inventory.transfers.show', ['transfer' => $transferId]));

    $moved = Asset::query()->withoutGlobalScope('tenant')->whereIn('id', $this->laptops->pluck('id'))->orderBy('code')->get();
    expect($moved->pluck('location_id')->unique()->all())->toBe([$this->lab->id])
        ->and($moved->pluck('code')->all())->toBe($this->laptops->pluck('code')->all())
        ->and(DB::table('inv_transfer_items')->where('transfer_id', $transferId)->count())->toBe(3);

    $event = DB::table('inv_asset_events')->where('asset_id', $this->laptops[0]->id)->where('type', 'DIPINDAH')->first();
    expect($event->happened_on)->toBe('2026-12-18')
        ->and(json_decode((string) $event->details, true))->toEqual(['dari' => 'Kelas 8A', 'ke' => 'Lab Komputer', 'alasan' => 'Ruang 8A dipakai lab bahasa']);

    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::ASSETS_MOVED)->get();
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->changes, true))->toEqual(['barang' => 3, 'ruangan' => 'Lab Komputer']);

    $this->get(route('inventory.transfers.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/transfers/index')
        ->has('transfers', 1)
        ->where('transfers.0.items', 3)
        ->where('transfers.0.to_location', 'Lab Komputer'));
    $this->get(route('inventory.transfers.show', ['transfer' => $transferId]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/transfers/show')
        ->has('items', 3)
        ->where('items.0.from_location', 'Kelas 8A'));

    // Mutasi tidak bisa diubah/dihapus (database).
    expect(fn () => DB::table('inv_transfers')->where('id', $transferId)->delete())->toThrow(Exception::class);
});

test('IV3-2 & IV3-3: kolektif dipindah sebagian jadi aset baru; sisa 1 ditolak; satu buah jadi per unit; semua = pindah utuh', function () {
    // 39 dari 40 → sisa 1: ditolak.
    $this->post(route('inventory.assets.move', ['asset' => $this->chairs->id]), ivmMove(['location_id' => $this->hall->id, 'qty_good' => '38', 'qty_minor' => '1']))
        ->assertSessionHasErrorsIn('move', ['qty_good']);

    // 10 (8 Baik, 2 Rusak ringan) ke Aula.
    $response = $this->post(route('inventory.assets.move', ['asset' => $this->chairs->id]), ivmMove(['location_id' => $this->hall->id, 'qty_good' => '8', 'qty_minor' => '2', 'qty_major' => '']))
        ->assertSessionHasNoErrors();

    $part = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->where('id', '!=', $this->chairs->id)->firstOrFail();
    $response->assertRedirect(route('inventory.assets.show', ['asset' => $part->id]));
    $chairs = $this->chairs->fresh();

    expect([$chairs->qty_good, $chairs->qty_minor, $chairs->qty_major, $chairs->location_id])->toBe([30, 0, 0, $this->classroom->id])
        ->and([$part->code, $part->tracking->value, $part->qty_good, $part->qty_minor, $part->location_id])->toBe(['U1-MTS-FUR-2026-0002', 'KOLEKTIF', 8, 2, $this->hall->id])
        ->and([$part->unit_value, $part->receipt_id, $part->acquired_on->toDateString()])->toBe([350000, $chairs->receipt_id, '2026-12-10'])
        ->and(DB::table('inv_transfer_items')->where('asset_id', $chairs->id)->value('new_asset_id'))->toBe($part->id);

    expect(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $chairs->id)->where('type', 'DIPECAH')->value('details'), true))
        ->toMatchArray(['jumlah' => 10, 'kode_baru' => 'U1-MTS-FUR-2026-0002', 'ke' => 'Aula'])
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $part->id)->where('type', 'DIPECAH_DARI')->value('details'), true))
        ->toMatchArray(['kode_asal' => $chairs->code, 'dari' => 'Kelas 8A']);

    // Satu buah → aset per unit.
    $this->post(route('inventory.assets.move', ['asset' => $chairs->id]), ivmMove(['location_id' => $this->lab->id, 'qty_good' => '1']))->assertSessionHasNoErrors();
    $single = Asset::query()->withoutGlobalScope('tenant')->where('location_id', $this->lab->id)->where('name', 'Kursi siswa')->firstOrFail();
    expect([$single->tracking->value, $single->qty_good])->toBe(['UNIT', 1]);

    // Semua sisa (29) → pindah utuh, kode tetap.
    $this->post(route('inventory.assets.move', ['asset' => $chairs->id]), ivmMove(['location_id' => $this->hall->id, 'qty_good' => '29']))->assertSessionHasNoErrors();
    expect($chairs->fresh()->location_id)->toBe($this->hall->id)
        ->and(Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->count())->toBe(3);
});

test('IV3-4 & IV3-6: tujuan di pohon lembaga lain, tujuan = asal, tanggal masa depan / sebelum mutasi terakhir ditolak', function () {
    $laptop = $this->laptops[0];
    $move = fn (array $values) => $this->post(route('inventory.assets.move', ['asset' => $laptop->id]), ivmMove($values));

    $move(['location_id' => $this->workshop->id])->assertSessionHasErrorsIn('move', ['location_id']);
    $move(['location_id' => $this->classroom->id])->assertSessionHasErrorsIn('move', ['location_id' => "{$laptop->code} sudah berada di Kelas 8A."]);
    $move(['location_id' => $this->lab->id, 'moved_on' => '2026-12-21'])->assertSessionHasErrorsIn('move', ['moved_on' => 'Tanggal pindah tidak boleh di masa depan.']);
    $move(['location_id' => $this->lab->id, 'moved_on' => '2026-12-09'])->assertSessionHasErrorsIn('move', ['moved_on']);
    $move(['location_id' => $this->lab->id, 'reason' => 'abc'])->assertSessionHasErrorsIn('move', ['reason']);

    $move(['location_id' => $this->lab->id, 'moved_on' => '2026-12-18'])->assertSessionHasNoErrors();
    $move(['location_id' => $this->hall->id, 'moved_on' => '2026-12-15'])
        ->assertSessionHasErrorsIn('move', ['moved_on' => "{$laptop->code} terakhir dipindah 18-12-2026; tanggal pindah tidak boleh sebelum itu."]);

    expect($laptop->fresh()->location_id)->toBe($this->lab->id);
});

test('IV3-5, IV3-7, IV3-8: barang dibatalkan, tanpa izin kelola, ruangan berisi barang dinonaktifkan, batal penerimaan sesudah mutasi', function () {
    // IV3-8: sesudah dipindah, penerimaan tidak bisa dibatalkan.
    $this->post(route('inventory.transfers.store'), ivmMove(['aset' => [$this->laptops[0]->id], 'location_id' => $this->lab->id]))->assertSessionHasNoErrors();
    $this->post(route('inventory.receipts.void', ['receipt' => $this->receipt->id]), ['reason' => 'Salah pilih lembaga'])
        ->assertSessionHasErrorsIn("void-{$this->receipt->id}", ['reason']);

    // IV3-7: Kelas 8A masih berisi 2 laptop + kursi.
    expect(fn () => app(ManageLocations::class)->setActive($this->classroom, false))
        ->toThrow(InventoryException::class, 'Kelas 8A masih berisi 3 barang aktif.');

    // IV3-5: barang dibatalkan ikut dipilih.
    DB::table('inv_assets')->where('id', $this->laptops[1]->id)->update(['status' => 'DIBATALKAN']);
    $this->post(route('inventory.transfers.store'), ivmMove(['aset' => [$this->laptops[1]->id, $this->laptops[2]->id], 'location_id' => $this->lab->id]))
        ->assertSessionHasErrorsIn('move', ['aset']);
    expect($this->laptops[2]->fresh()->location_id)->toBe($this->classroom->id);

    // Kepala Unit 1: boleh lihat, tidak boleh kelola → 403. Kepala SMK (Unit 3): di luar cakupan → 404.
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.assets.move', ['asset' => $this->laptops[2]->id]), ivmMove(['location_id' => $this->lab->id]))->assertForbidden();
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[2]->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('moveRooms', []));

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->post(route('inventory.transfers.store'), ivmMove(['aset' => [$this->laptops[2]->id], 'location_id' => $this->lab->id]))->assertNotFound();
    $this->get(route('inventory.transfers.show', ['transfer' => DB::table('inv_transfers')->value('id')]))->assertNotFound();
});

test('pop-up Pindahkan: ruangan tujuan disaring sesuai pemilik, tanpa ruangan asal', function () {
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[0]->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)
            ->where('moveRooms', fn ($rooms) => collect($rooms)->pluck('label')->sort()->values()->all() === ['Gedung A › Aula', 'Gedung A › Lantai 2 › Lab Komputer'])
            ->where('today', '2026-12-20'));
});
