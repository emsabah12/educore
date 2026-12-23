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
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Laporan kerusakan IV-6a (PRD-013 §10.1, §10.3–10.6). Hari ini 24 Des 2026. Barang MTs Unit 1 di Kelas 8A: 2 laptop
 * per unit + 40 kursi kolektif (semua Baik). Pelapor: Rina (guru MTs) dan Dodi (guru SMK Unit 3).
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
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ivdReport(Asset $asset, array $overrides = []): array
{
    return array_merge([
        'asset_id' => $asset->id,
        'severity' => 'RUSAK_RINGAN',
        'quantity' => '1',
        'description' => 'Layar bergaris sejak Senin pagi.',
        'photos' => [UploadedFile::fake()->image('a.jpg', 1200, 900), UploadedFile::fake()->image('b.png', 600, 600)],
    ], $overrides);
}

function ivdActAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivdFresh(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

/**
 * @return list<array{0: string, 1: string, 2: string}> [alamat, subjek, isi]
 */
function ivdMails(): array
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

function ivdCard(mixed $test, string $key): ?int
{
    $value = null;
    $test->get(route('dashboard'))->assertOk()->assertInertia(function (Assert $page) use ($key, &$value): void {
        $card = collect($page->toArray()['props']['cards'] ?? [])->firstWhere('key', $key);
        $value = $card['value'] ?? null;
    });

    return $value;
}

test('IV6-1: pegawai MTs melapor laptop rusak ringan dengan 2 foto → Dilaporkan, kondisi belum berubah, email & kartu petugas', function () {
    Notification::fake();
    ivdActAs($this, $this->rinaUser);

    // Menu & pencarian barang: hanya kode, nama, ruangan dari lembaga penempatan.
    $this->get(route('inventory.my-damage.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/my-damage/index')->where('canSubmit', true));
    $this->getJson(route('inventory.my-damage.candidates', ['q' => 'laptop']))->assertOk()
        ->assertJsonCount(2, 'assets')->assertJsonPath('assets.0.location', 'Gedung A › Kelas 8A')->assertJsonMissingPath('assets.0.unit_value');

    $response = $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasNoErrors();
    $report = DamageReport::query()->withoutGlobalScope('tenant')->sole();
    $response->assertRedirect(route('inventory.my-damage.show', ['report' => $report->id]));

    expect($report->status->value)->toBe('DILAPORKAN')
        ->and($report->reporter_id)->toBe($this->rina)
        ->and($report->organization_id)->toBe($this->mts->id)
        ->and(ivdFresh($this->laptops[0])->qty_good)->toBe(1)
        ->and(DB::table('inv_damage_photos')->where('report_id', $report->id)->count())->toBe(2);

    // Foto disimpan ulang JPEG (tanpa metadata) di disk privat, sisi terpanjang ≤ 1600 px.
    $photo = DB::table('inv_damage_photos')->where('report_id', $report->id)->orderBy('position')->first();
    expect($photo->mime)->toBe('image/jpeg')->and($photo->path)->toStartWith("tenants/{$this->tenant->id}/inventory/damage/");
    Storage::disk('local')->assertExists($photo->path);

    $mails = ivdMails();
    expect(array_column($mails, 1))->toContain('Laporan kerusakan '.$this->laptops[0]->code)
        ->and(collect($mails)->pluck(2)->implode(' '))->not->toContain('Layar bergaris')
        ->and(collect($mails)->pluck(0))->not->toContain('rina@educore.test')
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::DAMAGE_REPORTED)->count())->toBe(1);

    $this->get(route('inventory.my-damage.show', ['report' => $report->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/my-damage/show')->has('photos', 2)->where('canCancel', true)->where('report.status', 'DILAPORKAN'));
    $this->get(route('inventory.damage.photo', ['report' => $report->id, 'photo' => $photo->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    ivdActAs($this, $this->admin);
    expect(ivdCard($this, 'inventory.damage_pending'))->toBe(1);
    $this->get(route('inventory.damage.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/damage/index')->where('pending', 1)->has('reports', 1)->where('reports.0.reporter', 'Rina Kartika'));
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[0]->id]))->assertInertia(fn (Assert $page) => $page
        ->has('damageReports', 1)->where('canReportDamage', true));
});

test('IV6-2: barang lembaga lain, tanpa foto, foto 6 MB, bukan gambar, uraian pendek → ditolak, tidak ada yang tersimpan', function () {
    ivdActAs($this, $this->dodiUser);
    $this->getJson(route('inventory.my-damage.candidates', ['q' => 'laptop']))->assertOk()->assertJsonCount(0, 'assets');
    $this->get(route('inventory.my-damage.create', ['aset' => $this->laptops[0]->id]))->assertNotFound();
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasErrors('asset_id', null, 'report');

    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['photos' => []]))->assertSessionHasErrors('photos', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['photos' => [UploadedFile::fake()->image('besar.jpg', 800, 600)->size(6000)]]))->assertSessionHasErrors('photos.0', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['photos' => [UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf')]]))->assertSessionHasErrors('photos.0', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['description' => 'Rusak.']))->assertSessionHasErrors('description', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['photos' => array_fill(0, 4, UploadedFile::fake()->image('x.jpg', 400, 300))]))->assertSessionHasErrors('photos', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['severity' => 'BAIK']))->assertSessionHasErrors('severity', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->chairs, ['quantity' => '41']))->assertSessionHasErrors('quantity', null, 'report');

    expect(DB::table('inv_damage_reports')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("tenants/{$this->tenant->id}/inventory/damage"))->toBe([]);

    // Akun tanpa data pegawai & tanpa izin lihat: menu ditolak.
    ivdActAs($this, User::factory()->create());
    $this->get(route('inventory.my-damage.index'))->assertStatus(302);
    $outsider = User::factory()->create();
    CoreFixtures::assign(CoreFixtures::member($outsider, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK'));
    ivdActAs($this, $outsider);
    $this->get(route('inventory.my-damage.index'))->assertForbidden();
});

test('IV6-3: laporan kedua untuk laptop yang sama selagi menunggu ditolak; kolektif boleh selama jumlahnya cukup', function () {
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasNoErrors();
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0], ['severity' => 'RUSAK_BERAT']))->assertSessionHasErrors('asset_id', null, 'report');

    $this->post(route('inventory.my-damage.store'), ivdReport($this->chairs, ['quantity' => '30']))->assertSessionHasNoErrors();
    $this->post(route('inventory.my-damage.store'), ivdReport($this->chairs, ['quantity' => '11']))->assertSessionHasErrors('quantity', null, 'report');
    $this->post(route('inventory.my-damage.store'), ivdReport($this->chairs, ['quantity' => '10']))->assertSessionHasNoErrors();

    expect(DB::table('inv_damage_reports')->where('status', 'DILAPORKAN')->count())->toBe(3);
});

test('IV6-4: petugas terima 5 kursi rusak berat yang disesuaikan jadi 4 → Baik 36, Rusak berat 4, riwayat Kerusakan, email pelapor', function () {
    Notification::fake();
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->chairs, ['severity' => 'RUSAK_BERAT', 'quantity' => '5']))->assertSessionHasNoErrors();
    $report = DamageReport::query()->withoutGlobalScope('tenant')->sole();

    ivdActAs($this, $this->admin);
    $this->get(route('inventory.damage.show', ['report' => $report->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/damage/show')->where('canDecide', true)->has('photos', 2));
    $this->post(route('inventory.damage.accept', ['report' => $report->id]), ['severity' => 'RUSAK_BERAT', 'quantity' => '6'])->assertSessionHasErrors('quantity', null, 'accept');
    $this->post(route('inventory.damage.accept', ['report' => $report->id]), ['severity' => 'RUSAK_BERAT', 'quantity' => '4'])->assertSessionHasNoErrors();

    $chairs = ivdFresh($this->chairs);
    $report->refresh();
    expect($chairs->qty_good)->toBe(36)->and($chairs->qty_major)->toBe(4)
        ->and($report->status->value)->toBe('DITERIMA')
        ->and($report->accepted_quantity)->toBe(4)->and($report->quantity)->toBe(5)
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $this->chairs->id)->where('type', 'KERUSAKAN')->value('details'), true))
        ->toMatchArray(['tingkat' => 'Rusak berat', 'jumlah' => 4, 'pelapor' => 'Rina Kartika'])
        ->and(collect(ivdMails())->firstWhere(1, 'Laporan kerusakan Anda diterima')[0] ?? null)->toBe('rina@educore.test');

    // Laptop per unit: rusak ringan diterima; laporan berikutnya hanya boleh rusak berat.
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[1]))->assertSessionHasNoErrors();
    $laptopReport = DamageReport::query()->withoutGlobalScope('tenant')->where('asset_id', $this->laptops[1]->id)->sole();
    ivdActAs($this, $this->admin);
    $this->post(route('inventory.damage.accept', ['report' => $laptopReport->id]), [])->assertSessionHasNoErrors();
    expect(ivdFresh($this->laptops[1])->qty_minor)->toBe(1)->and(ivdFresh($this->laptops[1])->qty_good)->toBe(0);
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[1]))->assertSessionHasErrors('severity', null, 'report');

    // Penerimaan berisi barang yang sudah dilaporkan rusak tidak bisa dibatalkan (OD-IV-18).
    ivdActAs($this, $this->admin);
    $this->post(route('inventory.receipts.void', ['receipt' => Receipt::query()->withoutGlobalScope('tenant')->sole()->id]), ['reason' => 'Salah catat penerimaan'])
        ->assertSessionHasErrors();
});

