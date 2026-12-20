<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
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
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Peminjaman IV-5a (PRD-013 §9). Hari ini 20 Des 2026. Barang MTs Unit 1 di Kelas 8A (diterima 10 Des): 3 laptop per
 * unit + 40 kursi kolektif (38 Baik, 2 Rusak ringan). Pegawai: Rina (guru MTs). Siswa: Ahmad (MA Unit 1).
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
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ivpLoan(mixed $test, array $overrides = []): array
{
    return array_merge([
        'organization_id' => $test->mts->id,
        'borrower_kind' => 'PEGAWAI',
        'borrower_id' => $test->rina,
        'responsible_id' => '',
        'purpose' => 'Lomba debat antarkelas',
        'loaned_on' => '2026-12-20',
        'due_on' => '2026-12-27',
        'items' => [
            ['asset_id' => $test->laptops[0]->id, 'quantity' => '1'],
            ['asset_id' => $test->laptops[1]->id, 'quantity' => '1'],
            ['asset_id' => $test->chairs->id, 'quantity' => '10'],
        ],
    ], $overrides);
}

function ivpFresh(Asset $asset): Asset
{
    return Asset::query()->withoutGlobalScope('tenant')->findOrFail($asset->id);
}

function ivpActAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

test('IV5-1: pinjamkan 2 laptop + 10 kursi → laptop Dipinjam, kursi tersedia 28, riwayat & audit; tampil di daftar aset & detail', function () {
    $response = $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();
    $response->assertRedirect(route('inventory.loans.show', ['loan' => $loan->id]));

    expect(ivpFresh($this->laptops[0])->status->value)->toBe('DIPINJAM')
        ->and(ivpFresh($this->laptops[2])->status->value)->toBe('AKTIF')
        ->and(ivpFresh($this->chairs)->qty_loaned)->toBe(10)
        ->and(ivpFresh($this->chairs)->availableToLend())->toBe(28)
        ->and($loan->status->value)->toBe('DIPINJAM')
        ->and($loan->responsible_id)->toBe($this->rina)
        ->and(DB::table('inv_asset_events')->where('type', 'DIPINJAM')->count())->toBe(3)
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $this->chairs->id)->where('type', 'DIPINJAM')->value('details'), true))
        ->toMatchArray(['peminjam' => 'Rina Kartika', 'jumlah' => 10, 'batas_kembali' => '2026-12-27'])
        ->and(json_decode((string) DB::table('audit_logs')->where('action', InventoryAuditAction::LOAN_CREATED)->value('changes'), true))->toEqual(['barang' => 3, 'jumlah' => 12]);

    $this->get(route('inventory.loans.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/loans/index')->has('loans', 1)
        ->where('loans.0.borrower', 'Rina Kartika')->where('loans.0.items', 3)->where('loans.0.outstanding', 3)->where('loans.0.late', false));
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/loans/show')->has('items', 3)->where('loan.purpose', 'Lomba debat antarkelas')->where('canManage', true));

    // Daftar aset bawaan tetap memuat laptop yang dipinjam; saringan Dipinjam = 2 laptop + kursi.
    $this->get(route('inventory.assets.index'))->assertInertia(fn (Assert $page) => $page->where('summary.count', 4));
    $this->get(route('inventory.assets.index', ['status' => 'DIPINJAM']))->assertInertia(fn (Assert $page) => $page->where('summary.count', 3));
    $this->get(route('inventory.assets.show', ['asset' => $this->chairs->id]))->assertInertia(fn (Assert $page) => $page
        ->where('loans.0.quantity', 10)->where('loans.0.borrower', 'Rina Kartika')->where('canLend', true)->where('asset.loaned', 10)->where('asset.available', 28));
    $this->get(route('inventory.assets.show', ['asset' => $this->laptops[0]->id]))->assertInertia(fn (Assert $page) => $page
        ->where('asset.status', 'DIPINJAM')->where('canLend', false)->where('canManage', false));
});

test('IV5-2 & IV5-3: barang sedang dipinjam / melebihi tersedia / rusak ditolak, semua atau tidak', function () {
    $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasNoErrors();

    // IV5-3 berurutan: laptop yang sama dipinjamkan lagi → ditolak (baris aset dikunci FOR UPDATE).
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => [['asset_id' => $this->laptops[0]->id]]]))
        ->assertSessionHasErrorsIn('loan', ['items.0.asset_id']);
    // Kursi tersedia 28.
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => [
        ['asset_id' => $this->laptops[2]->id],
        ['asset_id' => $this->chairs->id, 'quantity' => '29'],
    ]]))->assertSessionHasErrorsIn('loan', ['items.1.quantity']);
    expect(ivpFresh($this->laptops[2])->status->value)->toBe('AKTIF')->and(Loan::query()->withoutGlobalScope('tenant')->count())->toBe(1);

    // Laptop Rusak ringan tidak bisa dipinjam.
    $this->post(route('inventory.assets.condition', ['asset' => $this->laptops[2]->id]), ['condition' => 'RUSAK_RINGAN', 'reason' => 'Layar retak sedikit'])->assertSessionHasNoErrors();
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => [['asset_id' => $this->laptops[2]->id]]]))
        ->assertSessionHasErrorsIn('loan', ['items.0.asset_id']);

    // Barang ganda, tanpa barang, jumlah kosong untuk kolektif.
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => [['asset_id' => $this->chairs->id, 'quantity' => '1'], ['asset_id' => $this->chairs->id, 'quantity' => '1']]]))
        ->assertSessionHasErrorsIn('loan', ['items.1.asset_id']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => []]))->assertSessionHasErrorsIn('loan', ['items']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['items' => [['asset_id' => $this->chairs->id, 'quantity' => '']]]))
        ->assertSessionHasErrorsIn('loan', ['items.0.quantity']);
    expect(ivpFresh($this->chairs)->qty_loaned)->toBe(10);
});

