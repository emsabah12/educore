<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Application\Notification\EmailNotice;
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
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Writeoff\Writeoff;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Penghapusan IV-7a (PRD-013 §11). Hari ini 24 Des 2026. Barang MTs Unit 1 di Kelas 8A: 2 laptop per unit Rp7.000.000
 * + 40 kursi kolektif Rp350.000. Pengaju: Sari (Admin Sarpras MTs). Tahap 1: Kepala Unit 1. Tahap 2: Admin Yayasan.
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
    $this->sari = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sari, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    // Laptop pertama & 5 kursi rusak berat (hasil laporan kerusakan yang sudah diterima).
    DB::table('inv_assets')->where('id', $this->laptops[0]->id)->update(['qty_good' => 0, 'qty_major' => 1]);
    DB::table('inv_assets')->where('id', $this->chairs->id)->update(['qty_good' => 35, 'qty_major' => 5]);
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->classroom->id, $this->rina, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
});

function ivxAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivxAsset(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

function ivxLatest(): Writeoff
{
    return Writeoff::query()->withoutGlobalScope('tenant')->latest('created_at')->orderByDesc('id')->firstOrFail();
}

/**
 * @param  list<array<string, string>>  $items
 * @param  array<string, string>  $overrides
 * @return array<string, mixed>
 */
function ivxPayload(array $items, array $overrides = []): array
{
    return array_merge(['items' => $items, 'reason' => 'RUSAK_BERAT', 'explanation' => 'Sudah diservis, tidak bisa diperbaiki lagi.', 'method' => 'DIMUSNAHKAN'], $overrides);
}

test('IV7-1, IV7-3, IV7-4: laptop rusak berat + 3 kursi → kunci, naik ke Yayasan, Kepala tidak bisa tahap 2, Admin Yayasan menyetujui', function () {
    ivxAs($this, $this->sari);
    $this->get(route('inventory.writeoffs.create', ['aset' => [$this->laptops[0]->id, $this->chairs->id]]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/writeoffs/create')->has('preselected', 2)->where("limits.{$this->mts->id}", 5000000));
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id], ['asset_id' => $this->chairs->id, 'qty_major' => '3']]))->assertSessionHasNoErrors();

    $writeoff = ivxLatest();
    expect($writeoff->number)->toBe('PH-2026-0001')->and($writeoff->total_value)->toBe(8050000)->and($writeoff->status->value)->toBe('DIAJUKAN')
        ->and(ivxAsset($this->laptops[0])->status->value)->toBe('DIAJUKAN_DIHAPUS')
        ->and(ivxAsset($this->chairs)->qty_writeoff_major)->toBe(3);

    // Tahap 1: kepala → di atas batas Rp5.000.000 → menunggu Yayasan.
    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.writeoffs.index'))->assertInertia(fn (Assert $page) => $page->where('decidable', 1)->where('writeoffs.0.can_decide', true));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), ['note' => 'Sudah dicek fisiknya'])->assertSessionHasNoErrors();
    $writeoff->refresh();
    expect($writeoff->status->value)->toBe('MENUNGGU_YAYASAN')->and($writeoff->limit_applied)->toBe(5000000)
        ->and(ivxAsset($this->laptops[0])->status->value)->toBe('DIAJUKAN_DIHAPUS');
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasErrors('decision', null, 'decision');

    ivxAs($this, $this->admin);
    $this->get(route('inventory.writeoffs.show', ['writeoff' => $writeoff->id]))->assertInertia(fn (Assert $page) => $page
        ->where('canDecide', true)->where('writeoff.first_decider', 'Kepala Unit 1')->has('writeoff.item_list', 2));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();

    $laptop = ivxAsset($this->laptops[0]);
    $chairs = ivxAsset($this->chairs);
    expect($writeoff->fresh()->status->value)->toBe('DISETUJUI')
        ->and($laptop->status->value)->toBe('DIHAPUSKAN')->and($laptop->qty_writeoff_major)->toBe(0)
        ->and($chairs->status->value)->toBe('AKTIF')->and($chairs->quantity())->toBe(37)->and($chairs->qty_major)->toBe(2)->and($chairs->qty_writeoff_major)->toBe(0)
        ->and(DB::table('inv_asset_events')->where('asset_id', $laptop->id)->where('type', 'DIHAPUSKAN')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'inventory.writeoff_escalated')->count())->toBe(1);

    // Daftar aset aktif tidak memuat laptop yang dihapuskan; saringan Dihapuskan memuatnya.
    $this->get(route('inventory.assets.index', ['q' => 'Laptop']))->assertInertia(fn (Assert $page) => $page->has('assets', 1));
    $this->get(route('inventory.assets.index', ['status' => 'DIHAPUSKAN']))->assertInertia(fn (Assert $page) => $page->has('assets', 1));
});