test('IV6-5: tolak tanpa alasan ditolak; tolak dengan alasan; pelapor tidak bisa membatalkan laporan yang sudah diproses', function () {
    Notification::fake();
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasNoErrors();
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[1]))->assertSessionHasNoErrors();
    [$first, $second] = DamageReport::query()->withoutGlobalScope('tenant')->orderBy('created_at')->orderBy('id')->get()->all();

    ivdActAs($this, $this->admin);
    $this->post(route('inventory.damage.reject', ['report' => $first->id]), ['reason' => ''])->assertSessionHasErrors('reason', null, 'reject');
    $this->post(route('inventory.damage.reject', ['report' => $first->id]), ['reason' => 'Sudah dicek, berfungsi normal'])->assertSessionHasNoErrors();
    expect($first->fresh()->status->value)->toBe('DITOLAK')
        ->and(ivdFresh($this->laptops[0])->qty_good)->toBe(1)
        ->and(collect(ivdMails())->firstWhere(1, 'Laporan kerusakan Anda ditolak')[2] ?? '')->not->toContain('berfungsi normal');

    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.cancel', ['report' => $first->id]))->assertSessionHasErrors('cancel', null, 'cancel');
    $this->post(route('inventory.my-damage.cancel', ['report' => $second->id]))->assertSessionHasNoErrors();
    expect($second->fresh()->status->value)->toBe('DIBATALKAN');

    ivdActAs($this, $this->admin);
    $this->post(route('inventory.damage.accept', ['report' => $second->id]), [])->assertSessionHasErrors('accept', null, 'accept');
    $this->get(route('inventory.damage.index', ['tab' => 'riwayat']))->assertInertia(fn (Assert $page) => $page->has('reports', 2)->where('pending', 0));
});

