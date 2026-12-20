<?php

use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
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
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Pengajuan PIC, terlambat, Beranda, email IV-5b (PRD-013 §9). Hari ini 20 Des 2026. Barang MTs Unit 1 di Kelas 8A:
 * 3 laptop per unit + 40 kursi kolektif (38 Baik); 1 proyektor di Aula. Rina (guru MTs) = PIC Kelas 8A dan punya akun.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->hall = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'AULA', 'Aula', RoomType::Hall);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->classroom->id, 'received_on' => '2026-12-10', 'source' => 'HIBAH',
        'lines' => [
            ['category_id' => $category('KOM'), 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '3', 'unit_value' => '7000000'],
            ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'qty_minor' => '2', 'unit_value' => '350000'],
        ],
    ])->assertSessionHasNoErrors();
    $this->laptops = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Laptop guru')->orderBy('code')->get();
    $this->chairs = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Kursi siswa')->firstOrFail();

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $this->rina = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: 'Rina Kartika', gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $this->mts->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $this->ahmad = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', 'Ahmad Fauzi')->value('s.membership_id');
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->hall->id, 'received_on' => '2026-12-10', 'source' => 'HIBAH',
        'lines' => [['category_id' => $category('ELK'), 'name' => 'Proyektor aula', 'tracking' => 'UNIT', 'quantity' => '1']],
    ])->assertSessionHasNoErrors();
    $this->projector = Asset::query()->withoutGlobalScope('tenant')->where('name', 'Proyektor aula')->firstOrFail();
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->classroom->id, $this->rina, '2026-12-01', null, (string) DB::table('memberships')->where('person_id', $this->admin->person_id)->value('id'));
    $this->rinaUser = User::factory()->create(['email' => 'rina@educore.test', 'person_id' => DB::table('memberships')->where('id', $this->rina)->value('person_id')]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ivwRequest(mixed $test, array $overrides = []): array
{
    return array_merge([
        'borrower_kind' => 'PEGAWAI',
        'borrower_id' => $test->rina,
        'responsible_id' => '',
        'purpose' => 'Lomba debat antarkelas',
        'due_on' => '2026-12-27',
        'items' => [
            ['asset_id' => $test->laptops[0]->id, 'quantity' => '1'],
            ['asset_id' => $test->laptops[1]->id, 'quantity' => '1'],
            ['asset_id' => $test->chairs->id, 'quantity' => '5'],
        ],
    ], $overrides);
}

function ivwActAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivwFresh(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

/**
 * @return list<array{0: string, 1: string, 2: string}> [alamat, subjek, isi]
 */
function ivwMails(): array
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
 * @return list<string>
 */
function ivwTo(string $subjectPart): array
{
    $to = array_values(array_map(fn (array $mail): string => $mail[0], array_filter(ivwMails(), fn (array $mail): bool => str_contains($mail[1], $subjectPart))));
    sort($to);

    return $to;
}

function ivwCard(mixed $test, string $key): ?int
{
    $value = null;
    $test->get(route('dashboard'))->assertOk()->assertInertia(function (Assert $page) use ($key, &$value): void {
        $card = collect($page->toArray()['props']['cards'] ?? [])->firstWhere('key', $key);
        $value = $card['value'] ?? null;
    });

    return $value;
}

test('IV5-5: PIC mengajukan barang ruangannya (ruangan lain ditolak) → petugas serahkan → Dipinjam; email ke petugas & PIC', function () {
    Notification::fake();
    ivwActAs($this, $this->rinaUser);
    $this->get(route('inventory.assets.show', ['asset' => $this->chairs->id]))->assertInertia(fn (Assert $page) => $page->where('canRequestLoan', true)->where('canLend', false));
    $this->get(route('inventory.loans.requests.create', ['aset' => [$this->chairs->id, $this->projector->id]]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/loans/create')->where('mode', 'request')->has('preselected', 1)->where('skipped', 1));
    $this->get(route('inventory.loans.assets', ['mode' => 'pic', 'q' => 'proyektor']))->assertOk()->assertJsonCount(0, 'assets');
    $this->get(route('inventory.loans.assets', ['mode' => 'pic', 'q' => 'kursi']))->assertOk()->assertJsonPath('assets.0.available', 38);
    $this->get(route('inventory.loans.borrowers', ['q' => 'Ahm', 'jenis' => 'SISWA']))->assertOk()->assertJsonPath('candidates.0.membership_id', $this->ahmad);

    // Barang ruangan lain (Aula) ditolak.
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this, ['items' => [['asset_id' => $this->projector->id]]]))
        ->assertSessionHasErrorsIn('loan', ['items.0.asset_id']);
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this, ['due_on' => '2027-03-21']))->assertSessionHasErrorsIn('loan', ['due_on']);

    $this->post(route('inventory.loans.requests.store'), ivwRequest($this))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();
    expect($loan->status->value)->toBe('DIAJUKAN')
        ->and($loan->loaned_on)->toBeNull()
        ->and($loan->requested_by)->toBe($this->rina)
        ->and(ivwFresh($this->laptops[0])->status->value)->toBe('AKTIF')
        ->and(ivwFresh($this->chairs)->qty_loaned)->toBe(0)
        ->and(ivwTo('Pengajuan peminjaman dari Rina'))->toBe(['admin.yayasan@educore.test']);
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canCancel', true)->where('canManage', false)->where('loan.requester', 'Rina Kartika'));
    $this->get(route('inventory.loans.index', ['tab' => 'pengajuan']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('loans', 1)->where('isPic', true));

    ivwActAs($this, $this->admin);
    expect(ivwCard($this, 'inventory.loan_requests_pending'))->toBe(1);
    $this->get(route('inventory.loans.index', ['tab' => 'pengajuan']))->assertInertia(fn (Assert $page) => $page->has('loans', 1)->where('pendingRequests', 1));

    Notification::fake();
    // Batas kembali > 90 hari dari hari ini ditolak.
    $this->post(route('inventory.loans.hand-over', ['loan' => $loan->id]), ['due_on' => '2027-03-21'])->assertSessionHasErrorsIn('handover', ['due_on']);
    $this->post(route('inventory.loans.hand-over', ['loan' => $loan->id]), ['due_on' => '2026-12-30'])->assertSessionHasNoErrors();
    $loan = $loan->fresh();
    expect($loan->status->value)->toBe('DIPINJAM')
        ->and($loan->loaned_on?->toDateString())->toBe('2026-12-20')
        ->and($loan->due_on->toDateString())->toBe('2026-12-30')
        ->and(ivwFresh($this->laptops[0])->status->value)->toBe('DIPINJAM')
        ->and(ivwFresh($this->chairs)->qty_loaned)->toBe(5)
        ->and(DB::table('inv_asset_events')->where('type', 'DIPINJAM')->count())->toBe(3)
        ->and(ivwTo('sudah diserahkan'))->toBe(['rina@educore.test'])
        ->and(ivwCard($this, 'inventory.loan_requests_pending'))->toBeNull();

    // Serahkan dua kali ditolak.
    $this->post(route('inventory.loans.hand-over', ['loan' => $loan->id]), [])->assertSessionHasErrorsIn('handover');

    // PIC melihat pinjaman barang ruangannya, tanpa tombol kelola.
    ivwActAs($this, $this->rinaUser);
    $this->get(route('inventory.loans.index'))->assertInertia(fn (Assert $page) => $page->has('loans', 1));
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCancel', false)->where('canManage', false));
});

test('IV5-9: tolak wajib alasan; PIC batal hanya selama Diajukan & hanya miliknya; serahkan ditolak bila barang sudah tidak tersedia', function () {
    ivwActAs($this, $this->rinaUser);
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this))->assertSessionHasNoErrors();
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this, ['items' => [['asset_id' => $this->laptops[2]->id]]]))->assertSessionHasNoErrors();
    [$first, $second] = Loan::query()->withoutGlobalScope('tenant')->orderBy('id')->get()->all();

    Notification::fake();
    ivwActAs($this, $this->admin);
    $this->post(route('inventory.loans.reject', ['loan' => $first->id]), ['reason' => ''])->assertSessionHasErrorsIn('reject', ['reason']);
    $this->post(route('inventory.loans.reject', ['loan' => $first->id]), ['reason' => 'Laptop untuk ujian'])->assertSessionHasNoErrors();
    expect($first->fresh()->status->value)->toBe('DITOLAK')
        ->and(ivwTo('ditolak'))->toBe(['rina@educore.test'])
        ->and(collect(ivwMails())->pluck(2)->implode(' '))->not->toContain('Laptop untuk ujian');
    // Admin bukan pengaju → tidak bisa membatalkan.
    $this->post(route('inventory.loans.cancel', ['loan' => $second->id]))->assertSessionHasErrorsIn('cancel');

    // Laptop ketiga dipinjamkan langsung → pengajuan kedua tidak bisa diserahkan.
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'PEGAWAI', 'borrower_id' => $this->rina, 'purpose' => 'Rapat guru mingguan',
        'loaned_on' => '2026-12-20', 'due_on' => '2026-12-21', 'items' => [['asset_id' => $this->laptops[2]->id]],
    ])->assertSessionHasNoErrors();
    $this->post(route('inventory.loans.hand-over', ['loan' => $second->id]), [])->assertSessionHasErrorsIn('handover');
    expect($second->fresh()->status->value)->toBe('DIAJUKAN');

    ivwActAs($this, $this->rinaUser);
    $this->post(route('inventory.loans.cancel', ['loan' => $first->id]))->assertSessionHasErrorsIn('cancel');
    $this->post(route('inventory.loans.cancel', ['loan' => $second->id]))->assertSessionHasNoErrors();
    expect($second->fresh()->status->value)->toBe('DIBATALKAN');
});