test('IV7-2: pengaju tidak bisa menyetujui sendiri; Admin Sarpras tanpa izin setujui 403; kepala SMK 404', function () {
    ivxAs($this, $this->admin);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]))->assertSessionHasNoErrors();
    $own = ivxLatest();
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $own->id]), [])->assertSessionHasErrors('decision', null, 'decision');
    $this->get(route('inventory.writeoffs.show', ['writeoff' => $own->id]))->assertInertia(fn (Assert $page) => $page->where('canDecide', false)->where('canCancel', true));

    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $own->id]), [])->assertForbidden();
    $this->post(route('inventory.writeoffs.cancel', ['writeoff' => $own->id]))->assertSessionHasErrors('cancel', null, 'cancel');

    ivxAs($this, DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.writeoffs.show', ['writeoff' => $own->id]))->assertNotFound();
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $own->id]), [])->assertNotFound();
    expect($own->fresh()->status->value)->toBe('DIAJUKAN');
});

test('IV7-5 & IV7-6: total Rp1.050.000 langsung disetujui kepala; alasan Hilang → status Hilang, cek QR Tidak aktif', function () {
    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_major' => '3']], ['method' => 'DIJUAL', 'proceeds' => '150.000']))->assertSessionHasNoErrors();
    $small = ivxLatest();
    expect($small->proceeds)->toBe(150000);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[1]->id]], ['reason' => 'HILANG', 'method' => 'DIMUSNAHKAN', 'explanation' => 'Tidak ditemukan sejak akhir semester.']))->assertSessionHasNoErrors();
    $lost = ivxLatest();
    expect($lost->method)->toBeNull()->and($lost->number)->toBe('PH-2026-0002');

    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $small->id]), [])->assertSessionHasNoErrors();
    expect($small->fresh()->status->value)->toBe('DISETUJUI')->and(ivxAsset($this->chairs)->quantity())->toBe(37);

    // Laptop Rp7.000.000 > batas → naik; Admin Yayasan menyetujui.
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $lost->id]), [])->assertSessionHasNoErrors();
    ivxAs($this, $this->admin);
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $lost->id]), [])->assertSessionHasNoErrors();
    expect(ivxAsset($this->laptops[1])->status->value)->toBe('HILANG')
        ->and(DB::table('inv_asset_events')->where('asset_id', $this->laptops[1]->id)->where('type', 'HILANG')->count())->toBe(1);

    $token = (string) DB::table('inv_assets')->where('id', $this->laptops[1]->id)->value('verify_token');
    $this->get(route('inventory.assets.verify', ['token' => $token]))->assertInertia(fn (Assert $page) => $page->where('asset.active', false));
});

test('IV7-7: barang yang diajukan dihapus tidak bisa dipinjam, dipindah, dirawat, dilaporkan rusak, atau diajukan lagi', function () {
    ivxAs($this, $this->admin);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[1]->id], ['asset_id' => $this->chairs->id, 'qty_good' => '33']], ['reason' => 'USANG']))->assertSessionHasNoErrors();
    $chairs = ivxAsset($this->chairs);
    expect($chairs->availableToLend())->toBe(2);

    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'responsible_id' => '',
        'purpose' => 'Rapat guru', 'loaned_on' => '2026-12-24', 'due_on' => '2026-12-26', 'items' => [['asset_id' => $this->laptops[1]->id, 'quantity' => '1']],
    ])->assertSessionHasErrors();
    $other = app(ManageLocations::class)->create($this->tenant->id, $this->classroom->organization_id, $this->classroom->parent_id, LocationLevel::Room, '8B', 'Kelas 8B', RoomType::Classroom);
    $this->post(route('inventory.transfers.store'), ['aset' => [$this->chairs->id], 'location_id' => $other->id, 'moved_on' => '2026-12-24', 'reason' => 'Pindah kelas'])->assertSessionHasErrors('aset', null, 'move');
    $this->post(route('inventory.maintenance.store'), ['asset_id' => $this->laptops[1]->id, 'kind' => 'SERVIS_RUTIN', 'handled_by' => 'INTERNAL', 'started_on' => '2026-12-24'])->assertSessionHasErrors('asset_id', null, 'maintenance');
    $this->post(route('inventory.assets.condition', ['asset' => $this->chairs->id]), ['qty_good' => '40', 'qty_minor' => '0', 'qty_major' => '0', 'reason' => 'Salah catat kondisi'])->assertSessionHasErrors();
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[1]->id]], ['reason' => 'USANG']))->assertSessionHasErrors('items.0.asset_id', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_good' => '3']], ['reason' => 'USANG']))->assertSessionHasErrors('items.0.qty_good', null, 'writeoff');

    ivxAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), [
        'asset_id' => $this->laptops[1]->id, 'severity' => 'RUSAK_RINGAN', 'description' => 'Layar retak di pojok kanan.',
        'photos' => [UploadedFile::fake()->image('a.jpg', 400, 300)],
    ])->assertSessionHasErrors('asset_id', null, 'report');
});

