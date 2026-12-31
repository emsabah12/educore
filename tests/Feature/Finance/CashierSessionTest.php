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
use Modules\Finance\Application\Cash\CashBalances;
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

/*
 * TK-2: pemeriksaan bendahara, hitung ulang, selisih di buku kas & jurnal, laporan, Beranda.
 */

/** Pembukuan mulai 1 Okt 2026, dijalankan Admin. */
function ksrLedger(mixed $test): void
{
    ksrAs($test, $test->admin)->get(route('finance.ledger-settings.index'))->assertOk();
    $test->post(route('finance.ledger-period.set'), ['start_date' => '2026-10-01', 'fiscal_start_month' => '7'])->assertSessionHasNoErrors();
    ksrProcess($test);
}

function ksrProcess(mixed $test): void
{
    $test->artisan('finance:ledger-process')->assertSuccessful();
}

/** Sesi kasir: saldo awal 100.000 + satu pembayaran 50.000, dihitung $counts dan ditutup. @param array<int, int> $counts */
function ksrClosed(mixed $test, array $counts): string
{
    $session = ksrOpen($test, $test->kasir, '100.000');
    ksrPay($test, '50.000')->assertSessionHasNoErrors();
    ksrCount($test, $session, $counts)->assertSessionHasNoErrors();

    if (ksrSession($session)->status === 'DIHITUNG') {
        $test->post(route('finance.cashier-sessions.close', ['session' => $session]), ['note' => 'Salah kembalian'])->assertSessionHasNoErrors();
    }

    return $session;
}

/** @param  array<string, string>  $data */
function ksrVerify(mixed $test, string $session, string $amount, array $data = []): TestResponse
{
    $response = $test->post(route('finance.cashier-sessions.verify', ['session' => $session]), $data + ['amount' => $amount]);
    // assertSessionHasNoErrors saja tidak menangkap galat server.
    expect($response->exception?->getMessage() ?? '')->not->toContain('SQLSTATE')->and($response->status())->toBeLessThan(500);

    return $response;
}

function ksrBalance(mixed $test): int
{
    return app(CashBalances::class)->balance($test->cash);
}

test('bendahara memeriksa: selisih kurang → Beban selisih kas dan saldo Kas tunai ikut turun (OD-TK-04)', function () {
    ksrLedger($this);
    $session = ksrClosed($this, [100000 => 1, 20000 => 2]);
    $before = ksrBalance($this);

    ksrAs($this, $this->bendahara)->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertInertia(fn (Assert $page) => $page->where('canVerify', true)->where('cashierSession.difference', -10000)->where('cashierSession.final_difference', null));
    ksrVerify($this, $session, '')->assertSessionHasErrors('amount');
    ksrVerify($this, $session, '140.000')->assertSessionHasNoErrors();

    expect(ksrSession($session))->status->toBe('DIPERIKSA')->verified_amount->toBe(140000)->verified_expected->toBe(150000)->verified_note->toBeNull();
    $entry = DB::table('fn_cash_entries')->where('source', 'SELISIH')->sole();
    expect($entry)->direction->toBe('KELUAR')->amount->toBe(10000)->source_id->toBe($session)->account_id->toBe($this->cash)
        ->and(ksrBalance($this))->toBe($before - 10000);
    ksrProcess($this);
    $lines = DB::table('fn_journal_lines as l')->join('fn_journals as j', 'j.id', '=', 'l.journal_id')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')->where('j.source_id', $entry->id)->orderBy('l.line_no')->get(['a.code', 'l.debit', 'l.credit']);
    expect($lines->map(fn ($line): array => [$line->code, $line->debit, $line->credit])->all())->toBe([['5-9200', 10000, 0], ['1-1100', 0, 10000]]);

    // Sekali saja; dan tidak bisa dibatalkan dari buku kas.
    ksrVerify($this, $session, '140.000')->assertSessionHasErrors('form');
    $this->post(route('finance.cashier-sessions.return', ['session' => $session]), ['note' => 'Hitung lagi'])->assertSessionHasErrors('form');
    $this->post(route('finance.cash-entries.void', ['entry' => $entry->id]), ['reason' => 'Coba'])->assertSessionHasErrors('form');
    expect(DB::table('fn_cash_entries')->where('source', 'SELISIH')->count())->toBe(1);
    $audit = json_encode(DB::table('audit_logs')->where('action', FinanceAuditAction::CASHIER_SESSION_VERIFIED)->sole());
    expect($audit)->toContain('-10000');
});