test('IV5-4: peminjam siswa wajib penanggung jawab; tanggal & keperluan divalidasi', function () {
    $student = ['borrower_kind' => 'SISWA', 'borrower_id' => $this->ahmad, 'items' => [['asset_id' => $this->chairs->id, 'quantity' => '5']]];

    $this->post(route('inventory.loans.store'), ivpLoan($this, $student))->assertSessionHasErrorsIn('loan', ['responsible_id']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, $student + ['responsible_id' => $this->rina, 'due_on' => '2027-03-21']))->assertSessionHasErrorsIn('loan', ['due_on']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['due_on' => '2026-12-19']))->assertSessionHasErrorsIn('loan', ['due_on']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['loaned_on' => '2026-12-21']))->assertSessionHasErrorsIn('loan', ['loaned_on']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['loaned_on' => '2026-11-19']))->assertSessionHasErrorsIn('loan', ['loaned_on']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['purpose' => 'abc']))->assertSessionHasErrorsIn('loan', ['purpose']);
    // Siswa sebagai "pegawai", pegawai sebagai "siswa".
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['borrower_id' => $this->ahmad]))->assertSessionHasErrorsIn('loan', ['borrower_id']);
    $this->post(route('inventory.loans.store'), ivpLoan($this, ['borrower_kind' => 'SISWA', 'responsible_id' => $this->rina]))->assertSessionHasErrorsIn('loan', ['borrower_id']);
    expect(Loan::query()->withoutGlobalScope('tenant')->count())->toBe(0);

    // Lengkap: batas tepat 90 hari.
    $this->post(route('inventory.loans.store'), ivpLoan($this, $student + ['responsible_id' => $this->rina, 'due_on' => '2027-03-20']))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();
    expect($loan->borrower_kind->value)->toBe('SISWA')->and($loan->responsible_id)->toBe($this->rina);
    $this->get(route('inventory.loans.index'))->assertInertia(fn (Assert $page) => $page
        ->where('loans.0.borrower', 'Ahmad Fauzi')->where('loans.0.responsible', 'Rina Kartika'));
});

test('IV5-6: kembalikan 10 kursi (8 Baik, 2 Rusak ringan) & laptop rusak berat → kondisi aset berubah; semua kembali → Selesai', function () {
    $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();
    $item = fn (Asset $asset): string => (string) DB::table('inv_loan_items')->where('loan_id', $loan->id)->where('asset_id', $asset->id)->value('id');

    // Jumlah per kondisi harus = jumlah dipinjam.
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item($this->chairs) => ['good' => '8', 'minor' => '1']]])
        ->assertSessionHasErrorsIn('return', ["returns.{$item($this->chairs)}.good"]);

    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [
        $item($this->chairs) => ['good' => '8', 'minor' => '2', 'note' => 'Dua kaki kursi goyang'],
        $item($this->laptops[0]) => ['good' => '0', 'major' => '1', 'note' => 'Jatuh, layar pecah'],
    ]])->assertSessionHasNoErrors();

    $chairs = ivpFresh($this->chairs);
    $laptop = ivpFresh($this->laptops[0]);
    expect([$chairs->qty_good, $chairs->qty_minor, $chairs->qty_major, $chairs->qty_loaned, $chairs->availableToLend()])->toBe([36, 4, 0, 0, 36])
        ->and($laptop->status->value)->toBe('AKTIF')
        ->and([$laptop->qty_good, $laptop->qty_minor, $laptop->qty_major])->toBe([0, 0, 1])
        ->and($loan->fresh()->status->value)->toBe('DIPINJAM')
        ->and(json_decode((string) DB::table('inv_asset_events')->where('asset_id', $this->chairs->id)->where('type', 'DIKEMBALIKAN')->value('details'), true))
        ->toMatchArray(['jumlah' => 10, 'baik' => 8, 'rusak_ringan' => 2, 'catatan' => 'Dua kaki kursi goyang']);

    // Dua kali kembali ditolak; sisa laptop kembali → Selesai.
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item($this->chairs) => ['good' => '10']]])
        ->assertSessionHasErrorsIn('return');
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item($this->laptops[1]) => ['good' => '1']], 'returned_on' => '2026-12-19'])
        ->assertSessionHasErrorsIn('return', ['returned_on']);
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item($this->laptops[1]) => ['good' => '1']]])->assertSessionHasNoErrors();
    expect($loan->fresh()->status->value)->toBe('SELESAI')
        ->and($loan->fresh()->finished_on?->toDateString())->toBe('2026-12-20')
        ->and(ivpFresh($this->laptops[1])->status->value)->toBe('AKTIF')
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::LOAN_RETURNED)->count())->toBe(2);
    $this->get(route('inventory.loans.index', ['tab' => 'selesai']))->assertInertia(fn (Assert $page) => $page->has('loans', 1)->where('loans.0.status', 'SELESAI'));
    $this->get(route('inventory.loans.index'))->assertInertia(fn (Assert $page) => $page->has('loans', 0));

    // Tidak bisa dihapus (database).
    expect(fn () => DB::table('inv_loans')->where('id', $loan->id)->delete())->toThrow(Exception::class);
});

