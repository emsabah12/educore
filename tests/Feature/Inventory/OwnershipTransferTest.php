<?php

use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Application\Notification\EmailNotice;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransfer;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Pindah kepemilikan antar lembaga IV-12a (PRD-013 §16). Hari ini 25 Des 2026. Pohon Unit 1: Gedung A → Kelas 8A
 * (asal), Lab MA. Pohon Unit 3: Gedung SMK → Bengkel. Barang MTs Unit 1 diterima 10 Des 2026 di Kelas 8A: 2 laptop
 * per unit + 40 kursi kolektif. Sari = Admin Sarpras MTs (tanpa izin di MA), Maya = Admin Sarpras MA, Dodi = Admin
 * Sarpras SMK.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->ma = CoreFixtures::node($this->tenant, 'U1-MA');
    $smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->lab = $locations->create($this->tenant->id, $this->ma->id, $building->id, LocationLevel::Room, 'LABMA', 'Lab MA', RoomType::Lab);
    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $smkBuilding = $locations->create($this->tenant->id, $unit3->id, null, LocationLevel::Building, 'GS', 'Gedung SMK', null);
    $this->workshop = $locations->create($this->tenant->id, $unit3->id, $smkBuilding->id, LocationLevel::Room, 'BKL', 'Bengkel', RoomType::Workshop);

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
    $this->receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();

    $officer = function (mixed $organization): User {
        $user = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $this->tenant), $organization), InventoryAccess::ROLE_ADMIN_SARPRAS);

        return $user;
    };
    $this->sari = $officer($this->mts);
    $this->maya = $officer($this->ma);
    $this->dodi = $officer($smk);
});

function ivtAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivtAsset(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

function ivtLatest(): OwnershipTransfer
{
    return OwnershipTransfer::query()->withoutGlobalScope('tenant')->latest('created_at')->orderByDesc('id')->firstOrFail();
}

/**
 * @param  list<array<string, string>>  $items
 * @return array<string, mixed>
 */
function ivtPayload(mixed $test, array $items, array $overrides = []): array
{
    return array_merge(['items' => $items, 'to_organization_id' => $test->ma->id, 'reason' => 'Laptop dipakai Lab MA mulai semester genap'], $overrides);
}

/** MTs mengajukan laptop pertama + 10 kursi Baik ke MA. */
function ivtSubmit(mixed $test): OwnershipTransfer
{
    ivtAs($test, $test->sari);
    $test->post(route('inventory.ownership-transfers.store'), ivtPayload($test, [
        ['asset_id' => $test->laptops[0]->id],
        ['asset_id' => $test->chairs->id, 'qty_good' => '10'],
    ]))->assertSessionHasNoErrors();

    return ivtLatest();
}

test('IV12-1: MTs mengajukan 1 laptop + 10 dari 40 kursi ke MA → Diajukan, barang terkunci, audit tanpa alasan', function () {
    $transfer = ivtSubmit($this);

    expect($transfer->number)->toBe('PK-2026-0001')
        ->and($transfer->status->value)->toBe('DIAJUKAN')
        ->and([$transfer->from_organization_id, $transfer->to_organization_id])->toBe([$this->mts->id, $this->ma->id])
        ->and(ivtAsset($this->laptops[0])->status->value)->toBe('DIAJUKAN_PINDAH')
        ->and(ivtAsset($this->chairs)->qty_transfer_good)->toBe(10)
        ->and(ivtAsset($this->chairs)->status->value)->toBe('AKTIF')
        ->and(DB::table('inv_ownership_transfer_items')->where('transfer_id', $transfer->id)->pluck('old_code')->sort()->values()->all())
        ->toBe([$this->chairs->code, $this->laptops[0]->code]);

    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::OWNERSHIP_TRANSFER_SUBMITTED)->sole();
    expect(json_decode((string) $audit->changes, true))->toEqual(['nomor' => 'PK-2026-0001', 'dari' => $this->mts->id, 'ke' => $this->ma->id, 'barang' => 2, 'total_nilai' => 10500000]);

    // Saringan status "Diajukan pindah" & kotak di detail aset; tab Mutasi berlencana untuk petugas MA.
    $this->get(route('inventory.assets.index', ['status' => 'DIAJUKAN_PINDAH']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('assets', 2));
    $this->get(route('inventory.assets.show', ['asset' => $this->chairs->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('ownershipTransfers', 1)->where('ownershipTransfers.0.quantity', 10)->where('transferFree.good', 30));
    ivtAs($this, $this->maya);
    $this->get(route('inventory.transfers.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ownership.pending', 1)->has('ownership.rows', 1)->where('ownership.rows.0.awaiting_me', true));

    // Barang yang sama tidak bisa masuk pengajuan lain; dua lembaga asal dalam satu pengajuan ditolak.
    ivtAs($this, $this->admin);
    $this->post(route('inventory.ownership-transfers.store'), ivtPayload($this, [['asset_id' => $this->laptops[0]->id]]))
        ->assertSessionHasErrorsIn('ownership', ['items.0.asset_id']);
    $this->post(route('inventory.ownership-transfers.store'), ivtPayload($this, [['asset_id' => $this->laptops[1]->id]], ['to_organization_id' => $this->mts->id]))
        ->assertSessionHasErrorsIn('ownership', ['to_organization_id']);
});

test('IV12-2: laptop yang diajukan pindah tidak bisa dipinjam, dipindah ruangan, dikoreksi, atau diajukan hapus', function () {
    ivtSubmit($this);
    $laptop = ivtAsset($this->laptops[0]);
    expect($laptop->availableToLend())->toBe(0)->and(ivtAsset($this->chairs)->availableToLend())->toBe(30);

    $this->post(route('inventory.assets.move', ['asset' => $laptop->id]), ['location_id' => $this->lab->id, 'moved_on' => '2026-12-25', 'reason' => 'Dipakai lab'])
        ->assertSessionHasErrorsIn('move', ['aset']);
    $this->post(route('inventory.assets.condition', ['asset' => $laptop->id]), ['condition' => 'RUSAK_RINGAN', 'reason' => 'Salah catat'])
        ->assertSessionHasErrorsIn('condition');
    $this->post(route('inventory.writeoffs.store'), ['items' => [['asset_id' => $laptop->id]], 'reason' => 'HILANG', 'explanation' => 'Tidak ditemukan saat dicek.'])
        ->assertSessionHasErrorsIn('writeoff', ['items.0.asset_id']);
    // Kursi: hanya 30 yang bebas untuk diajukan hapus.
    $this->post(route('inventory.writeoffs.store'), ['items' => [['asset_id' => $this->chairs->id, 'qty_good' => '31']], 'reason' => 'HILANG', 'explanation' => 'Tidak ditemukan saat dicek.'])
        ->assertSessionHasErrorsIn('writeoff', ['items.0.qty_good']);
});

test('IV12-3 & IV12-4: MA menerima ke Lab MA → laptop berganti pemilik & kode, kursi jadi aset baru 10; riwayat lama tetap', function () {
    $transfer = ivtSubmit($this);
    $oldLaptopCode = $this->laptops[0]->code;
    $token = $this->laptops[0]->verify_token;

    ivtAs($this, $this->maya);
    $this->get(route('inventory.ownership-transfers.show', ['transfer' => $transfer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/ownership-transfers/show')
        ->where('canAccept', true)->where('canCancel', false)
        ->has('items', 2)
        ->where('acceptRooms', fn ($rooms) => collect($rooms)->pluck('label')->contains('Gedung A › Lab MA') && ! collect($rooms)->pluck('label')->contains('Gedung SMK › Bengkel')));
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->lab->id])->assertSessionHasNoErrors();

    $laptop = ivtAsset($this->laptops[0]);
    expect([$laptop->organization_id, $laptop->code, $laptop->location_id, $laptop->status->value, $laptop->verify_token])
        ->toBe([$this->ma->id, 'U1-MA-KOM-2026-0001', $this->lab->id, 'AKTIF', $token]);

    $chairs = ivtAsset($this->chairs);
    $part = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->where('id', '!=', $chairs->id)->sole();
    expect([$chairs->organization_id, $chairs->qty_good, $chairs->qty_transfer_good, $chairs->location_id])->toBe([$this->mts->id, 30, 0, $this->classroom->id])
        ->and([$part->organization_id, $part->code, $part->tracking->value, $part->qty_good, $part->location_id])->toBe([$this->ma->id, 'U1-MA-FUR-2026-0001', 'KOLEKTIF', 10, $this->lab->id])
        ->and([$part->unit_value, $part->receipt_id, $part->acquired_on->toDateString(), $part->acquisition_source->value])->toBe([350000, $this->receipt->id, '2026-12-10', 'HIBAH']);

    $transfer = ivtLatest();
    expect([$transfer->status->value, $transfer->to_location_id, $transfer->received_on?->toDateString()])->toBe(['DITERIMA', $this->lab->id, '2026-12-25'])
        ->and(DB::table('inv_ownership_transfer_items')->where('asset_id', $chairs->id)->first(['new_asset_id', 'new_code']))
        ->toEqual((object) ['new_asset_id' => $part->id, 'new_code' => 'U1-MA-FUR-2026-0001']);

    // IV12-4: riwayat laptop (penerimaan tetap melekat) + Pindah kepemilikan kode lama → baru; aset baru "Diterima dari".
    $types = DB::table('inv_asset_events')->where('asset_id', $laptop->id)->orderBy('created_at')->orderBy('id')->pluck('type')->all();
    expect($types)->toBe(['DITERIMA', 'DIAJUKAN_PINDAH', 'PINDAH_KEPEMILIKAN'])
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $laptop->id)->where('type', 'PINDAH_KEPEMILIKAN')->value('details'), true))
        ->toMatchArray(['kode_lama' => $oldLaptopCode, 'kode_baru' => 'U1-MA-KOM-2026-0001', 'dari' => $this->mts->name, 'ke' => $this->ma->name])
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $part->id)->where('type', 'DITERIMA_DARI')->value('details'), true))
        ->toMatchArray(['kode_asal' => $this->chairs->code, 'jumlah' => 10, 'ruangan' => 'Lab MA']);

    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::OWNERSHIP_TRANSFER_ACCEPTED)->count())->toBe(1);

    // Laptop kini tampil bagi petugas MA; petugas MTs tidak lagi bisa mengelolanya.
    $this->get(route('inventory.assets.show', ['asset' => $laptop->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canTransferOwnership', true));

    // §16.2 butir 8: penerimaan asal tidak bisa dibatalkan lagi.
    ivtAs($this, $this->admin);
    $this->post(route('inventory.receipts.void', ['receipt' => $this->receipt->id]), ['reason' => 'Salah pilih lembaga'])
        ->assertSessionHasErrorsIn("void-{$this->receipt->id}", ['reason']);
});

test('IV12-3b: kolektif dipindah seluruhnya → aset yang sama berganti pemilik & kode', function () {
    ivtAs($this, $this->sari);
    $this->post(route('inventory.ownership-transfers.store'), ivtPayload($this, [['asset_id' => $this->chairs->id]]))->assertSessionHasNoErrors();
    expect(ivtAsset($this->chairs)->qty_transfer_good)->toBe(40);

    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => ivtLatest()->id]), ['location_id' => $this->lab->id])->assertSessionHasNoErrors();

    $chairs = ivtAsset($this->chairs);
    expect([$chairs->organization_id, $chairs->code, $chairs->qty_good, $chairs->qty_transfer_good])->toBe([$this->ma->id, 'U1-MA-FUR-2026-0001', 40, 0])
        ->and(Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->count())->toBe(1);
});