test('selisih lebih → Pendapatan selisih kas; cocok → tidak ada baris kas', function () {
    ksrLedger($this);
    $over = ksrClosed($this, [100000 => 1, 50000 => 1, 5000 => 1]);
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $over, '155.000')->assertSessionHasNoErrors();
    ksrProcess($this);
    expect(DB::table('fn_journal_lines as l')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '4-9200')->sum('l.credit'))->toEqual(5000);

    $exact = ksrClosed($this, [50000 => 3]);
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $exact, '150.000')->assertSessionHasNoErrors();
    expect(DB::table('fn_cash_entries')->where('source', 'SELISIH')->count())->toBe(1);
});

test('uang yang diterima berbeda dari hitungan kasir: catatan wajib, dan hitungan bendahara yang dipakai', function () {
    $session = ksrClosed($this, [50000 => 3]);
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $session, '130.000')->assertSessionHasErrors('note');
    expect(ksrSession($session)->status)->toBe('DITUTUP');
    ksrVerify($this, $session, '130.000', ['note' => 'Satu lembar 20.000 palsu'])->assertSessionHasNoErrors();
    expect(DB::table('fn_cash_entries')->where('source', 'SELISIH')->value('amount'))->toBe(20000)
        ->and(json_encode(DB::table('audit_logs')->where('action', FinanceAuditAction::CASHIER_SESSION_VERIFIED)->sole()))->not->toContain('palsu');
});

test('kuitansi ganda yang dibatalkan sesudah sesi ditutup tidak dibebankan lagi sebagai selisih', function () {
    $session = ksrOpen($this, $this->kasir, '100.000');
    ksrPay($this, '50.000')->assertSessionHasNoErrors();
    ksrPay($this, '40.000')->assertSessionHasNoErrors();
    ksrCount($this, $session, [50000 => 3])->assertSessionHasNoErrors();
    $this->post(route('finance.cashier-sessions.close', ['session' => $session]), ['note' => 'Kuitansi dobel'])->assertSessionHasNoErrors();
    $this->travel(5)->minutes();
    ksrAs($this, $this->bendahara)->post(route('finance.payments.void', ['payment' => (string) DB::table('fn_payments')->where('amount', 40000)->value('id')]), ['reason' => 'Dobel'])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertInertia(fn (Assert $page) => $page->where('cashierSession.difference', -40000)->where('cashierSession.current_expected', 150000));
    ksrVerify($this, $session, '150.000')->assertSessionHasNoErrors();
    expect(DB::table('fn_cash_entries')->where('source', 'SELISIH')->count())->toBe(0)
        ->and(ksrSession($session))->verified_expected->toBe(150000);
});

