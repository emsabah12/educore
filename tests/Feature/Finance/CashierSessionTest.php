<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Sesi kasir (PRD-017 TK-1). "Hari ini" Senin 2 Nov 2026, SMP Unit 3, siswa Ahmad. Tagihan awal Rp 10.000.000 dan
 * pengeluaran yang sudah disetujui dibuat Admin Yayasan. Kewajiban sesi dinyalakan untuk SMP.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    CoreFixtures::syncAccess();
    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->actingAs($this->admin);
    $this->post(route('academic.students.store'), ['name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU'])->assertSessionHasNoErrors();
    $this->enrollment = (string) DB::table('ac_enrollments')->where('organization_id', $this->smp->id)->value('id');
    $this->get(route('finance.cash.index', ['kas' => $this->smp->id]))->assertOk();
    $this->cash = (string) DB::table('fn_cash_accounts')->where('organization_id', $this->smp->id)->where('kind', 'TUNAI')->value('id');
    $this->patch(route('finance.cash-accounts.update', ['account' => $this->cash]), ['opening_balance' => '20000000', 'opening_date' => '2026-10-01'])->assertSessionHasNoErrors();
    $this->post(route('finance.fee-types.store'), ['code' => 'GEDUNG', 'name' => 'Uang gedung', 'kind' => 'SEKALI'])->assertSessionHasNoErrors();
    $this->post(route('finance.opening-invoices.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $this->enrollment, 'fee_type_id' => (string) DB::table('fn_fee_types')->value('id'), 'amount' => '10000000', 'billed_on' => '2026-07-14', 'due_date' => '2026-10-10', 'description' => 'Uang gedung',
    ])->assertSessionHasNoErrors();
    $this->post(route('finance.cashier-session-rule.set'), ['target' => 'lembaga', 'organization_id' => $this->smp->id, 'required' => '1'])->assertSessionHasNoErrors();
    $this->kasir = ksrUser($this, 'kasir');
    $this->bendahara = ksrUser($this, 'bendahara');
});

function ksrUser(mixed $test, string $role): User
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), $test->smp), $role);

    return $user;
}

function ksrAs(mixed $test, User $user): mixed
{
    $test->flushSession();

    return $test->actingAs($user);
}

function ksrOpen(mixed $test, User $user, string $amount = '1.000.000'): string
{
    ksrAs($test, $user)->post(route('finance.cashier-sessions.store'), ['organization_id' => $test->smp->id, 'opening_amount' => $amount])->assertSessionHasNoErrors();

    return (string) DB::table('fn_cashier_sessions')->where('status', 'TERBUKA')->orderByDesc('id')->value('id');
}

/** @param  array<string, mixed>  $overrides */
function ksrPay(mixed $test, string $amount, array $overrides = []): TestResponse
{
    return $test->post(route('finance.payments.store'), $overrides + ['organization_id' => $test->smp->id, 'enrollment_id' => $test->enrollment, 'amount' => $amount, 'paid_on' => '2026-11-02', 'method' => 'TUNAI']);
}

/** @param  array<string, mixed>  $overrides */
function ksrSavings(mixed $test, string $action, string $amount, array $overrides = []): TestResponse
{
    return $test->post(route("finance.savings.{$action}"), $overrides + ['organization_id' => $test->smp->id, 'enrollment_id' => $test->enrollment, 'amount' => $amount, 'entry_date' => '2026-11-02', 'method' => 'TUNAI'] + ($action === 'withdraw' ? ['taken_by' => 'Ibu Siti'] : []));
}

/** Pengajuan bendahara yang disetujui $approver. */
function ksrExpense(mixed $test, string $description, string $amount, ?User $approver = null): string
{
    ksrAs($test, $test->bendahara)->get(route('finance.expenses.index'))->assertOk();
    $test->post(route('finance.expenses.store'), ['kas' => $test->smp->id, 'category_id' => (string) DB::table('fn_cash_categories')->where('code', 'ATK')->value('id'), 'description' => $description, 'amount' => $amount])->assertSessionHasNoErrors();
    $id = (string) DB::table('fn_expense_requests')->where('description', $description)->value('id');
    ksrAs($test, $approver ?? $test->admin)->post(route('finance.expenses.approve', ['expense' => $id]), ['approved_amount' => $amount])->assertSessionHasNoErrors();

    return $id;
}

/** @param  array<int, int>  $counts */
function ksrCount(mixed $test, string $session, array $counts): TestResponse
{
    return $test->post(route('finance.cashier-sessions.count', ['session' => $session]), ['counts' => $counts]);
}