test('IV7-8 & IV7-9: sisa kolektif 1 dan alasan rusak berat untuk kursi Baik ditolak; tolak mengembalikan barang; disetujui tidak bisa dibatalkan', function () {
    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_good' => '34', 'qty_major' => '5']], ['reason' => 'USANG']))->assertSessionHasErrors('items.0.qty_good', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_good' => '2']]))->assertSessionHasErrors('items.0.qty_good', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[1]->id]]))->assertSessionHasErrors('items.0.asset_id', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]], ['explanation' => 'Rusak']))->assertSessionHasErrors('explanation', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]], ['method' => '']))->assertSessionHasErrors('method', null, 'writeoff');
    expect(DB::table('inv_writeoffs')->count())->toBe(0);

    // Seluruh 40 kursi boleh (sisa 0) → kode dihapuskan sesudah disetujui.
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_good' => '35', 'qty_major' => '5']], ['reason' => 'USANG', 'method' => 'DIHIBAHKAN']))->assertSessionHasNoErrors();
    $all = ivxLatest();
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]))->assertSessionHasNoErrors();
    $laptop = ivxLatest();

    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.writeoffs.reject', ['writeoff' => $laptop->id]), ['reason' => ''])->assertSessionHasErrors('reason', null, 'reject');
    $this->post(route('inventory.writeoffs.reject', ['writeoff' => $laptop->id]), ['reason' => 'Masih bisa diperbaiki vendor'])->assertSessionHasNoErrors();
    expect($laptop->fresh()->status->value)->toBe('DITOLAK')->and(ivxAsset($this->laptops[0])->status->value)->toBe('AKTIF')
        ->and(DB::table('inv_asset_events')->where('asset_id', $this->laptops[0]->id)->where('type', 'PENGHAPUSAN_BATAL')->count())->toBe(1);

    ivxAs($this, $this->admin);
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $all->id]), [])->assertSessionHasNoErrors();
    $chairs = ivxAsset($this->chairs);
    expect($chairs->status->value)->toBe('DIHAPUSKAN')->and($chairs->quantity())->toBe(40)->and($chairs->writeoffQuantity())->toBe(0);

    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.cancel', ['writeoff' => $all->id]))->assertSessionHasErrors('cancel', null, 'cancel');
    $this->get(route('inventory.writeoffs.index', ['tab' => 'selesai']))->assertInertia(fn (Assert $page) => $page->has('writeoffs', 2));
});

test('IV7-10: batas MTs diubah ke 0 → pengajuan Rp8.050.000 langsung disetujui kepala; pengaju membatalkan pengajuan terbuka', function () {
    // Halaman pengaturan batas menyusul di IV-7b; di sini aturan diisi langsung.
    ScopedSetting::query()->create(['tenant_id' => $this->tenant->id, 'organization_id' => $this->mts->id, 'jenjang' => null, 'key' => 'inventory.writeoff_approval_limit', 'value' => 0, 'is_enforced' => false]);

    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id], ['asset_id' => $this->chairs->id, 'qty_major' => '3']]))->assertSessionHasNoErrors();
    $writeoff = ivxLatest();

    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();
    expect($writeoff->fresh()->status->value)->toBe('DISETUJUI')->and($writeoff->fresh()->limit_applied)->toBe(0);

    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->chairs->id, 'qty_major' => '2']]))->assertSessionHasNoErrors();
    $open = ivxLatest();
    $this->post(route('inventory.writeoffs.cancel', ['writeoff' => $open->id]))->assertSessionHasNoErrors();
    expect($open->fresh()->status->value)->toBe('DIBATALKAN')->and(ivxAsset($this->chairs)->qty_writeoff_major)->toBe(0);
});

/**
 * @return list<array{0: string, 1: string, 2: string}> [alamat, subjek, isi]
 */
function ivxMails(): array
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