test('dikembalikan → kasir menghitung ulang tanpa transaksi baru, walau sudah membuka sesi lain', function () {
    $session = ksrClosed($this, [100000 => 1]);
    ksrAs($this, $this->bendahara);
    $return = fn (string $note): TestResponse => $this->post(route('finance.cashier-sessions.return', ['session' => $session]), ['note' => $note]);
    $return('')->assertSessionHasErrors('note');
    $return('Lembar 50.000 terselip')->assertSessionHasNoErrors();
    ksrVerify($this, $session, '100.000')->assertSessionHasErrors('form');
    $recount = fn (array $counts, string $note = ''): TestResponse => $this->post(route('finance.cashier-sessions.recount', ['session' => $session]), ['counts' => $counts, 'note' => $note]);
    $recount([50000 => 3])->assertNotFound();

    ksrAs($this, $this->kasir)->get(route('finance.cashier-sessions.index'))->assertInertia(fn (Assert $page) => $page->has('returned', 1)->where('returned.0.id', $session));
    $other = ksrOpen($this, $this->kasir, '0');
    ksrPay($this, '10.000')->assertSessionHasNoErrors();
    expect(DB::table('fn_payments')->where('cashier_session_id', $session)->count())->toBe(1)
        ->and(DB::table('fn_payments')->where('cashier_session_id', $other)->count())->toBe(1);
    ksrCount($this, $session, [50000 => 3])->assertSessionHasErrors('form');
    $recount([100000 => 1])->assertSessionHasErrors('note');
    $recount([50000 => 3])->assertSessionHasNoErrors();
    expect(ksrSession($session))->status->toBe('DITUTUP')->counted_amount->toBe(150000)->first_counted_amount->toBe(100000)->count_attempts->toBe(2)->difference_note->toBeNull()->return_count->toBe(1);
    $recount([50000 => 3])->assertSessionHasErrors('form');
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $session, '150.000')->assertSessionHasNoErrors();
});

test('tidak bisa memeriksa sesi sendiri; kasir dan lembaga lain ditolak (TK-U8)', function () {
    $own = ksrOpen($this, $this->admin, '0');
    ksrCount($this, $own, [100000 => 0])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.show', ['session' => $own]))->assertInertia(fn (Assert $page) => $page->where('canVerify', false));
    ksrVerify($this, $own, '0')->assertSessionHasErrors(['form' => 'Sesi Anda sendiri harus diperiksa orang lain.']);

    $session = ksrClosed($this, [50000 => 3]);
    ksrVerify($this, $session, '150.000')->assertForbidden();
    $this->post(route('finance.cashier-sessions.return', ['session' => $session]), ['note' => 'Hitung lagi'])->assertForbidden();
    ksrAs($this, ksrUser($this, 'kasir'));
    ksrVerify($this, $session, '150.000')->assertNotFound();

    $mts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($mts, $this->tenant), $this->mts), 'bendahara');
    ksrAs($this, $mts);
    ksrVerify($this, $session, '150.000')->assertNotFound();
    $this->get(route('finance.cashier-sessions.report', ['session' => $session]))->assertNotFound();
    $this->get(route('finance.cashier-sessions.export', ['session' => $session]))->assertNotFound();
});

test('selisih kurang yang melebihi saldo Kas tunai ditolak, tidak membuat saldo minus', function () {
    $session = ksrClosed($this, [100000 => 0]);
    DB::table('fn_cash_accounts')->where('id', $this->cash)->update(['opening_balance' => 0]);
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $session, '0')->assertSessionHasErrors('form');
    expect(ksrSession($session)->status)->toBe('DITUTUP');
});