function ksrSession(string $id): stdClass
{
    return DB::table('fn_cashier_sessions')->where('id', $id)->sole();
}

test('contoh PRD §5: modal + terima − keluar; angka sistem baru terlihat sesudah dihitung; selisih wajib beralasan (TK-U2, U3, U4)', function () {
    $expense = ksrExpense($this, 'Penarikan mitra', '2400000');
    $session = ksrOpen($this, $this->kasir);
    ksrPay($this, '7.000.000')->assertSessionHasNoErrors();
    ksrSavings($this, 'deposit', '700.000')->assertSessionHasNoErrors();
    ksrSavings($this, 'withdraw', '200.000')->assertSessionHasNoErrors();
    ksrPay($this, '1.000.000', ['method' => 'TRANSFER'])->assertSessionHasNoErrors();
    ksrPay($this, '100.000', ['method' => 'TABUNGAN'])->assertSessionHasNoErrors();
    $this->post(route('finance.cashier-sessions.pay', ['session' => $session, 'expense' => $expense]), ['amount' => '2400000'])->assertSessionHasNoErrors();

    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('finance/cashier-session')
        ->where('cashierSession.status', 'TERBUKA')->where('cashierSession.expected_amount', null)->where('cashierSession.cash_in', null)->where('own', true)
        ->has('moves', 6)
        ->where('moves', fn ($moves): bool => collect($moves)->where('cash', true)->sum('amount') === 7000000 + 700000 - 200000 - 2400000 && collect($moves)->where('cash', false)->count() === 2)
        ->where('payable', []));

    // Seharusnya 1.000.000 + 7.700.000 − 2.600.000 = 6.100.000; fisik 6.090.000.
    ksrCount($this, $session, [100000 => 60, 50000 => 1, 20000 => 2])->assertSessionHasNoErrors();
    expect(ksrSession($session))->status->toBe('DIHITUNG')->cash_in->toBe(7700000)->cash_out->toBe(2600000)->expected_amount->toBe(6100000)->counted_amount->toBe(6090000)->closed_at->toBeNull();
    ksrPay($this, '10.000')->assertSessionHasErrors('form');
    $this->post(route('finance.cashier-sessions.close', ['session' => $session]), ['note' => ' '])->assertSessionHasErrors('note');
    $this->post(route('finance.cashier-sessions.close', ['session' => $session]), ['note' => 'Salah kembalian'])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertInertia(fn (Assert $page) => $page
        ->where('cashierSession.status', 'DITUTUP')->where('cashierSession.difference', -10000)->where('cashierSession.difference_note', 'Salah kembalian')->where('payable', null));

    $audit = DB::table('audit_logs')->where('action', FinanceAuditAction::CASHIER_SESSION_CLOSED)->sole();
    expect(json_encode($audit))->toContain('-10000')->not->toContain('Salah kembalian');
    // Sesi yang ditutup tidak bisa diubah lagi.
    ksrCount($this, $session, [5000 => 0])->assertSessionHasErrors('form');
    $this->post(route('finance.cashier-sessions.resume', ['session' => $session]))->assertSessionHasErrors('form');
});

test('uang cocok → langsung ditutup; berbeda → boleh dilanjutkan dan dihitung lagi, hitungan pertama tetap tersimpan', function () {
    $session = ksrOpen($this, $this->kasir, '0');
    ksrCount($this, $session, [5000 => 1])->assertSessionHasNoErrors();
    $this->post(route('finance.cashier-sessions.resume', ['session' => $session]))->assertSessionHasNoErrors();
    expect(ksrSession($session))->status->toBe('TERBUKA')->expected_amount->toBeNull()->first_counted_amount->toBe(5000);
    ksrPay($this, '50.000')->assertSessionHasNoErrors();
    ksrCount($this, $session, [100000 => '-1'])->assertSessionHasErrors('counts.100000');
    ksrCount($this, $session, [100000 => '1,5'])->assertSessionHasErrors('counts.100000');
    ksrCount($this, $session, [50000 => 1])->assertSessionHasNoErrors();
    expect(ksrSession($session))->status->toBe('DITUTUP')->counted_amount->toBe(50000)->first_counted_amount->toBe(5000)->count_attempts->toBe(2)->difference_note->toBeNull();
});