test('IV12-5 & IV12-6: ruangan yang tidak bisa menampung barang MA ditolak; sisa kolektif 1 ditolak', function () {
    ivtAs($this, $this->sari);
    $this->post(route('inventory.ownership-transfers.store'), ivtPayload($this, [['asset_id' => $this->chairs->id, 'qty_good' => '39']]))
        ->assertSessionHasErrorsIn('ownership', ['items.0.qty_good']);
    expect(OwnershipTransfer::query()->withoutGlobalScope('tenant')->count())->toBe(0);

    $transfer = ivtSubmit($this);
    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->workshop->id])
        ->assertSessionHasErrorsIn('accept', ['location_id']);
    expect(ivtLatest()->status->value)->toBe('DIAJUKAN')->and(ivtAsset($this->laptops[0])->organization_id)->toBe($this->mts->id);
});

test('IV12-7: petugas MTs menerima pengajuannya sendiri tanpa izin di MA → 403; petugas SMK membuka → 404', function () {
    $transfer = ivtSubmit($this);

    $this->get(route('inventory.ownership-transfers.show', ['transfer' => $transfer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canAccept', false)->where('canCancel', true));
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->lab->id])->assertForbidden();
    $this->post(route('inventory.ownership-transfers.reject', ['transfer' => $transfer->id]), ['reason' => 'Tidak jadi dipakai'])->assertForbidden();

    ivtAs($this, $this->dodi);
    $this->get(route('inventory.ownership-transfers.show', ['transfer' => $transfer->id]))->assertNotFound();
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->lab->id])->assertNotFound();
    $this->post(route('inventory.ownership-transfers.store'), ivtPayload($this, [['asset_id' => $this->laptops[1]->id]]))->assertNotFound();

    // Petugas MA tidak boleh membatalkan (hak lembaga asal) → 403.
    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.cancel', ['transfer' => $transfer->id]))->assertForbidden();
});