test('Beranda bendahara dan saringan: menunggu diperiksa serta lupa ditutup', function () {
    $card = fn (?int $value, ?string $text = null) => fn (Assert $page) => $page->where('cards', function ($cards) use ($value, $text): bool {
        $card = collect($cards)->firstWhere('key', 'finance.cashier_sessions');

        return ($card['value'] ?? null) === $value && ($text === null || $card['description'] === $text);
    });
    ksrAs($this, $this->bendahara)->get(route('dashboard'))->assertInertia($card(null));
    $closed = ksrClosed($this, [50000 => 3]);
    $open = ksrOpen($this, $this->kasir, '0');
    ksrAs($this, $this->bendahara)->get(route('dashboard'))->assertInertia($card(1, '1 menunggu diperiksa.'));
    $this->travelTo(CarbonImmutable::parse('2026-11-03 08:00:00', BusinessClock::timezone()));
    $this->get(route('dashboard'))->assertInertia($card(2, '1 menunggu diperiksa, 1 lupa ditutup.'));
    $list = fn (array $query): TestResponse => $this->get(route('finance.cashier-sessions.index', $query));
    $list(['status' => 'PERLU'])->assertInertia(fn (Assert $page) => $page->where('sessions.total', 2)->where('filters.status', 'PERLU')->has('options.cashiers', 1));
    $list(['status' => 'DITUTUP', 'tanggal' => '2026-11-02'])->assertInertia(fn (Assert $page) => $page->where('sessions.total', 1)->where('sessions.rows.0.id', $closed));
    $list(['tanggal' => '2026-11-03'])->assertInertia(fn (Assert $page) => $page->where('sessions.total', 0));
    // Nilai saringan yang tidak sah diabaikan.
    $list(['tanggal' => '2026-02-31', 'kasir' => 'x', 'status' => 'X'])->assertInertia(fn (Assert $page) => $page->where('sessions.total', 2)->where('filters', ['date' => null, 'cashier' => null, 'status' => null]));
    ksrAs($this, $this->kasir)->get(route('dashboard'))->assertInertia($card(null));
    expect($open)->not->toBe($closed);
});

test('laporan harian: baru ada sesudah ditutup; cetak dan Excel, teks "=" tidak menjadi rumus', function () {
    $session = ksrOpen($this, $this->kasir, '100.000');
    foreach (['report', 'export'] as $kind) {
        $this->get(route("finance.cashier-sessions.{$kind}", ['session' => $session]))->assertNotFound();
    }

    ksrPay($this, '50.000')->assertSessionHasNoErrors();
    ksrCount($this, $session, [100000 => 1])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.report', ['session' => $session]))->assertNotFound();
    $this->post(route('finance.cashier-sessions.close', ['session' => $session]), ['note' => '=1+1 lupa'])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier-sessions.report', ['session' => $session]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('print/cashier-session')->where('cashierSession.difference', -50000)->has('moves', 1)->missing('cashierSession.cashier_membership_id'));

    ksrAs($this, $this->bendahara);
    $file = $this->get(route('finance.cashier-sessions.export', ['session' => $session]))->assertOk()->assertDownload();
    $zip = new ZipArchive;
    $zip->open($file->baseResponse->getFile()->getPathname());
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $strings = $sheet.$zip->getFromName('xl/sharedStrings.xml');
    expect($strings)->toContain('=1+1 lupa')->toContain('Ahmad Fauzi')->and($sheet)->not->toContain('<f>');
});

test('migrasi menambah akun selisih kas ke COA lama; tidak bisa dibatalkan bila sudah ada sesi yang diperiksa', function () {
    ksrLedger($this);
    DB::table('fn_ledger_accounts')->where('system_key', 'CASH_OVER')->delete();
    DB::table('fn_ledger_accounts')->where('system_key', 'CASH_SHORT')->update(['system_key' => null, 'name' => 'Akun buatan sendiri']);
    $migration = require base_path('modules/Finance/Database/Migrations/2027_01_04_300036_add_verification_to_fn_cashier_sessions.php');
    $migration->down();
    $migration->up();
    expect(DB::table('fn_ledger_accounts')->whereIn('system_key', ['CASH_OVER', 'CASH_SHORT'])->orderBy('code')->pluck('name', 'code')->all())
        ->toBe(['4-9200' => 'Pendapatan selisih kas', '5-9201' => 'Beban selisih kas'])
        ->and(DB::table('fn_ledger_accounts')->whereNull('parent_id')->where('is_header', false)->count())->toBe(0);

    $session = ksrClosed($this, [50000 => 3]);
    ksrAs($this, $this->bendahara);
    ksrVerify($this, $session, '150.000')->assertSessionHasNoErrors();
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});