test('IV5-7: lewat batas kembali → tanda Terlambat, kartu Beranda, satu email ke petugas & penanggung jawab', function () {
    // Peminjam siswa Ahmad, penanggung jawab Rina.
    $this->post(route('inventory.loans.store'), [
        'organization_id' => $this->mts->id, 'borrower_kind' => 'SISWA', 'borrower_id' => $this->ahmad, 'responsible_id' => $this->rina,
        'purpose' => 'Latihan paduan suara', 'loaned_on' => '2026-12-20', 'due_on' => '2026-12-22',
        'items' => [['asset_id' => $this->chairs->id, 'quantity' => '10']],
    ])->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();

    Notification::fake();
    Artisan::call('inventory:notify-late-loans');
    expect(ivwMails())->toBe([])->and(ivwCard($this, 'inventory.loans_late'))->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-12-24 06:30:00', BusinessClock::timezone()));
    Artisan::call('inventory:notify-late-loans');
    expect(ivwTo('terlambat'))->toBe(['admin.yayasan@educore.test', 'rina@educore.test'])
        ->and(ivwMails()[0][2])->toContain('Ahmad Fauzi')->toContain('22 Desember 2026')->not->toContain('paduan suara')
        ->and(ivwCard($this, 'inventory.loans_late'))->toBe(1);
    $this->get(route('inventory.loans.index'))->assertInertia(fn (Assert $page) => $page->where('loans.0.late', true));

    // Sekali saja.
    Notification::fake();
    Artisan::call('inventory:notify-late-loans');
    expect(ivwMails())->toBe([]);

    // Kembali → kartu hilang.
    $item = (string) DB::table('inv_loan_items')->where('loan_id', $loan->id)->value('id');
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item => ['good' => '10']]])->assertSessionHasNoErrors();
    expect(ivwCard($this, 'inventory.loans_late'))->toBeNull();
});

test('hak akses pengajuan: bukan PIC 403, petugas lembaga lain 404, kepala (izin lihat) tidak bisa menyerahkan', function () {
    ivwActAs($this, $this->rinaUser);
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();

    ivwActAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.loans.requests.create'))->assertForbidden();
    $this->post(route('inventory.loans.requests.store'), ivwRequest($this))->assertForbidden();
    $this->get(route('inventory.loans.assets', ['mode' => 'pic']))->assertForbidden();
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('canCancel', false));
    $this->post(route('inventory.loans.hand-over', ['loan' => $loan->id]), [])->assertForbidden();
    $this->post(route('inventory.loans.reject', ['loan' => $loan->id]), ['reason' => 'Tidak boleh dipinjam'])->assertForbidden();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivwActAs($this, $smk);
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertNotFound();
    $this->post(route('inventory.loans.hand-over', ['loan' => $loan->id]), [])->assertNotFound();
    $this->post(route('inventory.loans.cancel', ['loan' => $loan->id]))->assertNotFound();
    expect($loan->fresh()->status->value)->toBe('DIAJUKAN');
});