test('IV5-8: barang yang sedang dipinjam tidak bisa dimutasi, dikoreksi kondisinya, atau penerimaannya dibatalkan', function () {
    $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasNoErrors();

    $this->post(route('inventory.transfers.store'), ['aset' => [$this->laptops[0]->id], 'location_id' => $this->hall->id, 'moved_on' => '2026-12-20', 'reason' => 'Pindah ke aula'])
        ->assertSessionHasErrors();
    $this->post(route('inventory.transfers.store'), ['aset' => [$this->chairs->id], 'location_id' => $this->hall->id, 'moved_on' => '2026-12-20', 'reason' => 'Pindah ke aula'])
        ->assertSessionHasErrors();
    $this->post(route('inventory.assets.condition', ['asset' => $this->chairs->id]), ['condition' => 'RUSAK_RINGAN', 'qty_minor' => '5', 'qty_major' => '0', 'reason' => 'Salah catat kondisi'])
        ->assertSessionHasErrors();
    $receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
    $this->post(route('inventory.receipts.void', ['receipt' => $receipt->id]), ['reason' => 'Salah catat penerimaan'])->assertSessionHasErrors();

    expect(ivpFresh($this->laptops[0])->location_id)->toBe($this->classroom->id)
        ->and(ivpFresh($this->chairs)->location_id)->toBe($this->classroom->id)
        ->and(ivpFresh($this->chairs)->qty_minor)->toBe(2)
        ->and(ivpFresh($this->chairs)->status->value)->toBe('AKTIF');

    // Ruangan berisi barang dipinjam tetap dihitung saat dinonaktifkan.
    expect(fn () => app(ManageLocations::class)->setActive($this->classroom, false))->toThrow(Exception::class);
});

test('IV5-10: hak akses — kepala (izin lihat) 403, lembaga lain 404, pencarian peminjam & barang', function () {
    $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasNoErrors();
    $loan = Loan::query()->withoutGlobalScope('tenant')->sole();
    $item = (string) DB::table('inv_loan_items')->where('loan_id', $loan->id)->value('id');

    // Pencarian (petugas).
    $this->get(route('inventory.loans.borrowers', ['q' => 'Rin']))->assertOk()->assertJsonPath('candidates.0.name', 'Rina Kartika');
    $this->get(route('inventory.loans.borrowers', ['q' => 'Ahm', 'jenis' => 'SISWA']))->assertOk()->assertJsonPath('candidates.0.membership_id', $this->ahmad);
    $this->get(route('inventory.loans.assets', ['lembaga' => $this->mts->id, 'q' => 'kursi']))->assertOk()
        ->assertJsonPath('assets.0.available', 28)->assertJsonCount(1, 'assets');
    $this->get(route('inventory.loans.assets', ['lembaga' => $this->mts->id, 'q' => 'laptop']))->assertOk()->assertJsonCount(1, 'assets');
    $this->get(route('inventory.loans.create', ['aset' => [$this->laptops[0]->id, $this->laptops[2]->id]]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('owner', $this->mts->id)->has('preselected', 1)->where('skipped', 1));

    ivpActAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item => ['good' => '1']]])->assertForbidden();
    $this->post(route('inventory.loans.store'), ivpLoan($this))->assertSessionHasErrorsIn('loan', ['organization_id']);
    $this->get(route('inventory.loans.create'))->assertForbidden();
    $this->get(route('inventory.loans.borrowers', ['q' => 'Rin']))->assertForbidden();
    $this->get(route('inventory.loans.assets', ['lembaga' => $this->mts->id]))->assertForbidden();

    $smk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($smk, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivpActAs($this, $smk);
    $this->get(route('inventory.loans.show', ['loan' => $loan->id]))->assertNotFound();
    $this->post(route('inventory.loans.return', ['loan' => $loan->id]), ['returns' => [$item => ['good' => '1']]])->assertNotFound();
    $this->get(route('inventory.loans.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('loans', 0));

    $plain = User::factory()->create();
    CoreFixtures::member($plain, $this->tenant);
    ivpActAs($this, $plain);
    $this->get(route('inventory.loans.index'))->assertForbidden();
});
