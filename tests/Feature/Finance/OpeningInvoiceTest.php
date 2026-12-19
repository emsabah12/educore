<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Tunggakan awal FN-9a (PRD-003 §23). "Hari ini" Sabtu 5 Des 2026, pembukuan mulai 1 Nov 2026.
 * SMP Unit 3: Ahmad Fauzi, SPP Rp 150.000 Sep–Nov 2026 (jatuh tempo tanggal 10), belum ada pembayaran.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $this->enrollment = (string) DB::table('ac_enrollments')->where('organization_id', $this->smp->id)->value('id');

    $this->spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly)->id;
    app(ManageFeeRates::class)->set($this->tenant->id, $this->spp, $this->smp->id, $year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $year->id, 'fee_type_id' => $this->spp, 'from' => '2026-09', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    $this->post(route('finance.ledger-period.set'), ['start_date' => '2026-11-01', 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $this->artisan('finance:ledger-process')->assertSuccessful();
});

/**
 * @param  array<string, string>  $overrides
 */
function fnaStore(mixed $test, array $overrides = []): mixed
{
    return $test->post(route('finance.opening-invoices.store'), array_merge([
        'organization_id' => $test->smp->id,
        'enrollment_id' => $test->enrollment,
        'fee_type_id' => $test->spp,
        'description' => 'SPP Jan–Jun 2026 (sebelum EduCore)',
        'amount' => '600.000',
        'billed_on' => '2026-06-30',
        'due_date' => '',
    ], $overrides));
}

function fnaReceivableOpening(string $organizationId): int
{
    $journal = DB::table('fn_journals')->where('source', 'SALDO_AWAL')->where('source_id', $organizationId)->value('id');

    return (int) DB::table('fn_journal_lines as l')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('l.journal_id', $journal)->where('a.code', '1-1400')->sum('l.debit');
}

test('tunggakan awal dari kasir: tersimpan bertanda, tampil & dibayar lebih dulu; sebelum tanggal mulai → saldo awal piutang', function () {
    $kasir = route('finance.cashier.index', ['lembaga' => $this->smp->id, 'siswa' => $this->enrollment]);

    $this->get($kasir)->assertInertia(fn (Assert $page) => $page
        ->where('opening.defaultBilledOn', '2026-10-31')
        ->where('opening.feeTypes.0.label', 'SPP (SPP)'));

    // Saldo awal piutang sebelum ada tunggakan awal: SPP Sep & Okt (periode sebelum 1 Nov).
    expect(fnaReceivableOpening($this->smp->id))->toBe(300000);

    fnaStore($this)->assertSessionHasNoErrors()->assertRedirect($kasir);

    $invoice = DB::table('fn_invoices')->where('is_opening', true)->sole();

    expect($invoice->billed_on)->toBe('2026-06-30')
        ->and($invoice->due_date)->toBe('2026-06-30')
        ->and($invoice->period)->toBeNull()
        ->and($invoice->amount)->toBe(600000)
        ->and($invoice->base_amount)->toBe(600000)
        ->and($invoice->discount_amount)->toBe(0)
        ->and($invoice->status)->toBe('TERBUKA')
        ->and($invoice->description)->toBe('SPP Jan–Jun 2026 (sebelum EduCore)')
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::OPENING_INVOICE_CREATED)->count())->toBe(1);

    $this->get($kasir)->assertInertia(fn (Assert $page) => $page
        ->where('student.outstanding', 1050000)
        ->where('student.invoices.0.id', $invoice->id)
        ->where('student.invoices.0.opening', true)
        ->where('student.invoices.0.overdue', true)
        ->where('student.invoices.1.opening', false));

    // Bertanggal sebelum tanggal mulai pembukuan: tidak dijurnal sebagai pendapatan, masuk saldo awal piutang.
    $this->artisan('finance:ledger-process')->assertSuccessful();
    expect(DB::table('fn_journals')->where('source', 'TAGIHAN')->where('source_id', $invoice->id)->exists())->toBeFalse()
        ->and(fnaReceivableOpening($this->smp->id))->toBe(900000);

    // Sesudah tanggal mulai: jurnal tagihan biasa pada tanggal tagihan.
    fnaStore($this, ['description' => 'Seragam lama', 'amount' => '100000', 'billed_on' => '2026-11-02', 'due_date' => '2026-11-30'])->assertSessionHasNoErrors();
    $later = (string) DB::table('fn_invoices')->where('is_opening', true)->where('billed_on', '2026-11-02')->value('id');
    $this->artisan('finance:ledger-process')->assertSuccessful();
    expect(DB::table('fn_journals')->where('source', 'TAGIHAN')->where('source_id', $later)->value('journal_date'))->toBe('2026-11-02');

    // Daftar tagihan tahun berjalan menampilkan tanda & tanggal tagihan.
    $this->get(route('finance.invoices.index', ['lembaga' => $this->smp->id]))->assertInertia(fn (Assert $page) => $page
        ->where('invoices.rows', fn ($rows) => collect($rows)->contains(fn ($row) => $row['opening'] === true && $row['billed_on'] === '2026-06-30')));

    // Bayar tanpa memilih tagihan → jatuh tempo terlama dulu = tunggakan awal.
    $this->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $this->enrollment, 'amount' => '600000', 'paid_on' => '2026-12-05', 'method' => 'TUNAI',
    ])->assertSessionHasNoErrors();
    expect(DB::table('fn_invoices')->where('id', $invoice->id)->value('status'))->toBe('LUNAS');
});