test('IV6-6 & IV6-10: foto/laporan dibuka pegawai lain atau petugas lembaga lain 404; kepala (izin lihat) tidak bisa menerima', function () {
    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasNoErrors();
    $report = DamageReport::query()->withoutGlobalScope('tenant')->sole();
    $photo = (string) DB::table('inv_damage_photos')->where('report_id', $report->id)->value('id');

    ivdActAs($this, $this->dodiUser);
    $this->get(route('inventory.damage.photo', ['report' => $report->id, 'photo' => $photo]))->assertNotFound();
    $this->get(route('inventory.my-damage.show', ['report' => $report->id]))->assertNotFound();
    $this->post(route('inventory.my-damage.cancel', ['report' => $report->id]))->assertNotFound();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivdActAs($this, $smk);
    $this->get(route('inventory.damage.show', ['report' => $report->id]))->assertNotFound();
    $this->get(route('inventory.damage.photo', ['report' => $report->id, 'photo' => $photo]))->assertNotFound();
    $this->post(route('inventory.damage.accept', ['report' => $report->id]), [])->assertNotFound();
    $this->get(route('inventory.damage.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('reports', 0));

    ivdActAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.damage.show', ['report' => $report->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canDecide', false));
    $this->get(route('inventory.damage.photo', ['report' => $report->id, 'photo' => $photo]))->assertOk();
    $this->post(route('inventory.damage.accept', ['report' => $report->id]), [])->assertForbidden();
    $this->post(route('inventory.damage.reject', ['report' => $report->id]), ['reason' => 'Tidak benar rusak'])->assertForbidden();
    expect($report->fresh()->status->value)->toBe('DILAPORKAN');
});

test('lapor dari QR & detail aset: tombol hanya untuk yang sudah masuk; barang dipinjam ditolak saat lapor dan saat diterima', function () {
    $token = (string) DB::table('inv_assets')->where('id', $this->laptops[0]->id)->value('verify_token');

    $this->flushSession();
    auth()->logout();
    $this->get(route('inventory.assets.verify', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('reportUrl', null));

    ivdActAs($this, $this->rinaUser);
    $this->get(route('inventory.assets.verify', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('reportUrl', '/lapor-kerusakan/baru?token='.$token));
    $this->get(route('inventory.my-damage.create', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/my-damage/create')->where('asset.id', $this->laptops[0]->id)->where('asset.condition', 'BAIK')->where('asset.on_loan', false));
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[0]))->assertSessionHasNoErrors();
    $report = DamageReport::query()->withoutGlobalScope('tenant')->sole();

    // Sesudah dilaporkan, laptop dipinjam → laporan belum bisa diterima; laptop lain yang dipinjam tidak bisa dilaporkan.
    ivdActAs($this, $this->admin);
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'responsible_id' => '',
        'purpose' => 'Rapat guru', 'loaned_on' => '2026-12-24', 'due_on' => '2026-12-26',
        'items' => [['asset_id' => $this->laptops[0]->id, 'quantity' => '1'], ['asset_id' => $this->laptops[1]->id, 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    $this->post(route('inventory.damage.accept', ['report' => $report->id]), [])->assertSessionHasErrors('accept', null, 'accept');
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[1]->id]))->assertInertia(fn (Assert $page) => $page->where('canReportDamage', false));

    ivdActAs($this, $this->rinaUser);
    $this->post(route('inventory.my-damage.store'), ivdReport($this->laptops[1]))->assertSessionHasErrors('asset_id', null, 'report');
});
