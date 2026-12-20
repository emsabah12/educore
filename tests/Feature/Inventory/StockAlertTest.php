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
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\Supply;
use Modules\Inventory\Domain\Stock\SupplyRequest;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Stok minimum, kartu Beranda, notifikasi email IV-4c (PRD-013 §8.6). Hari ini 20 Des 2026. Gudang ATK (pohon Unit 1)
 * berisi 20 rim HVS milik MTs Unit 1. Petugas: Admin Yayasan + Admin Sarpras MTs (Sari). Pegawai: Rina (guru MTs).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $atk = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'ATK')->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->warehouse = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('inventory.supplies.store'), ['category_id' => $atk->id, 'name' => 'Kertas HVS A4', 'unit' => 'rim'])->assertSessionHasNoErrors();
    $this->paper = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Kertas HVS A4')->firstOrFail();
    ivnReceive($this, 20);
    $this->balanceId = (string) DB::table('inv_stock_balances')->where('supply_id', $this->paper->id)->value('id');

    $this->sari = User::factory()->create(['email' => 'sari.sarpras@educore.test']);
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->sari, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $this->rinaMembership = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: 'Rina Kartika', gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $this->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;
    $this->rina = User::factory()->create(['email' => 'rina@educore.test', 'person_id' => DB::table('memberships')->where('id', $this->rinaMembership)->value('person_id')]);
});

function ivnReceive(mixed $test, int $quantity): void
{
    $test->post(route('inventory.receipts.store-supplies'), [
        'organization_id' => $test->mts->id, 'location_id' => $test->warehouse->id, 'received_on' => '2026-12-18',
        'source' => 'HIBAH', 'lines' => [['supply_id' => $test->paper->id, 'quantity' => (string) $quantity]],
    ])->assertSessionHasNoErrors();
}

function ivnIssue(mixed $test, int $quantity): void
{
    $test->post(route('inventory.issues.store'), [
        'organization_id' => $test->mts->id, 'location_id' => $test->warehouse->id, 'issued_on' => '2026-12-20',
        'recipient_name' => 'Panitia Class Meeting', 'purpose' => 'Lomba poster class meeting',
        'lines' => [['supply_id' => $test->paper->id, 'quantity' => (string) $quantity]],
    ])->assertSessionHasNoErrors();
}

function ivnActAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

/**
 * Email yang terkirim sejak Notification::fake() terakhir: [alamat, subjek, isi].
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function ivnMails(): array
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

/**
 * @return list<string> alamat penerima email yang subjeknya memuat teks ini (urut abjad)
 */
function ivnTo(string $subjectPart): array
{
    $to = [];

    foreach (ivnMails() as [$email, $subject]) {
        if (str_contains($subject, $subjectPart)) {
            $to[] = $email;
        }
    }

    sort($to);

    return $to;
}

function ivnCard(mixed $test, string $key): ?int
{
    $value = null;
    $test->get(route('dashboard'))->assertOk()->assertInertia(function (Assert $page) use ($key, &$value): void {
        $card = collect($page->toArray()['props']['cards'] ?? [])->firstWhere('key', $key);
        $value = $card['value'] ?? null;
    });

    return $value;
}

test('IV4-9: minimum 5; saldo 6 → 4 menandai Menipis, kartu Beranda, satu email ke petugas; naik di atas minimum lalu turun lagi → email lagi', function () {
    Notification::fake();
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '5'])->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::STOCK_MINIMUM_SET)->count())->toBe(1);

    ivnIssue($this, 14);
    expect(ivnMails())->toBe([])->and(ivnCard($this, 'inventory.stock_low'))->toBeNull();

    ivnIssue($this, 2);
    expect(ivnTo('menipis'))->toBe(['admin.yayasan@educore.test', 'sari.sarpras@educore.test'])
        ->and(ivnMails()[0][2])->toContain('tinggal 4 rim')->toContain('minimum 5 rim')
        ->and(ivnCard($this, 'inventory.stock_low'))->toBe(1);

    $this->get(route('inventory.stock.index'))->assertInertia(fn (Assert $page) => $page
        ->where('stock.0.low', true)->where('stock.0.minimum', 5));
    $this->get(route('inventory.stock.index', ['menipis' => '1']))->assertInertia(fn (Assert $page) => $page->has('stock', 1)->where('filters.menipis', true));
    $this->get(route('inventory.stock.card', ['balance' => $this->balanceId]))->assertInertia(fn (Assert $page) => $page
        ->where('balance.low', true)->where('balance.minimum', 5)->where('canManage', true));

    // Masih di bawah minimum: tidak ada email baru.
    Notification::fake();
    ivnIssue($this, 1);
    expect(ivnMails())->toBe([]);

    // Naik di atas minimum (penerimaan) → penanda dikosongkan; turun lagi → email lagi.
    ivnReceive($this, 10);
    expect(DB::table('inv_stock_balances')->where('id', $this->balanceId)->value('low_notified_at'))->toBeNull();
    $this->get(route('inventory.stock.index', ['menipis' => '1']))->assertInertia(fn (Assert $page) => $page->has('stock', 0));
    ivnIssue($this, 9);
    expect(ivnTo('menipis'))->toHaveCount(2);

    // Batal barang keluar (stok kembali di atas minimum) juga mengosongkan penanda.
    $issue = StockIssue::query()->withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    $this->post(route('inventory.issues.void', ['issue' => $issue->id]), ['reason' => 'Salah catat jumlah'])->assertSessionHasNoErrors();
    expect(DB::table('inv_stock_balances')->where('id', $this->balanceId)->value('low_notified_at'))->toBeNull();
});