test('kasir tanpa sesi: tunai ditolak, transfer boleh; tanggal mundur dan sesi kemarin ditolak (TK-U1)', function () {
    ksrAs($this, $this->kasir);
    ksrPay($this, '10.000')->assertSessionHasErrors(['form' => 'Buka sesi kasir dulu sebelum mencatat transaksi tunai (menu Sesi kasir).']);
    ksrSavings($this, 'deposit', '10.000')->assertSessionHasErrors('form');
    ksrPay($this, '10.000', ['method' => 'TRANSFER'])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier.index', ['lembaga' => $this->smp->id]))->assertInertia(fn (Assert $page) => $page->where('canImport', false)->where('drawer', ['required' => true, 'cashier_only' => true, 'session' => null]));
    expect(DB::table('fn_payments')->whereNotNull('cashier_session_id')->count())->toBe(0);

    $this->get(route('finance.cashier-sessions.index', ['buka' => $this->smp->id]))->assertInertia(fn (Assert $page) => $page->where('openFor', $this->smp->id));
    $this->get(route('finance.cashier-sessions.index', ['buka' => $this->mts->id]))->assertInertia(fn (Assert $page) => $page->where('openFor', null));

    $session = ksrOpen($this, $this->kasir);
    $this->post(route('finance.cashier-sessions.store'), ['organization_id' => $this->smp->id, 'opening_amount' => '0'])->assertSessionHasErrors('form');
    ksrPay($this, '10.000', ['paid_on' => '2026-11-01'])->assertSessionHasErrors('paid_on');
    ksrSavings($this, 'deposit', '10.000', ['entry_date' => '2026-11-01'])->assertSessionHasErrors('entry_date');

    $this->travelTo(CarbonImmutable::parse('2026-11-03 08:00:00', BusinessClock::timezone()));
    ksrPay($this, '10.000', ['paid_on' => '2026-11-03'])->assertSessionHasErrors(['form' => 'Sesi kasir Anda dari hari sebelumnya belum ditutup. Tutup dulu di halaman Sesi kasir.']);
    ksrCount($this, $session, [100000 => 10])->assertSessionHasNoErrors();
    ksrOpen($this, $this->kasir);
    ksrPay($this, '10.000', ['paid_on' => '2026-11-03'])->assertSessionHasNoErrors();
});

test('lembaga yang tidak mewajibkan sesi: cara lama tetap jalan (TK-U10)', function () {
    $this->post(route('finance.cashier-session-rule.set'), ['target' => 'lembaga', 'organization_id' => $this->smp->id, 'required' => '0'])->assertSessionHasNoErrors();
    ksrAs($this, $this->kasir);
    ksrPay($this, '10.000', ['paid_on' => '2026-11-01'])->assertSessionHasNoErrors();
    $payment = (string) DB::table('fn_payments')->value('id');
    $this->post(route('finance.payments.void', ['payment' => $payment]), ['reason' => 'Salah'])->assertSessionHasNoErrors();
    ksrAs($this, $this->bendahara)->post(route('finance.cashier-session-rule.set'), ['target' => 'yayasan', 'required' => '1'])->assertForbidden();
});

test('pembatalan: di sesi terbuka mengurangi laci; sesudah ditutup hanya bendahara dan tampil sebagai koreksi (TK-U5, U6)', function () {
    $session = ksrOpen($this, $this->kasir, '0');
    ksrPay($this, '50.000')->assertSessionHasNoErrors();
    ksrPay($this, '20.000')->assertSessionHasNoErrors();
    [$first, $second] = DB::table('fn_payments')->orderBy('amount', 'desc')->pluck('id')->all();
    $void = fn (string $payment): TestResponse => $this->post(route('finance.payments.void', ['payment' => $payment]), ['reason' => 'Salah input']);
    $void($first)->assertSessionHasNoErrors();
    ksrCount($this, $session, [20000 => 1])->assertSessionHasNoErrors();
    expect(ksrSession($session))->status->toBe('DITUTUP')->cash_in->toBe(20000);

    $void($second)->assertSessionHasErrors(['form' => 'Kasir hanya bisa membatalkan transaksinya sendiri selama sesinya masih terbuka. Minta bendahara membatalkannya.']);
    $this->travel(5)->minutes();
    ksrAs($this, $this->bendahara);
    $void($second)->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('own', false)->where('cashierSession.cash_in', 20000)
        ->where('moves', fn ($moves): bool => collect($moves)->pluck('corrected', 'amount')->all() === [50000 => false, 20000 => true]));
});

