<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Maintenance\Maintenance;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Perawatan IV-6b (PRD-013 §10.2–10.6). Hari ini 24 Des 2026. Barang MTs Unit 1 di Kelas 8A: 2 laptop per unit + 40
 * kursi kolektif (semua Baik). Rina (guru MTs) PIC Kelas 8A; Dodi guru SMK Unit 3.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 09:00:00', BusinessClock::timezone()));
    Storage::fake('local');

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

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

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = function (string $name, string $email, string $organizationId) use ($catalog): array {
        $membershipId = app(CreateEmployee::class)->handle(new NewEmployeeData(
            tenantId: $this->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
            address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
            employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
            organizationId: $organizationId, positionId: $catalog(CatalogKind::Position, 'GURU'),
        ))->membership_id;

        return [$membershipId, User::factory()->create(['email' => $email, 'person_id' => DB::table('memberships')->where('id', $membershipId)->value('person_id')])];
    };
    [$this->rina, $this->rinaUser] = $employee('Rina Kartika', 'rina@educore.test', $this->mts->id);
    [$this->dodi, $this->dodiUser] = $employee('Dodi Saputra', 'dodi@educore.test', CoreFixtures::node($this->tenant, 'U3-SMK')->id);
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->classroom->id, $this->rina, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
});

function ivrAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivrAsset(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

/**
 * Laporan kerusakan oleh Rina, langsung diterima admin. Kembalikan laporannya.
 */
function ivrDamaged(mixed $test, Asset $asset, string $severity, int $quantity = 1): DamageReport
{
    ivrAs($test, $test->rinaUser);
    $test->post(route('inventory.my-damage.store'), [
        'asset_id' => $asset->id, 'severity' => $severity, 'quantity' => (string) $quantity,
        'description' => 'Rusak saat dipakai kegiatan kelas.', 'photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)],
    ])->assertSessionHasNoErrors();
    $report = DamageReport::query()->withoutGlobalScope('tenant')->where('asset_id', $asset->id)->latest('created_at')->firstOrFail();
    ivrAs($test, $test->admin);
    $test->post(route('inventory.damage.accept', ['report' => $report->id]), [])->assertSessionHasNoErrors();

    return $report;
}

function ivrLatest(): Maintenance
{
    return Maintenance::query()->withoutGlobalScope('tenant')->latest('created_at')->orderByDesc('id')->firstOrFail();
}

test('IV6-7 & IV6-8: perawatan laptop rusak ringan oleh vendor mengunci pinjam/pindah/koreksi; selesai Baik dengan biaya', function () {
    $report = ivrDamaged($this, $this->laptops[0], 'RUSAK_RINGAN');

    $this->get(route('inventory.damage.show', ['report' => $report->id]))->assertInertia(fn (Assert $page) => $page->where('canStartMaintenance', true)->where('maintenanceId', null));
    $this->get(route('inventory.maintenance.create', ['laporan' => $report->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/maintenance/create')->where('report.severity', 'RUSAK_RINGAN')->where('asset.id', $this->laptops[0]->id));

    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[0]->id, 'report_id' => $report->id, 'handled_by' => 'VENDOR', 'vendor_name' => '', 'started_on' => '2026-12-24'])
        ->assertSessionHasErrors('vendor_name', null, 'maintenance');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[0]->id, 'report_id' => $report->id, 'handled_by' => 'VENDOR', 'vendor_name' => 'CV Sinar Teknik', 'started_on' => '2026-11-01'])
        ->assertSessionHasErrors('started_on', null, 'maintenance');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[0]->id, 'report_id' => $report->id, 'handled_by' => 'VENDOR', 'vendor_name' => 'CV Sinar Teknik', 'started_on' => '2026-12-23'])
        ->assertSessionHasNoErrors();
    $maintenance = ivrLatest();
    $laptop = ivrAsset($this->laptops[0]);
    expect($laptop->status->value)->toBe('DALAM_PERBAIKAN')->and($laptop->qty_repair_minor)->toBe(1)
        ->and($maintenance->kind->value)->toBe('PERBAIKAN')->and($maintenance->report_id)->toBe($report->id);

    // Laporan yang sama tidak bisa dipakai perawatan kedua.
    $this->get(route('inventory.damage.show', ['report' => $report->id]))->assertInertia(fn (Assert $page) => $page->where('canStartMaintenance', false)->where('maintenanceId', $maintenance->id));

    // Terkunci: pinjam, pindah, koreksi kondisi.
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'responsible_id' => '',
        'purpose' => 'Rapat guru', 'loaned_on' => '2026-12-24', 'due_on' => '2026-12-26', 'items' => [['asset_id' => $this->laptops[0]->id, 'quantity' => '1']],
    ])->assertSessionHasErrors();
    $other = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->classroom->parent_id, LocationLevel::Room, '8B', 'Kelas 8B', RoomType::Classroom);
    $this->post(route('inventory.transfers.store'), ['aset' => [$this->laptops[0]->id], 'location_id' => $other->id, 'moved_on' => '2026-12-24', 'reason' => 'Pindah kelas'])->assertSessionHasErrors('aset', null, 'move');
    $this->post(route('inventory.assets.condition', ['asset' => $this->laptops[0]->id]), ['condition' => 'BAIK', 'reason' => 'Salah catat kondisi'])->assertSessionHasErrors();
    expect(ivrAsset($this->laptops[0])->location_id)->toBe($this->classroom->id);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.in_repair')['value'] === 1));
    $this->get(route('inventory.damage.index', ['tab' => 'perbaikan']))->assertInertia(fn (Assert $page) => $page->has('maintenances', 1)->where('running', 1)->where('maintenances.0.handled_by', 'Vendor CV Sinar Teknik'));
    $this->get(route('inventory.assets.index', ['status' => 'DALAM_PERBAIKAN']))->assertInertia(fn (Assert $page) => $page->has('assets', 1));

    // Selesai: jumlah hasil harus sama; lalu Baik dengan biaya & nota.
    $this->post(route('inventory.maintenance.finish', ['maintenance' => $maintenance->id]), ['finished_on' => '2026-12-24', 'result_good' => '0', 'result_minor' => '0', 'result_major' => '0'])
        ->assertSessionHasErrors('result', null, 'finish');
    $this->post(route('inventory.maintenance.finish', ['maintenance' => $maintenance->id]), [
        'finished_on' => '2026-12-24', 'result_good' => '1', 'result_minor' => '0', 'result_major' => '0', 'cost' => '350.000',
        'document_number' => 'INV/ST/1224', 'invoice' => UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $laptop = ivrAsset($this->laptops[0]);
    $maintenance->refresh();
    expect($laptop->status->value)->toBe('AKTIF')->and($laptop->qty_good)->toBe(1)->and($laptop->qty_minor)->toBe(0)->and($laptop->qty_repair_minor)->toBe(0)
        ->and($maintenance->status->value)->toBe('SELESAI')->and($maintenance->cost)->toBe(350000)
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $laptop->id)->where('type', 'PERAWATAN_SELESAI')->value('details'), true))
        ->toMatchArray(['biaya' => 350000, 'hasil' => ['baik' => 1, 'rusak_ringan' => 0, 'rusak_berat' => 0]])
        ->and(DB::table('audit_logs')->where('action', 'inventory.maintenance_finished')->count())->toBe(1);
    $this->get(route('inventory.maintenance.invoice', ['maintenance' => $maintenance->id]))->assertOk();
    $this->post(route('inventory.maintenance.cancel', ['maintenance' => $maintenance->id]), ['reason' => 'Salah catat perawatan'])->assertSessionHasErrors('reason', null, 'cancel');

    // PIC ruangan melihat perawatan tanpa biaya & nota; riwayat aset tanpa biaya.
    ivrAs($this, $this->rinaUser);
    $this->get(route('inventory.maintenance.show', ['maintenance' => $maintenance->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canSeeCost', false)->where('maintenance.cost', null)->where('maintenance.has_invoice', false)->where('canManage', false));
    $this->get(route('inventory.maintenance.invoice', ['maintenance' => $maintenance->id]))->assertNotFound();
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[0]->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('history', fn ($history) => ! array_key_exists('biaya', collect($history)->firstWhere('type', 'PERAWATAN_SELESAI')['details'])));
});