test('tunggakan awal: isian salah, kemungkinan dobel, periode terkunci, dan hak akses', function () {
    fnaStore($this, ['billed_on' => '2026-12-06'])->assertSessionHasErrors('billed_on');
    fnaStore($this, ['billed_on' => '2016-01-01'])->assertSessionHasErrors('billed_on');
    fnaStore($this, ['due_date' => '2026-06-01'])->assertSessionHasErrors('due_date');
    fnaStore($this, ['amount' => '0'])->assertSessionHasErrors('amount');
    fnaStore($this, ['amount' => '150000,50'])->assertSessionHasErrors('amount');
    fnaStore($this, ['description' => '   '])->assertSessionHasErrors('description');
    fnaStore($this, ['fee_type_id' => '0195f2a0-0000-7000-8000-000000000000'])->assertSessionHasErrors('fee_type_id');
    $otherEnrollment = (string) DB::table('ac_enrollments')->where('organization_id', '!=', $this->smp->id)->value('id');
    fnaStore($this, ['enrollment_id' => $otherEnrollment !== '' ? $otherEnrollment : '0195f2a0-0000-7000-8000-000000000001'])->assertSessionHasErrors('enrollment_id');
    expect(DB::table('fn_invoices')->where('is_opening', true)->count())->toBe(0);

    // Boleh lebih dari satu per jenis biaya; nominal sama → wajib "Tetap simpan".
    fnaStore($this)->assertSessionHasNoErrors();
    fnaStore($this, ['description' => 'SPP Jan–Jun 2026 (catatan kedua)'])->assertSessionHasErrors('confirm_duplicate');
    fnaStore($this, ['description' => 'SPP Jan–Jun 2026 (catatan kedua)', 'confirm_duplicate' => '1'])->assertSessionHasNoErrors();
    fnaStore($this, ['description' => 'SPP Jul–Agu 2026', 'amount' => '300000', 'billed_on' => '2026-08-31'])->assertSessionHasNoErrors();
    expect(DB::table('fn_invoices')->where('is_opening', true)->count())->toBe(3);

    // Tutup buku sampai November: tanggal di periode terkunci — termasuk sebelum tanggal mulai — ditolak.
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2026-11-30'])->assertSessionHasNoErrors();
    fnaStore($this, ['description' => 'SPP lama lain', 'amount' => '50000', 'billed_on' => '2026-10-15'])->assertSessionHasErrors('billed_on');
    fnaStore($this, ['description' => 'SPP lama lain', 'amount' => '50000', 'billed_on' => '2026-11-20'])->assertSessionHasErrors('billed_on');
    fnaStore($this, ['description' => 'SPP lama lain', 'amount' => '50000', 'billed_on' => '2026-12-01'])->assertSessionHasNoErrors();

    // Bendahara lembaga lain: lembaga di luar cakupan → 404.
    CoreFixtures::syncAccess();
    $bendaharaMts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaMts, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MTS')), FinanceAccess::ROLE_BENDAHARA);
    $this->actingAs($bendaharaMts);
    fnaStore($this, ['description' => 'Coba', 'amount' => '1000', 'billed_on' => '2026-12-02'])->assertNotFound();
    expect(DB::table('fn_invoices')->where('is_opening', true)->count())->toBe(4);
});
