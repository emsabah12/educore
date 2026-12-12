<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetLabels;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Label QR aset & halaman cek publik IV-2b (PRD-013 §6.5). Data: 2 laptop per unit + 1 proyektor milik MTs Unit 1
 * di Kelas 8A (pohon Unit 1).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $room = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id,
        'location_id' => $room->id,
        'received_on' => '2026-12-10',
        'source' => 'HIBAH',
        'lines' => [
            ['category_id' => $category('KOM'), 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '2', 'serials' => ['SN-RAHASIA-1']],
            ['category_id' => $category('ELK'), 'name' => 'Proyektor', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '6500000'],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->assets = Asset::query()->withoutGlobalScope('tenant')->orderBy('code')->get();
    $this->receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
});

test('cetak label: aset aktif urut kode, QR ke /cek/aset, tercatat di audit', function () {
    $ids = $this->assets->pluck('id')->all();

    $this->post(route('inventory.labels.print'), ['aset' => array_reverse($ids), 'kembali' => '/sarpras/aset?page=1'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('print/asset-labels')
            ->has('labels', 3)
            ->where('labels.0.code', $this->assets[0]->code)
            ->where('labels.0.organization', $this->mts->name)
            ->where('labels.0.url', AssetLabels::verifyUrl($this->assets[0]->verify_token))
            ->where('labels.0.qr', '/sarpras/label/qr/'.$this->assets[0]->verify_token)
            ->where('skipped', 0)
            ->where('backUrl', '/sarpras/aset?page=1'));

    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::LABELS_PRINTED)->get();
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->changes, true))->toEqual(['label' => 3])
        ->and($audit[0]->organization_id)->toBe($this->mts->id);

    // Tautan kembali hanya ke halaman Sarpras di aplikasi ini.
    $this->post(route('inventory.labels.print'), ['aset' => $ids, 'kembali' => 'https://contoh.test/x'])
        ->assertInertia(fn (Assert $page) => $page->where('backUrl', '/sarpras/aset'));

    // Gambar QR: SVG, hanya untuk yang login.
    $this->get(route('inventory.labels.qr', ['token' => $this->assets[0]->verify_token]))
        ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
});

test('cetak label: aset dibatalkan & di luar izin kelola dilewati; maks. 210; tanpa izin kelola 404', function () {
    $this->post(route('inventory.receipts.void', ['receipt' => $this->receipt->id]), ['reason' => 'Salah pilih lembaga'])->assertSessionHasNoErrors();
    $ids = $this->assets->pluck('id')->all();

    $this->post(route('inventory.labels.print'), ['aset' => $ids])->assertNotFound();

    $this->post(route('inventory.labels.print'), ['aset' => array_fill(0, 211, $ids[0])])
        ->assertSessionHasErrors(['aset' => 'Paling banyak 210 label sekali cetak.']);

    // Kepala SMK (Unit 3) tidak mengelola barang MTs Unit 1.
    DB::table('inv_assets')->update(['status' => 'AKTIF']);
    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->post(route('inventory.labels.print'), ['aset' => $ids])->assertNotFound();
});

test('halaman cek publik: aktif, dibatalkan, kode acak 404; tanpa lokasi/nilai/nomor seri (IV2-8)', function () {
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $laptop = $this->assets->firstWhere('serial_number', 'SN-RAHASIA-1');

    $response = $this->get(route('inventory.assets.verify', ['token' => $laptop->verify_token]))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/verify-asset')
            ->where('asset.active', true)
            ->where('asset.code', $laptop->code)
            ->where('asset.name', 'Laptop guru')
            ->where('asset.category', 'Komputer')
            ->where('asset.organization', $this->mts->name)
            ->missing('asset.location')
            ->missing('asset.serial_number')
            ->missing('asset.unit_value'));
    expect($response->getContent())->not->toContain('SN-RAHASIA-1')->not->toContain('Kelas 8A');

    DB::table('inv_assets')->where('id', $laptop->id)->update(['status' => 'DIBATALKAN']);
    $this->get(route('inventory.assets.verify', ['token' => $laptop->verify_token]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('asset.active', false)->where('asset.status_label', 'Dibatalkan'));

    $this->get('/cek/aset/'.str_repeat('a', 32))->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('asset', null));
    $this->get('/cek/aset/bukan-kode')->assertNotFound();

    // Gambar QR tidak terbuka tanpa login.
    $this->get(route('inventory.labels.qr', ['token' => $laptop->verify_token]))->assertRedirect();
});