test('uang keluar tidak boleh melebihi isi laci, termasuk saat membatalkan penerimaan (TK-U9)', function () {
    $expense = ksrExpense($this, 'Beli galon', '80000');
    $session = ksrOpen($this, $this->kasir, '50.000');
    $pay = fn (): TestResponse => $this->post(route('finance.cashier-sessions.pay', ['session' => $session, 'expense' => $expense]), ['amount' => '80000']);
    $pay()->assertSessionHasErrors('amount');
    ksrSavings($this, 'deposit', '60.000')->assertSessionHasNoErrors();
    $pay()->assertSessionHasNoErrors();
    // Laci tinggal 30.000: penarikan 40.000 dan pengembalian setoran 60.000 ditolak.
    ksrSavings($this, 'withdraw', '40.000')->assertSessionHasErrors('amount');
    $this->post(route('finance.savings.void', ['entry' => DB::table('fn_savings_entries')->value('id')]), ['reason' => 'Salah'])->assertSessionHasErrors('form');
    // Realisasi dibatalkan bendahara → uangnya kembali ke laci.
    ksrAs($this, $this->bendahara)->post(route('finance.expenses.void-realization', ['expense' => $expense]), ['reason' => 'Batal beli'])->assertSessionHasNoErrors();
    ksrAs($this, $this->kasir);
    ksrCount($this, $session, [100000 => 1, 10000 => 1])->assertSessionHasNoErrors();
    expect(ksrSession($session)->status)->toBe('DITUTUP');
});

test('kasir hanya membayar yang sudah disetujui, dan bukan yang ia setujui sendiri', function () {
    $own = ksrExpense($this, 'Disetujui admin', '10000');
    $session = ksrOpen($this, $this->admin);
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertInertia(fn (Assert $page) => $page->where('payable.0.own_decision', true));
    $this->post(route('finance.cashier-sessions.pay', ['session' => $session, 'expense' => $own]), ['amount' => '10000'])->assertSessionHasErrors(['form' => 'Anda yang menyetujui pengajuan ini, jadi uangnya harus dikeluarkan orang lain.']);

    ksrAs($this, $this->bendahara)->post(route('finance.expenses.store'), ['kas' => $this->smp->id, 'category_id' => (string) DB::table('fn_cash_categories')->where('code', 'ATK')->value('id'), 'description' => 'Belum disetujui', 'amount' => '10000'])->assertSessionHasNoErrors();
    $pending = (string) DB::table('fn_expense_requests')->where('description', 'Belum disetujui')->value('id');
    $kasirSession = ksrOpen($this, $this->kasir);
    $this->post(route('finance.cashier-sessions.pay', ['session' => $kasirSession, 'expense' => $pending]), ['amount' => '10000'])->assertSessionHasErrors('form');
    // Halaman Pengeluaran, Kas, pembukuan, dan impor tidak dibuka untuk kasir.
    foreach (['finance.expenses.index', 'finance.cash.index', 'finance.journals.index', 'finance.payment-import.index', 'finance.settings.index'] as $route) {
        $this->get(route($route))->assertForbidden();
    }

    $this->post(route('finance.expenses.realize', ['expense' => $own]), ['account_id' => $this->cash, 'entry_date' => '2026-11-02', 'amount' => '10000'])->assertStatus(404);
});

test('sesi terisolasi: kasir lain 404, pemeriksa hanya melihat, lembaga lain tidak terlihat (TK-U7)', function () {
    $session = ksrOpen($this, $this->kasir);
    $other = ksrUser($this, 'kasir');
    ksrAs($this, $other)->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertNotFound();
    ksrCount($this, $session, [])->assertNotFound();
    $this->get(route('finance.cashier-sessions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('sessions.total', 0)->where('canVerify', false)->has('desks', 1));
    $this->post(route('finance.cashier-sessions.store'), ['organization_id' => $this->mts->id, 'opening_amount' => '0'])->assertNotFound();

    ksrAs($this, $this->bendahara)->get(route('finance.cashier-sessions.index'))->assertInertia(fn (Assert $page) => $page->where('sessions.total', 1)->where('canVerify', true)->where('desks', []));
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertOk();
    ksrCount($this, $session, [])->assertNotFound();
    $this->post(route('finance.cashier-sessions.store'), ['organization_id' => $this->smp->id, 'opening_amount' => '0'])->assertForbidden();

    $guru = User::factory()->create();
    CoreFixtures::assign(CoreFixtures::member($guru, $this->tenant), $this->smp);
    ksrAs($this, $guru)->get(route('finance.cashier-sessions.index'))->assertForbidden();
});

test('bendahara tetap bisa mencatat tunai dan tanggal mundur tanpa sesi', function () {
    ksrAs($this, $this->bendahara);
    ksrPay($this, '10.000', ['paid_on' => '2026-10-30'])->assertSessionHasNoErrors();
    ksrPay($this, '10.000')->assertSessionHasNoErrors();
    expect(DB::table('fn_payments')->whereNull('cashier_session_id')->count())->toBe(2);
});