test('IV-7b lampiran: foto disimpan ulang JPEG & PDF apa adanya; dibuka kepala, ditolak kepala SMK; jenis lain & lebih dari 3 ditolak', function () {
    Storage::fake('local');
    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]) + [
        'files' => [UploadedFile::fake()->create('surat.txt', 10, 'text/plain')],
    ])->assertSessionHasErrors('files.0', null, 'writeoff');
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]) + [
        'files' => array_fill(0, 4, UploadedFile::fake()->image('a.jpg', 400, 300)),
    ])->assertSessionHasErrors('files', null, 'writeoff');
    expect(DB::table('inv_writeoffs')->count())->toBe(0)->and(ivxAsset($this->laptops[0])->status->value)->toBe('AKTIF');

    $pdf = UploadedFile::fake()->createWithContent('berita-servis.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]) + [
        'files' => [UploadedFile::fake()->image('kondisi.png', 2400, 1800), $pdf],
    ])->assertSessionHasNoErrors();
    $writeoff = ivxLatest();
    $files = DB::table('inv_writeoff_files')->where('writeoff_id', $writeoff->id)->orderBy('position')->get();
    expect($files)->toHaveCount(2)->and($files[0]->mime)->toBe('image/jpeg')->and($files[1]->mime)->toBe('application/pdf')->and($files[1]->name)->toBe('berita-servis.pdf');
    Storage::disk('local')->assertExists($files[0]->path);

    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.writeoffs.show', ['writeoff' => $writeoff->id]))->assertInertia(fn (Assert $page) => $page->has('writeoff.files', 2)->where('writeoff.files.1.is_pdf', true));
    $this->get(route('inventory.writeoffs.file', ['writeoff' => $writeoff->id, 'file' => $files[1]->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('inventory.writeoffs.file', ['writeoff' => $writeoff->id, 'file' => $files[0]->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    ivxAs($this, DevAccounts::user('kepala.smk'));
    $this->get(route('inventory.writeoffs.file', ['writeoff' => $writeoff->id, 'file' => $files[0]->id]))->assertNotFound();
});

test('IV-7b berita acara hanya untuk pengajuan Disetujui; pengaturan batas oleh Admin Yayasan mengubah tahapan; Admin Sarpras 403', function () {
    ivxAs($this, $this->sari);
    $this->get(route('inventory.settings.index'))->assertForbidden();
    $this->post(route('inventory.settings.writeoff-limit'), ['target' => 'yayasan', 'limit' => '0'])->assertForbidden();
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id], ['asset_id' => $this->chairs->id, 'qty_major' => '3']]))->assertSessionHasNoErrors();
    $writeoff = ivxLatest();
    $this->get(route('inventory.writeoffs.report', ['writeoff' => $writeoff->id]))->assertNotFound();

    ivxAs($this, $this->admin);
    $this->get(route('inventory.settings.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/settings')->where('defaultLimit', 5000000));
    $this->post(route('inventory.settings.writeoff-limit'), ['target' => 'lembaga', 'organization_id' => $this->mts->id, 'limit' => 'abc'])->assertSessionHasErrors('limit', null, 'writeoffLimit');
    $this->post(route('inventory.settings.writeoff-limit'), ['target' => 'lembaga', 'organization_id' => $this->mts->id, 'limit' => '10.000.000'])->assertSessionHasNoErrors();
    expect(DB::table('scoped_settings')->where('key', 'inventory.writeoff_approval_limit')->value('value'))->toBe('10000000');

    ivxAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();
    expect($writeoff->fresh()->status->value)->toBe('DISETUJUI')->and($writeoff->fresh()->limit_applied)->toBe(10000000);

    $this->get(route('inventory.writeoffs.report', ['writeoff' => $writeoff->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('print/writeoff-report')->where('writeoff.number', 'PH-2026-0001')->has('writeoff.item_list', 2)->where('writeoff.decider', 'Kepala Unit 1'));
});

test('IV-7b Beranda & email: pengajuan → kepala; naik → Admin Yayasan; disetujui → pengaju; tanpa uraian', function () {
    Notification::fake();
    ivxAs($this, $this->sari);
    $this->post(route('inventory.writeoffs.store'), ivxPayload([['asset_id' => $this->laptops[0]->id]]))->assertSessionHasNoErrors();
    $writeoff = ivxLatest();
    $kepala = DevAccounts::user('kepala.unit1');

    $first = collect(ivxMails());
    expect($first->where(1, 'Pengajuan penghapusan PH-2026-0001')->pluck(0)->all())->toContain($kepala->email)
        ->and($first->pluck(0))->not->toContain($this->sari->email)
        ->and($first->pluck(2)->implode(' '))->not->toContain('tidak bisa diperbaiki');

    ivxAs($this, $kepala);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => (collect($cards)->firstWhere('key', 'inventory.writeoffs_pending')['value'] ?? 0) === 1));
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();
    $escalated = collect(ivxMails())->where(1, 'Penghapusan PH-2026-0001 menunggu persetujuan Yayasan');
    expect($escalated->pluck(0)->all())->toContain($this->admin->email)->not->toContain($kepala->email);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.writeoffs_pending') === null));

    ivxAs($this, $this->admin);
    $this->post(route('inventory.writeoffs.approve', ['writeoff' => $writeoff->id]), [])->assertSessionHasNoErrors();
    expect(collect(ivxMails())->firstWhere(1, 'Penghapusan PH-2026-0001 disetujui')[0] ?? null)->toBe($this->sari->email);
});