test('IV12-8: tolak tanpa alasan ditolak; tolak dengan alasan → barang bebas; batalkan yang sudah diterima ditolak', function () {
    $transfer = ivtSubmit($this);

    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.reject', ['transfer' => $transfer->id]), ['reason' => ''])->assertSessionHasErrorsIn('reject', ['reason']);
    $this->post(route('inventory.ownership-transfers.reject', ['transfer' => $transfer->id]), ['reason' => 'Lab MA belum siap'])->assertSessionHasNoErrors();

    expect(ivtLatest()->status->value)->toBe('DITOLAK')
        ->and(ivtLatest()->reject_reason)->toBe('Lab MA belum siap')
        ->and(ivtAsset($this->laptops[0])->status->value)->toBe('AKTIF')
        ->and(ivtAsset($this->chairs)->qty_transfer_good)->toBe(0)
        ->and(DB::table('inv_asset_events')->where('asset_id', $this->laptops[0]->id)->where('type', 'PINDAH_BATAL')->count())->toBe(1);

    // Pengaju membatalkan pengajuan kedua; lalu yang ketiga diterima dan tidak bisa dibatalkan.
    $second = ivtSubmit($this);
    $this->post(route('inventory.ownership-transfers.cancel', ['transfer' => $second->id]))->assertSessionHasNoErrors();
    expect(ivtLatest()->status->value)->toBe('DIBATALKAN')->and(ivtAsset($this->laptops[0])->status->value)->toBe('AKTIF');

    $third = ivtSubmit($this);
    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $third->id]), ['location_id' => $this->lab->id])->assertSessionHasNoErrors();
    ivtAs($this, $this->sari);
    $this->post(route('inventory.ownership-transfers.cancel', ['transfer' => $third->id]))->assertSessionHasErrorsIn('cancel', ['cancel']);
    expect(ivtLatest()->status->value)->toBe('DITERIMA')
        ->and(DB::table('audit_logs')->whereIn('action', [InventoryAuditAction::OWNERSHIP_TRANSFER_REJECTED, InventoryAuditAction::OWNERSHIP_TRANSFER_CANCELLED])->count())->toBe(2);
});