test('IV6-9: perawatan 4 kursi rusak berat → hasil 3 Baik, 1 Rusak berat; jumlah diperbaiki kembali 0', function () {
    ivrDamaged($this, $this->chairs, 'RUSAK_BERAT', 4);
    expect(ivrAsset($this->chairs)->qty_major)->toBe(4);

    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->chairs->id, 'kind' => 'PERBAIKAN', 'qty_major' => '5', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasErrors('qty_major', null, 'maintenance');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->chairs->id, 'kind' => 'PERBAIKAN', 'qty_major' => '4', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasNoErrors();
    $chairs = ivrAsset($this->chairs);
    expect($chairs->status->value)->toBe('AKTIF')->and($chairs->qty_repair_major)->toBe(4)->and($chairs->availableToLend())->toBe(36);

    // Kolektif yang sebagian dirawat tidak bisa dipindah.
    $other = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->classroom->parent_id, LocationLevel::Room, '8C', 'Kelas 8C', RoomType::Classroom);
    $this->post(route('inventory.transfers.store'), ['aset' => [$this->chairs->id], 'location_id' => $other->id, 'moved_on' => '2026-12-24', 'reason' => 'Pindah kelas'])->assertSessionHasErrors('aset', null, 'move');

    $this->post(route('inventory.maintenance.finish', ['maintenance' => ivrLatest()->id]), ['finished_on' => '2026-12-24', 'result_good' => '3', 'result_minor' => '0', 'result_major' => '1'])
        ->assertSessionHasNoErrors();
    $chairs = ivrAsset($this->chairs);
    expect($chairs->qty_good)->toBe(39)->and($chairs->qty_major)->toBe(1)->and($chairs->repairQuantity())->toBe(0)->and($chairs->quantity())->toBe(40);
});

test('servis rutin kursi Baik mengurangi jumlah yang bisa dipinjam; batal mengembalikan; per unit rusak tidak bisa servis rutin', function () {
    ivrAs($this, $this->admin);
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->chairs->id, 'kind' => 'SERVIS_RUTIN', 'qty_good' => '10', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasNoErrors();
    expect(ivrAsset($this->chairs)->availableToLend())->toBe(30);
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'responsible_id' => '',
        'purpose' => 'Lomba kelas', 'loaned_on' => '2026-12-24', 'due_on' => '2026-12-26', 'items' => [['asset_id' => $this->chairs->id, 'quantity' => '31']],
    ])->assertSessionHasErrors();

    $maintenance = ivrLatest();
    $this->post(route('inventory.maintenance.cancel', ['maintenance' => $maintenance->id]), ['reason' => ''])->assertSessionHasErrors('reason', null, 'cancel');
    $this->post(route('inventory.maintenance.cancel', ['maintenance' => $maintenance->id]), ['reason' => 'Salah pilih barang'])->assertSessionHasNoErrors();
    $chairs = ivrAsset($this->chairs);
    expect($chairs->availableToLend())->toBe(40)->and($chairs->qty_good)->toBe(40)->and($maintenance->fresh()->status->value)->toBe('DIBATALKAN')
        ->and(DB::table('inv_asset_events')->where('asset_id', $chairs->id)->where('type', 'PERAWATAN_BATAL')->count())->toBe(1);

    ivrDamaged($this, $this->laptops[1], 'RUSAK_BERAT');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[1]->id, 'kind' => 'SERVIS_RUTIN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasErrors('kind', null, 'maintenance');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[0]->id, 'kind' => 'PERBAIKAN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasErrors('kind', null, 'maintenance');
    expect(DB::table('inv_maintenances')->where('status', 'BERJALAN')->count())->toBe(0);
});

test('IV6-10: kepala (izin lihat) & petugas lembaga lain tidak bisa mengelola perawatan; halaman cek QR barang dirawat tetap aktif', function () {
    ivrAs($this, $this->admin);
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[0]->id, 'kind' => 'SERVIS_RUTIN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])
        ->assertSessionHasNoErrors();
    $maintenance = ivrLatest();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivrAs($this, $smk);
    $this->get(route('inventory.maintenance.create', ['aset' => $this->laptops[1]->id]))->assertNotFound();
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[1]->id, 'kind' => 'SERVIS_RUTIN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])->assertNotFound();
    $this->get(route('inventory.maintenance.show', ['maintenance' => $maintenance->id]))->assertNotFound();
    $this->post(route('inventory.maintenance.finish', ['maintenance' => $maintenance->id]), ['finished_on' => '2026-12-24', 'result_good' => '1'])->assertNotFound();

    ivrAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.maintenance.show', ['maintenance' => $maintenance->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('canSeeCost', true));
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[1]->id, 'kind' => 'SERVIS_RUTIN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])->assertForbidden();
    $this->post(route('inventory.maintenance.cancel', ['maintenance' => $maintenance->id]), ['reason' => 'Tidak jadi diservis'])->assertForbidden();

    $token = (string) DB::table('inv_assets')->where('id', $this->laptops[0]->id)->value('verify_token');
    $this->get(route('inventory.assets.verify', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('asset.active', true));
    expect(ivrAsset($this->laptops[0])->status->value)->toBe('DALAM_PERBAIKAN');
});