test('atur minimum: validasi, kosongkan, sudah menipis saat diatur tanpa email, hak akses', function () {
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => 'abc'])->assertSessionHasErrorsIn('minimum', ['minimum']);
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '-1'])->assertSessionHasErrorsIn('minimum', ['minimum']);
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '1000001'])->assertSessionHasErrorsIn('minimum', ['minimum']);

    // Saldo 20, minimum 25 → langsung Menipis tanpa email; penurunan berikutnya juga tanpa email.
    Notification::fake();
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '25'])->assertSessionHasNoErrors();
    ivnIssue($this, 1);
    expect(ivnMails())->toBe([])->and(ivnCard($this, 'inventory.stock_low'))->toBe(1);

    // Kosongkan = tanpa minimum.
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => ''])->assertSessionHasNoErrors();
    expect(DB::table('inv_stock_balances')->where('id', $this->balanceId)->value('minimum'))->toBeNull()
        ->and(ivnCard($this, 'inventory.stock_low'))->toBeNull();

    // Kepala Unit 1 (izin lihat saja) → 403; Rina (tanpa izin lihat) → 404; alamat bukan UUID → 404.
    ivnActAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '3'])->assertForbidden();
    expect(ivnCard($this, 'inventory.stock_low'))->toBeNull();
    ivnActAs($this, $this->rina);
    $this->post(route('inventory.stock.minimum', ['balance' => $this->balanceId]), ['minimum' => '3'])->assertNotFound();
    $this->post('/sarpras/stok/bukan-uuid/minimum', ['minimum' => '3'])->assertNotFound();
});

test('email permintaan: diajukan → petugas (bukan pengaju); diserahkan/ditolak → pengaju, tanpa catatan & alasan; kartu Beranda', function () {
    Notification::fake();
    ivnActAs($this, $this->rina);
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '3']], 'note' => 'Untuk ujian rahasia'])->assertSessionHasNoErrors();
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
    [$first, $second] = SupplyRequest::query()->withoutGlobalScope('tenant')->orderBy('id')->get()->all();

    expect(ivnTo('Permintaan barang dari Rina'))->toBe(['admin.yayasan@educore.test', 'admin.yayasan@educore.test', 'sari.sarpras@educore.test', 'sari.sarpras@educore.test'])
        ->and(collect(ivnMails())->pluck(2)->implode(' '))->not->toContain('rahasia');

    ivnActAs($this, $this->sari);
    expect(ivnCard($this, 'inventory.requests_pending'))->toBe(2);

    Notification::fake();
    $lineId = (string) DB::table('inv_supply_request_lines')->where('request_id', $first->id)->value('id');
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $first->id]), ['location_id' => $this->warehouse->id, 'given' => [$lineId => '3']])->assertSessionHasNoErrors();
    $this->post(route('inventory.requests.reject', ['supplyRequest' => $second->id]), ['reason' => 'Stok untuk ujian dulu'])->assertSessionHasNoErrors();
    expect(ivnTo('sudah diserahkan'))->toBe(['rina@educore.test'])
        ->and(ivnTo('ditolak'))->toBe(['rina@educore.test'])
        ->and(collect(ivnMails())->pluck(2)->implode(' '))->not->toContain('Stok untuk ujian dulu')
        ->and(ivnCard($this, 'inventory.requests_pending'))->toBeNull();

    // Kartu tidak tampil untuk pegawai biasa.
    ivnActAs($this, $this->rina);
    expect(ivnCard($this, 'inventory.requests_pending'))->toBeNull();
});

test('pengaturan notifikasi: jenis Sarpras tampil sesuai peran; matikan → email tidak terkirim', function () {
    $keys = fn (): array => collect($this->get(route('email-notifications.edit'))->assertOk()->viewData('page')['props']['kinds'])->pluck('key')->all();

    expect($keys())->toContain(InventoryEmails::STOCK_LOW, InventoryEmails::REQUEST_PENDING)->not->toContain(InventoryEmails::REQUEST_DECIDED);
    ivnActAs($this, $this->rina);
    expect($keys())->toContain(InventoryEmails::REQUEST_DECIDED)->not->toContain(InventoryEmails::STOCK_LOW);

    // Rina mematikan kabar permintaannya.
    $this->post(route('email-notifications.update'), ['enabled' => []])->assertSessionHasNoErrors();
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
    $request = SupplyRequest::query()->withoutGlobalScope('tenant')->firstOrFail();

    Notification::fake();
    ivnActAs($this, $this->admin);
    $this->post(route('inventory.requests.reject', ['supplyRequest' => $request->id]), ['reason' => 'Stok untuk ujian dulu'])->assertSessionHasNoErrors();
    expect(ivnMails())->toBe([]);
});