test('IV12-9: berita acara serah terima 404 selama Diajukan; sesudah Diterima berisi kode lama → baru; label kode baru bagi petugas MA', function () {
    $transfer = ivtSubmit($this);
    $this->get(route('inventory.ownership-transfers.report', ['transfer' => $transfer->id]))->assertNotFound();

    ivtAs($this, $this->maya);
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->lab->id])->assertSessionHasNoErrors();
    $part = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->where('id', '!=', $this->chairs->id)->sole();

    $this->get(route('inventory.ownership-transfers.show', ['transfer' => $transfer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canPrintReport', true)
        ->where('labelAssetIds', fn ($ids) => collect($ids)->sort()->values()->all() === collect([$this->laptops[0]->id, $part->id])->sort()->values()->all()));
    $this->get(route('inventory.ownership-transfers.report', ['transfer' => $transfer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('print/ownership-transfer-report')
        ->where('transfer.received_on', '2026-12-25')
        ->where('transfer.to_location', 'Lab MA')
        ->where('transfer.total_value', 10500000)
        ->where('items', fn ($items) => collect($items)->pluck('new_code')->sort()->values()->all() === ['U1-MA-FUR-2026-0001', 'U1-MA-KOM-2026-0001']));

    // Label: halaman cetak memuat kedua kode baru.
    $this->post(route('inventory.labels.print'), ['aset' => [$this->laptops[0]->id, $part->id]])->assertOk();

    // Petugas MTs (lembaga asal) boleh melihat berita acara, tetapi tidak mendapat tombol label.
    ivtAs($this, $this->sari);
    $this->get(route('inventory.ownership-transfers.report', ['transfer' => $transfer->id]))->assertOk();
    $this->get(route('inventory.ownership-transfers.show', ['transfer' => $transfer->id]))->assertInertia(fn (Assert $page) => $page->where('labelAssetIds', []));
    ivtAs($this, $this->dodi);
    $this->get(route('inventory.ownership-transfers.report', ['transfer' => $transfer->id]))->assertNotFound();
});

test('IV12-10: berita acara mutasi ruangan berisi barang, ruangan asal & PIC tujuan, tanpa nilai rupiah', function () {
    ivtAs($this, $this->sari);
    $other = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->classroom->parent_id, LocationLevel::Room, '8B', 'Kelas 8B', RoomType::Classroom);
    $this->post(route('inventory.assets.move', ['asset' => $this->laptops[1]->id]), ['location_id' => $other->id, 'moved_on' => '2026-12-20', 'reason' => 'Dipakai praktik'])->assertSessionHasNoErrors();
    $transferId = (string) DB::table('inv_transfers')->value('id');

    $this->get(route('inventory.transfers.report', ['transfer' => $transferId]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('print/transfer-report')
        ->where('transfer.to_path', 'Gedung A › Kelas 8B')
        ->where('transfer.to_pic', null)
        ->where('transfer.moved_on', '2026-12-20')
        ->has('items', 1)->where('items.0.from_location', 'Kelas 8A')->missing('items.0.value')->missing('items.0.unit_value'));

    ivtAs($this, $this->dodi);
    $this->get(route('inventory.transfers.report', ['transfer' => $transferId]))->assertNotFound();
});

test('IV-12b Beranda, email, rekap kegiatan: pengajuan → petugas MA; diterima → pengaju; tanpa alasan', function () {
    Notification::fake();
    $transfer = ivtSubmit($this);

    $first = collect(ivtMails());
    expect($first->where(1, 'Pindah kepemilikan PK-2026-0001')->pluck(0)->all())->toContain($this->maya->email)->not->toContain($this->sari->email)
        ->and($first->pluck(0))->not->toContain($this->dodi->email)
        ->and($first->pluck(2)->implode(' '))->not->toContain('semester genap');

    ivtAs($this, $this->maya);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => (collect($cards)->firstWhere('key', 'inventory.ownership_transfers_pending')['value'] ?? 0) === 1));
    $this->post(route('inventory.ownership-transfers.accept', ['transfer' => $transfer->id]), ['location_id' => $this->lab->id])->assertSessionHasNoErrors();
    expect(collect(ivtMails())->firstWhere(1, 'Pindah kepemilikan PK-2026-0001 diterima')[0] ?? null)->toBe($this->sari->email);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.ownership_transfers_pending') === null));

    // Rekap kegiatan MA: bagian Mutasi menghitung pindah kepemilikan yang diterima.
    $this->get(route('inventory.reports.activity', ['bulan' => '2026-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sections', function ($sections) {
            $mutasi = collect($sections)->map(fn ($item) => (array) $item)->firstWhere('key', 'mutasi');
            $summary = collect($mutasi['summary'])->pluck('value', 'label');

            return $summary['Pindah kepemilikan'] === '1' && $summary['Barang pindah pemilik'] === '11'
                && str_contains((string) $mutasi['rows'][0][1], 'PK-2026-0001');
        }));
});

/**
 * @return list<array{0: string, 1: string, 2: string}> [alamat, subjek, isi]
 */
function ivtMails(): array
{
    $mails = [];

    try {
        Notification::assertSentOnDemand(EmailNotice::class, function (EmailNotice $notice, array $channels, AnonymousNotifiable $notifiable) use (&$mails): bool {
            $mails[] = [(string) array_key_first($notifiable->routes['mail']), $notice->message->subject, implode(' ', $notice->message->lines)];

            return true;
        });
    } catch (Throwable) {
        // Belum ada email.
    }

    return $mails;
}
