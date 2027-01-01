<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Discount\ManageDiscounts;
use Modules\Finance\Contracts\ExpenseLinks;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Settlement\Settlement;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\NoticeFixtures;

/*
 * Hak mitra & settlement MT-2 (PRD-015 §7–§9, §11; PRD-014 §12: LD-U2, LD-U4, LD-U5). "Hari ini" 30 Desember 2026.
 * SMP Unit 3: Ahmad (mitra A) & Citra (mitra B); MTs Unit 1: Budi (mitra A). Tarif Rp 130.000, fee Rp 10.000 → hak
 * mitra Rp 120.000. Kas tunai SMP Rp 5.000.000.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-30 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs($this->admin);

    foreach ([['Ahmad', $this->smp], ['Citra', $this->smp], ['Budi', $this->mts]] as [$name, $organization]) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $organization->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
    }

    $this->a = pstPartner($this->tenant, 'Laundry A', $this->smp, $this->mts);
    $this->b = pstPartner($this->tenant, 'Laundry B', $this->smp);

    foreach ([$this->smp, $this->mts] as $organization) {
        $this->get(route('finance.cash.index', ['kas' => $organization->id]))->assertOk();
        $this->post(route('laundry.tariffs.store'), ['organization_id' => $organization->id, 'academic_year_id' => $this->year->id, 'tariff' => '130.000', 'fee' => '10.000'])->assertSessionHasNoErrors();
    }

    $this->cash = (string) DB::table('fn_cash_accounts')->where('organization_id', $this->smp->id)->where('kind', 'TUNAI')->value('id');
    $this->patch(route('finance.cash-accounts.update', ['account' => $this->cash]), ['opening_balance' => '5000000', 'opening_date' => '2026-10-01'])->assertSessionHasNoErrors();

    pstJoin($this, 'Ahmad', $this->a);
    pstJoin($this, 'Citra', $this->b);
    pstJoin($this, 'Budi', $this->a, $this->mts);
    CoreFixtures::syncAccess();
});

function pstPartner(Tenant $tenant, string $name, Organization ...$organizations): Partner
{
    $manage = app(ManagePartners::class);
    $partner = $manage->create($tenant->id, PartnerInput::from([
        'name' => $name, 'contact_name' => 'PJ', 'phone' => '081234567890', 'bank_name' => 'BJB', 'account_number' => '123456789', 'account_holder' => 'PJ',
    ]));

    foreach ($organizations as $organization) {
        $manage->addUnit($partner, $organization->id, BusinessKind::Laundry);
    }

    return $partner;
}

function pstEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

function pstJoin(mixed $test, string $name, Partner $partner, ?Organization $organization = null, string $start = '2026-12-01'): Participant
{
    $test->post(route('laundry.participants.store'), [
        'organization_id' => ($organization ?? $test->smp)->id, 'enrollment_id' => pstEnrollment($name), 'partner_id' => $partner->id, 'start_on' => $start,
    ])->assertSessionHasNoErrors();

    return Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment($name))->orderByDesc('start_on')->firstOrFail();
}

function pstBill(mixed $test, string $from = '2026-12', string $to = '2026-12', ?Organization $organization = null): void
{
    $test->post(route('finance.invoices.generate'), [
        'organization_id' => ($organization ?? $test->smp)->id, 'academic_year_id' => $test->year->id, 'from' => $from, 'to' => $to,
        'fee_type_id' => (string) DB::table('fn_fee_types')->where('audience', 'LAUNDRY')->value('id'),
    ])->assertSessionHasNoErrors();
}

/** Bayar tunai; mengembalikan id kuitansi. */
function pstPay(mixed $test, string $name, string $amount, ?Organization $organization = null, string $method = 'TUNAI'): string
{
    $test->post(route('finance.payments.store'), [
        'organization_id' => ($organization ?? $test->smp)->id, 'enrollment_id' => pstEnrollment($name), 'amount' => $amount, 'paid_on' => '2026-12-30', 'method' => $method,
    ])->assertSessionHasNoErrors();

    return (string) DB::table('fn_payments')->orderByDesc('receipt_sequence')->orderByDesc('created_at')->where('enrollment_id', pstEnrollment($name))->value('id');
}

/** @return list<string> "mitra Y-m hak [ditarik]", urut mitra lalu tanggal */
function pstRights(): array
{
    return DB::table('pt_entitlements as e')->join('pt_partners as p', 'p.id', '=', 'e.partner_id')->orderBy('p.name')->orderBy('e.available_on')->orderBy('e.description')
        ->get(['p.name', 'e.available_on', 'e.net', 'e.withdrawn_at'])->map(fn ($row): string => "{$row->name} ".substr((string) $row->available_on, 0, 10)." {$row->net}".($row->withdrawn_at === null ? '' : ' ditarik'))->all();
}

function pstStore(mixed $test, Partner $partner, int $total, ?Organization $organization = null, string $cutoff = '2026-12-30'): TestResponse
{
    return $test->post(route('partner.settlements.store'), ['partner_id' => $partner->id, 'organization_id' => ($organization ?? $test->smp)->id, 'cutoff_on' => $cutoff, 'expected_total' => $total]);
}

function pstSettle(mixed $test, Partner $partner, int $total): Settlement
{
    pstStore($test, $partner, $total)->assertRedirect()->assertSessionHasNoErrors();

    return Settlement::query()->withoutGlobalScope('tenant')->orderByDesc('number')->firstOrFail();
}

/** Masuk sebagai orang lain dengan role di lembaga (atau tingkat yayasan bila null). */
function pstAs(mixed $test, string $role, ?Organization $organization = null): void
{
    $user = User::factory()->create();
    $member = CoreFixtures::member($user, $test->tenant);
    $organization === null ? CoreFixtures::tenantRole($member, $role) : CoreFixtures::assignmentRole(CoreFixtures::assign($member, $organization), $role);
    $test->flushSession();
    $test->actingAs($user);
}

function pstAsAdmin(mixed $test): void
{
    $test->flushSession();
    $test->actingAs($test->admin);
}

function pstApprove(mixed $test, Settlement $settlement, string $amount): TestResponse
{
    pstAs($test, 'admin-keuangan');
    $response = $test->post(route('finance.expenses.approve', ['expense' => $settlement->expense_request_id]), ['approved_amount' => $amount]);
    pstAsAdmin($test);

    return $response;
}

function pstRealize(mixed $test, Settlement $settlement, string $amount): TestResponse
{
    return $test->post(route('finance.expenses.realize', ['expense' => $settlement->expense_request_id]), ['account_id' => $test->cash, 'entry_date' => '2026-12-30', 'amount' => $amount, 'proof' => pstProof()]);
}

function pstProof(string $name = 'IMG_kasir_pribadi.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 40, 40);
}

/** @return array<string, int> kode akun → saldo (debit − kredit) jurnal sah */
function pstBalances(mixed $test): array
{
    $test->get(route('finance.journals.index'))->assertOk();
    // Periksa keseimbangan sekarang, lalu kembali ke COMMIT (jurnal berikutnya disimpan kepala dulu, baru barisnya).
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    DB::statement('SET CONSTRAINTS ALL DEFERRED');

    return DB::table('fn_journal_lines as l')->join('fn_journals as j', 'j.id', '=', 'l.journal_id')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('j.status', 'SAH')->where('l.organization_id', $test->smp->id)->groupBy('a.code')->orderBy('a.code')
        ->selectRaw('a.code, sum(l.debit - l.credit) as net')->pluck('net', 'code')->map(fn ($value) => (int) $value)->all();
}

function pstActivateLedger(mixed $test, string $start): void
{
    $test->post(route('finance.ledger-period.set'), ['start_date' => $start, 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $test->post(route('finance.ledger-rebuild'), ['mulai' => '1'])->assertSessionHasNoErrors();

    for ($i = 0; $i < 20 && DB::table('fn_ledger_settings')->whereNotNull('rebuild_version')->exists(); $i++) {
        $test->post(route('finance.ledger-rebuild'))->assertSessionHasNoErrors();
    }
}

test('hak mitra lahir saat tagihan lunas, bukan saat dicicil; kuitansi batal menariknya; satu kuitansi bisa untuk dua mitra (LD-U2, U4, U5)', function () {
    pstBill($this, '2026-12', '2027-01');
    $first = pstPay($this, 'Ahmad', '50.000');
    expect(pstRights())->toBe([]);

    // Januari pindah ke mitra B: satu kuitansi melunasi Desember (A) dan Januari (B).
    $row = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Ahmad'))->sole();
    $this->post(route('laundry.participants.switch', ['participant' => $row->id]), ['partner_id' => $this->b->id, 'effective_on' => '2027-01-01'])->assertSessionHasNoErrors();
    $second = pstPay($this, 'Ahmad', '210.000');
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000', 'Laundry B 2027-01-01 120000'])
        ->and(DB::table('pt_entitlements')->orderBy('available_on')->value('description'))->toContain('Ahmad');

    $this->post(route('finance.payments.void', ['payment' => $second]), ['reason' => 'Salah input'])->assertSessionHasNoErrors();
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000 ditarik', 'Laundry B 2027-01-01 120000 ditarik']);
    pstPay($this, 'Ahmad', '80.000');
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000', 'Laundry B 2027-01-01 120000 ditarik'])->and($first)->not->toBe($second);
});

test('dibayar di muka: haknya baru bisa dibayarkan saat bulannya tiba (OD-MT-10)', function () {
    pstBill($this, '2026-12', '2027-02');
    pstPay($this, 'Ahmad', '390.000');
    $this->get(route('partner.settlements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('partner/settlements')
        ->has('ready', 1)->where('ready.0.ready', 120000)->where('ready.0.later', 240000)->where('ready.0.can_create', true));
    pstStore($this, $this->a, 360000, cutoff: '2027-02-28')->assertSessionHasErrorsIn('settlement', ['cutoff_on']);
    pstStore($this, $this->a, 360000)->assertSessionHasErrorsIn('settlement', ['form']);
    expect(DB::table('pt_settlements')->count())->toBe(0)->and(DB::table('fn_expense_requests')->count())->toBe(0);
    pstSettle($this, $this->a, 120000);

    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00:00', BusinessClock::timezone()));
    pstStore($this, $this->a, 240000, cutoff: '2027-02-01')->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('pt_settlements')->orderBy('created_at')->pluck('number')->all())->toBe(['SET-202612-000001', 'SET-202702-000001']);
});

test('berhenti sesudah bayar di muka: hak bulan yang tidak diikuti ditahan; ikut lagi → hidup kembali', function () {
    pstBill($this, '2026-12', '2027-02');
    pstPay($this, 'Ahmad', '390.000');
    $row = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Ahmad'))->sole();
    $this->post(route('laundry.participants.stop', ['participant' => $row->id]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertSessionHasNoErrors();
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000', 'Laundry A 2027-01-01 120000 ditarik', 'Laundry A 2027-02-01 120000 ditarik'])
        ->and(DB::table('fn_invoices')->where('enrollment_id', pstEnrollment('Ahmad'))->where('status', 'LUNAS')->count())->toBe(3);
    pstJoin($this, 'Ahmad', $this->b, start: '2027-02-10');
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000', 'Laundry A 2027-01-01 120000 ditarik', 'Laundry B 2027-02-01 120000']);
});

test('settlement: diajukan otomatis, disetujui penuh, dibayar penuh, batal realisasi kembali Disetujui', function () {
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    $this->get(route('partner.settlements.create', ['mitra' => $this->a->id, 'lembaga' => $this->smp->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('partner/settlement-create')->where('draft.total', 120000)->where('draft.count', 1)->where('draft.subtotals.0.fee', 10000));
    $settlement = pstSettle($this, $this->a, 120000);
    $status = fn (): string => $settlement->refresh()->status->value;
    expect($status())->toBe('MENUNGGU');
    // Sudah masuk settlement: tidak bisa masuk lagi (MT-U7).
    pstStore($this, $this->a, 120000)->assertSessionHasErrorsIn('settlement', ['cutoff_on']);

    $this->get(route('finance.expenses.index'))->assertInertia(fn (Assert $page) => $page->where('expenses.rows.0.linked.label', "Penarikan {$settlement->number}")
        ->where('expenses.rows.0.category', 'Pembayaran hak mitra')->where('expenses.rows.0.can_decide', false));
    // Pembuat tidak bisa menyetujui sendiri; jumlahnya tidak bisa dikurangi.
    $this->post(route('finance.expenses.approve', ['expense' => $settlement->expense_request_id]), ['approved_amount' => '120000']);
    pstApprove($this, $settlement, '100000');
    expect($status())->toBe('MENUNGGU');
    pstApprove($this, $settlement, '120000')->assertSessionHasNoErrors();
    expect($status())->toBe('DISETUJUI');
    pstRealize($this, $settlement, '100000');
    expect($status())->toBe('DISETUJUI');
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    expect($status())->toBe('DIBAYAR')->and($settlement->paid_on?->toDateString())->toBe('2026-12-30');
    $this->get(route('partner.settlements.show', ['settlement' => $settlement->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('partner/settlement-show')->has('items', 1)->where('canCancel', false)->where('bank.number', '123456789'));
    // Pembayaran mitra tidak bisa ditautkan ke barang Sarpras.
    expect(app(ExpenseLinks::class)->find($this->tenant->id, $settlement->expense_request_id))->toBeNull();

    $this->post(route('partner.settlements.cancel', ['settlement' => $settlement->id]), ['reason' => 'Salah hitung'])->assertSessionHasErrorsIn('cancel', ['form']);
    $this->post(route('finance.expenses.void-realization', ['expense' => $settlement->expense_request_id]), ['reason' => 'Salah rekening'])->assertSessionHasNoErrors();
    expect($status())->toBe('DISETUJUI')->and($settlement->paid_on)->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'like', 'partner.settlement_%')->orderBy('id')->pluck('action')->sort()->values()->all())
        ->toBe(['partner.settlement_approved', 'partner.settlement_created', 'partner.settlement_paid', 'partner.settlement_reopened']);
});

test('ditolak atau dibatalkan: haknya bebas lagi (MT-U8); rinciannya tetap tersimpan', function () {
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    $first = pstSettle($this, $this->a, 120000);
    pstAs($this, 'admin-keuangan');
    $this->post(route('finance.expenses.reject', ['expense' => $first->expense_request_id]), ['decision_note' => 'Tunda bulan depan'])->assertSessionHasNoErrors();
    pstAsAdmin($this);
    expect($first->refresh()->status->value)->toBe('DIBATALKAN')->and($first->cancel_reason)->toBe('Ditolak: Tunda bulan depan');

    $second = pstSettle($this, $this->a, 120000);
    $cancel = route('partner.settlements.cancel', ['settlement' => $second->id]);
    pstApprove($this, $second, '120000')->assertSessionHasNoErrors();
    $this->post($cancel, ['reason' => 'x'])->assertSessionHasErrorsIn('cancel', ['reason']);
    $this->post($cancel, ['reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
    expect($second->refresh()->status->value)->toBe('DIBATALKAN')
        ->and(DB::table('fn_expense_requests')->where('id', $second->expense_request_id)->value('status'))->toBe('DIBATALKAN')
        ->and((string) DB::table('audit_logs')->pluck('changes')->implode(' '))->not->toContain('Salah tanggal');
    $this->post($cancel, ['reason' => 'Salah tanggal'])->assertSessionHasErrorsIn('cancel', ['form']);

    // Dibatalkan dari halaman Pengeluaran pun membebaskan haknya.
    $third = pstSettle($this, $this->a, 120000);
    $this->post(route('finance.expenses.cancel', ['expense' => $third->expense_request_id]))->assertSessionHasNoErrors();
    expect($third->refresh()->status->value)->toBe('DIBATALKAN')
        ->and(DB::table('pt_entitlements')->whereNotNull('settlement_id')->count())->toBe(0)
        ->and(DB::table('pt_settlement_items')->count())->toBe(3);
});

test('kuitansi yang haknya di settlement aktif ditolak dibatalkan, dengan urutannya (MT-U9); ganti mitra tidak menyentuhnya', function () {
    pstBill($this);
    $payment = pstPay($this, 'Ahmad', '130.000');
    $settlement = pstSettle($this, $this->a, 120000);
    $void = route('finance.payments.void', ['payment' => $payment]);
    $this->post($void, ['reason' => 'Salah input']);
    expect(json_encode(session()->all()))->toContain("sudah masuk penarikan {$settlement->number}")
        ->and(DB::table('fn_payments')->value('status'))->toBe('SAH')
        ->and(DB::table('fn_invoices')->where('enrollment_id', pstEnrollment('Ahmad'))->value('status'))->toBe('LUNAS');

    $row = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Ahmad'))->sole();
    $this->post(route('laundry.participants.switch', ['participant' => $row->id]), ['partner_id' => $this->b->id, 'effective_on' => '2026-12-15'])->assertSessionHasNoErrors();
    expect(DB::table('ld_invoice_partners')->where('enrollment_id', pstEnrollment('Ahmad'))->value('partner_id'))->toBe($this->a->id);

    $this->post(route('partner.settlements.cancel', ['settlement' => $settlement->id]), ['reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
    $this->post($void, ['reason' => 'Salah input'])->assertSessionHasNoErrors();
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000 ditarik']);
});

test('potongan penuh (Rp 0): hak mitra tetap ada, ditanggung pesantren; tagihan batal → ditarik', function () {
    $type = (string) DB::table('fn_fee_types')->where('audience', 'LAUNDRY')->value('id');
    app(ManageDiscounts::class)->set($this->tenant->id, $this->smp->id, pstEnrollment('Ahmad'), $type, $this->year->id, ManageDiscounts::KIND_PERCENT, '100', 'Yatim', null);
    pstBill($this);
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000']);
    $invoice = (string) DB::table('fn_invoices')->where('enrollment_id', pstEnrollment('Ahmad'))->value('id');
    $this->post(route('finance.invoices.void', ['invoice' => $invoice]), ['reason' => 'Tidak jadi'])->assertSessionHasNoErrors();
    expect(pstRights())->toBe(['Laundry A 2026-12-30 120000 ditarik']);
});

test('jurnal: settlement melunasi utang mitra, bukan beban; saldo awal menghitung yang sudah dibayarkan', function () {
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    pstPay($this, 'Citra', '130.000');
    pstActivateLedger($this, '2026-12-01');
    expect(pstBalances($this)['2-1200'])->toBe(-240000);
    $settlement = pstSettle($this, $this->a, 120000);
    pstApprove($this, $settlement, '120000')->assertSessionHasNoErrors();
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    $balances = pstBalances($this);
    expect($balances['2-1200'])->toBe(-120000)->and($balances['1-1100'])->toBe(5140000)->and($balances['4-1800'])->toBe(-20000)->and($balances)->not->toHaveKey('5-9100');

    // Pembukuan dimulai sesudahnya: angkanya sama lewat jurnal saldo awal.
    $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00:00', BusinessClock::timezone()));
    pstActivateLedger($this, '2027-01-01');
    expect(pstBalances($this))->toMatchArray(['2-1200' => -120000, '1-1100' => 5140000]);
});

test('mitra dengan settlement belum selesai tidak bisa dinonaktifkan; sesudah dibayar boleh (PRD-015 §5)', function () {
    pstBill($this);
    pstPay($this, 'Citra', '130.000');
    $settlement = pstSettle($this, $this->b, 120000);
    $row = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Citra'))->sole();
    $this->post(route('laundry.participants.switch', ['participant' => $row->id]), ['partner_id' => $this->a->id, 'effective_on' => '2026-12-30'])->assertSessionHasNoErrors();
    $url = route('partner.partners.deactivate', ['partner' => $this->b->id]);
    $this->post($url)->assertSessionHasErrorsIn('partner-status', ['form']);
    pstApprove($this, $settlement, '120000')->assertSessionHasNoErrors();
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    $this->post($url)->assertSessionHasNoErrors();
    expect($this->b->refresh()->is_active)->toBeFalse();
});

test('petugas lembaga hanya melihat hak & settlement lembaganya (MT-U15, MT-U16); tanpa izin 403', function () {
    pstBill($this);
    pstBill($this, organization: $this->mts);
    pstPay($this, 'Ahmad', '130.000');
    pstPay($this, 'Budi', '130.000', $this->mts);
    $settlement = pstSettle($this, $this->a, 120000);
    $show = route('partner.settlements.show', ['settlement' => $settlement->id]);

    pstAs($this, 'bendahara', $this->mts);
    $this->get(route('partner.settlements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('ready', 1)->where('ready.0.organization_id', $this->mts->id)->has('settlements.rows', 0));
    $this->get($show)->assertNotFound();
    $this->get(route('partner.settlements.create', ['mitra' => $this->b->id, 'lembaga' => $this->mts->id]))->assertNotFound();
    pstStore($this, $this->a, 120000)->assertNotFound();
    pstStore($this, $this->a, 120000, $this->mts)->assertRedirect()->assertSessionHasNoErrors();

    pstAs($this, 'kepala-lembaga', $this->smp);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCancel', false)->where('bank.number', '****6789'));
    $this->post(route('partner.settlements.cancel', ['settlement' => $settlement->id]), ['reason' => 'Salah tanggal'])->assertForbidden();
    pstStore($this, $this->a, 120000)->assertForbidden();
});

test('penanggung jawab melihat settlementnya sendiri; mitra lain 404 (MT-U1), pegawai 403 (MT-U3)', function () {
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    pstPay($this, 'Citra', '130.000');
    $mine = pstSettle($this, $this->a, 120000);
    $other = pstSettle($this, $this->b, 120000);
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'PJ A', 'username' => 'pj.a'])->assertSessionHasNoErrors();
    $login = function (string $username): void {
        $user = User::query()->where('username', $username)->sole();
        $user->forceFill(['must_change_password' => false])->save();
        $this->flushSession();
        $this->actingAs($user);
    };
    $login('pj.a');
    $this->get(route('partner.my-settlements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('partner/my-settlements')
        ->has('settlements.rows', 1)->where('settlements.rows.0.number', $mine->number)->where('myBusiness.manager', true));
    $this->get(route('partner.my-settlements.show', ['settlement' => $mine->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 1)->missing('bank')->missing('settlement.cancel_reason'));
    $this->get(route('partner.my-settlements.show', ['settlement' => $other->id]))->assertNotFound();
    $this->get(route('partner.settlements.index'))->assertForbidden();
    $this->post(route('partner.settlements.cancel', ['settlement' => $mine->id]), ['reason' => 'Coba-coba'])->assertNotFound();

    $this->post(route('partner.my-business.employees.store'), ['name' => 'Pegawai A', 'username' => 'pegawai.a'])->assertSessionHasNoErrors();
    $login('pegawai.a');
    $this->get(route('partner.my-settlements.index'))->assertForbidden();
    $this->get(route('partner.my-settlements.show', ['settlement' => $mine->id]))->assertForbidden();
});

test('database menjaga hak & settlement; migrasi melengkapi tagihan yang sudah lunas sebelum MT-2', function () {
    pstBill($this, '2026-12', '2027-01');
    pstPay($this, 'Ahmad', '260.000');
    pstPay($this, 'Citra', '50.000');
    $expected = pstRights();
    DB::table('pt_entitlements')->delete();
    $migration = require base_path('modules/Laundry/Database/Migrations/2027_01_01_700003_backfill_laundry_entitlements.php');
    $migration->up();
    $migration->up();
    expect(pstRights())->toBe($expected)->toBe(['Laundry A 2026-12-30 120000', 'Laundry A 2027-01-01 120000']);

    $settlement = pstSettle($this, $this->a, 120000);
    $try = fn (Closure $action): Closure => fn () => DB::transaction($action);
    expect($try(fn () => DB::table('pt_entitlements')->update(['partner_id' => $this->b->id])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('pt_entitlements')->update(['net' => 1])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('pt_settlements')->update(['status' => 'DIBAYAR'])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('fn_expense_requests')->where('id', $settlement->expense_request_id)->update(['status' => 'DISETUJUI', 'approved_amount' => 1])))->toThrow(QueryException::class);
});

test('settlement dibayar: hanya penanggung jawab mitranya yang dikabari, saat uangnya keluar (PRD-016 NT-3)', function () {
    foreach ([[$this->a, 'pj.a'], [$this->b, 'pj.b']] as [$partner, $username]) {
        $this->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => $username, 'username' => $username])->assertSessionHasNoErrors();
    }

    [$a, $b] = [User::query()->where('username', 'pj.a')->sole(), User::query()->where('username', 'pj.b')->sole()];
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    $settlement = pstSettle($this, $this->a, 120000);
    pstApprove($this, $settlement, '120.000')->assertSessionHasNoErrors();
    expect(NoticeFixtures::inbox($a, 'partner.'))->toBe([]);

    pstRealize($this, $settlement, '120.000')->assertSessionHasNoErrors();
    $rows = NoticeFixtures::inbox($a, 'partner.');
    expect($rows)->toHaveCount(1)->and(NoticeFixtures::inbox($b, 'partner.'))->toBe([])
        ->and($rows[0]->kind)->toBe('partner.settlement_paid')
        ->and($rows[0]->body)->toContain('sebesar Rp 120.000 sudah dibayar pada 30 Desember 2026')
        ->and($rows[0]->path)->toBe("/usaha-saya/settlement/{$settlement->id}");
    $a->forceFill(['must_change_password' => false])->save();
    $this->flushSession();
    $this->actingAs($a)->get($rows[0]->path)->assertOk();
});

// ── Saldo & daftar utang (PRD-015 §7.2, MT-4) ─────────────────────────────────

/** @return array<string, array<string, int>> "lembaga|mitra" → angka daftar utang; sekaligus memastikan cocok dengan neraca */
function pstPayables(mixed $test, bool $matches = true): array
{
    $rows = [];
    $test->get(route('partner.payables.index'))->assertOk()->assertInertia(function (Assert $page) use (&$rows, $matches): void {
        $props = $page->component('partner/payables')->toArray()['props'];

        foreach ($props['groups'] as $group) {
            if ($matches) {
                expect($group['ledger'])->toBe($group['payable']);
            }

            foreach ($group['rows'] as $row) {
                $rows["{$group['organization']}|{$row['partner']}"] = array_intersect_key($row, array_flip(['ready', 'in_process', 'unpaid', 'held', 'later', 'paid_out', 'payable']));
            }
        }
    });

    return $rows;
}

test('daftar utang: tiap keadaan masuk kolomnya dan totalnya selalu sama dengan Utang mitra di neraca (MT-U17)', function () {
    pstActivateLedger($this, '2026-12-01');
    $row = fn (int ...$values): array => $values + ['ready' => 0, 'in_process' => 0, 'unpaid' => 0, 'held' => 0, 'later' => 0, 'paid_out' => 0, 'payable' => 0];
    $key = "{$this->smp->name}|Laundry A";

    // Tagihan setahun dibuat sekaligus: hanya bulan yang sudah tiba yang menjadi utang.
    pstBill($this, '2026-12', '2027-06');
    expect(pstPayables($this))->toEqual([$key => $row(unpaid: 120000, payable: 120000), "{$this->smp->name}|Laundry B" => $row(unpaid: 120000, payable: 120000)]);

    // Dicicil belum menjadi hak; lunas + bayar Januari di muka.
    pstPay($this, 'Ahmad', '50.000');
    expect(pstPayables($this)[$key])->toEqual($row(unpaid: 120000, payable: 120000));
    pstPay($this, 'Ahmad', '210.000');
    expect(pstPayables($this)[$key])->toEqual($row(ready: 120000, later: 120000, payable: 120000));

    $settlement = pstSettle($this, $this->a, 120000);
    expect(pstPayables($this)[$key])->toEqual($row(in_process: 120000, later: 120000, payable: 120000));
    pstApprove($this, $settlement, '120.000')->assertSessionHasNoErrors();
    pstRealize($this, $settlement, '120.000')->assertSessionHasNoErrors();
    expect(pstPayables($this)[$key])->toEqual($row(later: 120000, paid_out: 120000));

    // Realisasi dibatalkan → utangnya kembali.
    $this->post(route('finance.expenses.void-realization', ['expense' => $settlement->expense_request_id]), ['reason' => 'Salah rekening'])->assertSessionHasNoErrors();
    expect(pstPayables($this)[$key])->toEqual($row(in_process: 120000, later: 120000, payable: 120000));
});

test('daftar utang: hak santri yang berhenti setelah lunas tampil sebagai ditahan; tagihan batal tidak dihitung', function () {
    pstActivateLedger($this, '2026-12-01');
    pstBill($this, '2026-12', '2027-02');
    pstPay($this, 'Ahmad', '390.000');
    $row = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Ahmad'))->sole();
    $this->post(route('laundry.participants.stop', ['participant' => $row->id]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertSessionHasNoErrors();
    $citra = Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', pstEnrollment('Citra'))->sole();
    $this->post(route('laundry.participants.stop', ['participant' => $citra->id]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00:00', BusinessClock::timezone()));
    $rows = pstPayables($this);
    expect($rows["{$this->smp->name}|Laundry A"])->toMatchArray(['ready' => 120000, 'held' => 240000, 'payable' => 360000])
        ->and($rows["{$this->smp->name}|Laundry B"])->toMatchArray(['unpaid' => 120000, 'held' => 0, 'payable' => 120000]);
});

test('daftar utang: petugas lembaga hanya melihat lembaganya; tanpa izin 403; pembukuan belum dimulai → tanpa pencocokan', function () {
    pstBill($this);
    pstBill($this, organization: $this->mts);
    $this->get(route('partner.payables.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('ledgerState', 'BELUM_MULAI')->has('groups', 2)->where('groups.0.ledger', null));

    pstAs($this, 'bendahara', $this->smp);
    expect(array_keys(pstPayables($this, matches: false)))->toBe(["{$this->smp->name}|Laundry A", "{$this->smp->name}|Laundry B"]);
    pstAs($this, 'pengurus-asrama', $this->smp);
    $this->get(route('partner.payables.index'))->assertForbidden();
});

test('saldo mitra: hanya miliknya, dengan riwayat dan saldo berjalan; pembayaran keluar menguranginya (MT-U18)', function () {
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'PJ A', 'username' => 'pj.a'])->assertSessionHasNoErrors();
    $user = User::query()->where('username', 'pj.a')->sole();
    $user->forceFill(['must_change_password' => false])->save();
    $open = function () use ($user): array {
        $this->flushSession();
        $this->actingAs($user);
        $props = [];
        $this->get(route('partner.my-settlements.index'))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });
        pstAsAdmin($this);

        return $props;
    };
    expect($open())->toMatchArray(['balances' => [], 'history' => ['rows' => [], 'total' => 0, 'page' => 1, 'last_page' => 1]]);

    pstBill($this, '2026-12', '2027-02');
    pstBill($this, organization: $this->mts);
    pstPay($this, 'Ahmad', '390.000');
    pstPay($this, 'Budi', '130.000', $this->mts);
    pstPay($this, 'Citra', '130.000');
    $settlement = pstSettle($this, $this->a, 120000);
    pstApprove($this, $settlement, '120.000')->assertSessionHasNoErrors();
    pstRealize($this, $settlement, '120.000')->assertSessionHasNoErrors();

    $props = $open();
    $rows = collect($props['balances'])->keyBy('organization_id');
    expect($rows)->toHaveCount(2)
        ->and($rows[$this->smp->id])->toMatchArray(['partner' => 'Laundry A', 'ready' => 0, 'later' => 240000, 'paid_out' => 120000])
        ->and($rows[$this->mts->id])->toMatchArray(['ready' => 120000, 'paid_out' => 0])
        ->and(array_map(fn (array $move): array => [$move['date'], $move['amount_in'], $move['amount_out'], $move['count'], $move['balance']], $props['history']['rows']))
        ->toBe([['2026-12-30', 0, 120000, 1, 120000], ['2026-12-30', 240000, 0, 2, 240000]])
        ->and($props['history']['rows'][0]['settlement'])->toBe($settlement->number)
        ->and(json_encode($props['balances']).json_encode($props['history']))->not->toContain('Laundry B')->not->toContain('Ahmad');

    // Bulan berikutnya tiba → bagian yang dibayar di muka menjadi siap diambil.
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00:00', BusinessClock::timezone()));
    expect(collect($open()['balances'])->firstWhere('organization_id', $this->smp->id))->toMatchArray(['ready' => 120000, 'later' => 120000]);
});

// ── Penarikan yang diajukan mitra (PRD-015 §7.2, MT-5) ─────────────────────────

/** Akun penanggung jawab mitra, dibuat bila belum ada, lalu masuk sebagai dia. */
function pstAsManager(mixed $test, Partner $partner, string $username): User
{
    $user = User::query()->where('username', $username)->first();

    if ($user === null) {
        pstAsAdmin($test);
        $test->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => $username, 'username' => $username])->assertSessionHasNoErrors();
        $user = User::query()->where('username', $username)->sole();
        $user->forceFill(['must_change_password' => false])->save();
    }

    $test->flushSession();
    $test->actingAs($user);

    return $user;
}

function pstRequest(mixed $test, int $total, ?Organization $organization = null): TestResponse
{
    $response = $test->post(route('partner.my-settlements.store'), ['organization_id' => ($organization ?? $test->smp)->id, 'expected_total' => $total]);
    // assertSessionHasNoErrors saja tidak menangkap galat server.
    expect($response->status())->toBeLessThan(500);

    return $response;
}

/** Diajukan penanggung jawab Laundry A. */
function pstRequested(mixed $test, int $total): Settlement
{
    pstAsManager($test, $test->a, 'pj.a');
    pstRequest($test, $total)->assertRedirect()->assertSessionHasNoErrors();

    return Settlement::query()->withoutGlobalScope('tenant')->where('origin', 'MITRA')->orderByDesc('number')->firstOrFail();
}

/**
 * @param  list<string>  $rejectNames  santri yang tidak dicentang
 */
function pstCheck(mixed $test, Settlement $settlement, array $rejectNames = [], string $reason = 'Tidak ada cucian bulan ini'): TestResponse
{
    $accepted = [];
    $reasons = [];

    foreach (DB::table('pt_settlement_items')->where('settlement_id', $settlement->id)->get(['id', 'description']) as $item) {
        in_array(explode(' — ', $item->description)[0], $rejectNames, true) ? $reasons[$item->id] = $reason : $accepted[] = $item->id;
    }

    $response = $test->post(route('partner.withdrawals.check', ['settlement' => $settlement->id]), ['accepted' => $accepted, 'reasons' => $reasons]);
    expect($response->status())->toBeLessThan(500);

    return $response;
}

/** Dua santri SMP di Laundry A yang sudah lunas: Ahmad dan Dedi. */
function pstTwoPaid(mixed $test): void
{
    $test->post(route('academic.students.store'), ['name' => 'Dedi', 'gender' => 'L', 'organization_id' => $test->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU'])->assertSessionHasNoErrors();
    pstJoin($test, 'Dedi', $test->a);
    pstBill($test);
    pstPay($test, 'Ahmad', '130.000');
    pstPay($test, 'Dedi', '130.000');
}

test('mitra mengajukan semua saldo siap diambil di satu lembaga; hanya satu yang berjalan; bukan nominal bebas', function () {
    pstBill($this, '2026-12', '2027-01');
    pstPay($this, 'Ahmad', '260.000');
    pstPay($this, 'Citra', '130.000');
    pstAsManager($this, $this->a, 'pj.a');
    $this->get(route('partner.my-settlements.index'))->assertInertia(fn (Assert $page) => $page->has('withdrawable', 1)
        ->where('withdrawable.0.amount', 120000)->where('withdrawable.0.count', 1)->where('withdrawable.0.open', null));
    pstRequest($this, 240000)->assertSessionHasErrorsIn('withdraw', ['form']);
    pstRequest($this, 120000)->assertSessionHasNoErrors();
    $settlement = Settlement::query()->withoutGlobalScope('tenant')->sole();
    expect($settlement)->status->value->toBe('DIAJUKAN')->total->toBe(120000)->requested_count->toBe(1)->expense_request_id->toBeNull()->partner_id->toBe($this->a->id)
        ->and(DB::table('fn_expense_requests')->count())->toBe(0);
    $this->get(route('partner.my-settlements.show', ['settlement' => $settlement->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('settlement.status_label', 'Menunggu diperiksa kasir')->missing('settlement.checked_by')->missing('settlement.cancel_reason'));
    // Klik dua kali, dan bulan berikutnya tiba sementara yang pertama belum selesai.
    pstRequest($this, 120000)->assertSessionHasErrorsIn('withdraw', ['form' => "Penarikan {$settlement->number} belum selesai. Tunggu selesai dulu sebelum mengajukan lagi."]);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00:00', BusinessClock::timezone()));
    pstRequest($this, 120000)->assertSessionHasErrorsIn('withdraw', ['form']);
    $this->get(route('partner.my-settlements.index'))->assertInertia(fn (Assert $page) => $page->where('withdrawable.0.open', $settlement->number)->where('balances.0.in_process', 120000));
    pstRequest($this, 0, $this->mts)->assertSessionHasErrorsIn('withdraw', ['form']);
    $this->post(route('partner.my-settlements.store'), ['organization_id' => 'x', 'expected_total' => 1])->assertNotFound();

    // Hanya penanggung jawab.
    $this->post(route('partner.my-business.employees.store'), ['name' => 'Pegawai A', 'username' => 'pegawai.a'])->assertSessionHasNoErrors();
    $employee = User::query()->where('username', 'pegawai.a')->sole();
    $employee->forceFill(['must_change_password' => false])->save();
    $this->flushSession();
    $this->actingAs($employee);
    pstRequest($this, 120000)->assertForbidden();
    pstAsAdmin($this);
    pstRequest($this, 120000)->assertNotFound();
});

test('kasir memeriksa per santri: yang dicentang diajukan, sisanya kembali ke saldo dengan alasan (MT-U19)', function () {
    pstActivateLedger($this, '2026-12-01');
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    pstAsAdmin($this);
    expect(pstPayables($this)["{$this->smp->name}|Laundry A"])->toMatchArray(['ready' => 0, 'in_process' => 240000, 'payable' => 240000]);

    pstAs($this, 'kasir', $this->smp);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards): bool => collect($cards)->firstWhere('key', 'partner.withdrawals_requested')['value'] === 1));
    $this->get(route('partner.withdrawals.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('partner/withdrawals')->where('settlements.rows.0.number', $settlement->number));
    $this->get(route('partner.settlements.show', ['settlement' => $settlement->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canCheck', true)->where('canCancel', false)->where('backUrl', '/mitra/penarikan')->has('items', 2)->where('bank.number', fn (string $number): bool => ! str_contains($number, '12345')));
    $this->get(route('partner.settlements.index'))->assertForbidden();

    foreach (['', 'abc', str_repeat('x', 201)] as $reason) {
        pstCheck($this, $settlement, ['Dedi'], $reason)->assertSessionHasErrorsIn('check', ['form']);
    }
    expect($settlement->refresh()->status->value)->toBe('DIAJUKAN');

    pstCheck($this, $settlement, ['Dedi'])->assertSessionHasNoErrors();
    expect($settlement->refresh())->status->value->toBe('MENUNGGU')->total->toBe(120000)->item_count->toBe(1)->requested_total->toBe(240000)->requested_count->toBe(2)
        ->and(DB::table('fn_expense_requests')->where('id', $settlement->expense_request_id)->value('amount'))->toBe(120000)
        ->and(json_encode(DB::table('audit_logs')->where('action', 'partner.settlement_checked')->sole()))->not->toContain('cucian');
    pstCheck($this, $settlement)->assertSessionHasErrorsIn('check', ['form']);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards): bool => collect($cards)->firstWhere('key', 'partner.withdrawals_requested') === null));

    pstAsAdmin($this);
    expect(pstPayables($this)["{$this->smp->name}|Laundry A"])->toMatchArray(['ready' => 120000, 'in_process' => 120000, 'payable' => 240000]);
    pstAsManager($this, $this->a, 'pj.a');
    $this->get(route('partner.my-settlements.show', ['settlement' => $settlement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('items', fn ($items): bool => collect($items)->pluck('reject_reason')->all() === [null, 'Tidak ada cucian bulan ini']));
});

test('tidak ada yang lolos: penarikan batal tanpa pengajuan; haknya bisa diajukan lagi; dibatalkan sebelum diperiksa juga', function () {
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    pstAs($this, 'kasir', $this->smp);
    pstCheck($this, $settlement, ['Ahmad', 'Dedi'])->assertSessionHasNoErrors();
    expect($settlement->refresh())->status->value->toBe('DIBATALKAN')->cancel_reason->toBe('Tidak ada hak yang lolos pemeriksaan')
        ->and(DB::table('fn_expense_requests')->count())->toBe(0);

    $second = pstRequested($this, 240000);
    pstAs($this, 'bendahara', $this->smp);
    $cancel = route('partner.settlements.cancel', ['settlement' => $second->id]);
    $this->post($cancel, ['reason' => 'x'])->assertSessionHasErrorsIn('cancel', ['reason']);
    $this->post($cancel, ['reason' => 'Diminta mitranya'])->assertSessionHasNoErrors();
    expect($second->refresh()->status->value)->toBe('DIBATALKAN')
        ->and(DB::table('pt_entitlements')->whereNotNull('settlement_id')->count())->toBe(0);
    pstAs($this, 'kasir', $this->smp);
    pstCheck($this, $second)->assertSessionHasErrorsIn('check', ['form']);
    expect(pstRequested($this, 240000)->status->value)->toBe('DIAJUKAN');
});

test('pemeriksa harus kasir lembaga itu dan bukan orang mitranya sendiri', function () {
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    pstCheck($this, $settlement)->assertNotFound();
    pstAs($this, 'bendahara', $this->smp);
    $this->get(route('partner.settlements.show', ['settlement' => $settlement->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCheck', false));
    pstCheck($this, $settlement)->assertForbidden();
    $this->get(route('partner.withdrawals.index'))->assertForbidden();
    pstAs($this, 'kasir', $this->mts);
    pstCheck($this, $settlement)->assertNotFound();
    $this->get(route('partner.withdrawals.index'))->assertInertia(fn (Assert $page) => $page->where('settlements.total', 0));

    // Penanggung jawab yang kebetulan juga kasir.
    $manager = pstAsManager($this, $this->a, 'pj.a');
    CoreFixtures::assignmentRole(CoreFixtures::assign(Membership::query()->withoutGlobalScope('tenant')->where('person_id', $manager->person_id)->sole(), $this->smp), 'kasir');
    $this->flushSession();
    $this->actingAs($manager);
    pstCheck($this, $settlement)->assertSessionHasErrorsIn('check', ['form']);
    expect($settlement->refresh()->status->value)->toBe('DIAJUKAN');
});

test('penyetuju: Bendahara & Admin Keuangan, bukan Kepala Lembaga, pemeriksa, atau pembayarnya; pengeluaran lain tidak berubah (OD-MT-14, MT-U20)', function () {
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    // Admin Keuangan bisa memeriksa dan menyetujui, tetapi tidak dua-duanya untuk penarikan yang sama.
    pstAs($this, 'admin-keuangan');
    pstCheck($this, $settlement)->assertSessionHasNoErrors();
    $expense = ['expense' => $settlement->refresh()->expense_request_id];
    $approve = fn (): TestResponse => $this->post(route('finance.expenses.approve', $expense), ['approved_amount' => '240000']);
    $approve()->assertSessionHasErrors('form');
    $row = fn (Closure $check): TestResponse => $this->get(route('finance.expenses.index'))->assertInertia(fn (Assert $page) => $page->where('expenses.rows', fn ($rows): bool => $check(collect($rows)->firstWhere('id', $expense['expense']))));
    $pending = fn (): int => (int) (collect($this->get(route('dashboard'))->viewData('page')['props']['cards'])->firstWhere('key', 'finance.expenses_pending')['value'] ?? -1);

    pstAs($this, 'kepala-lembaga', $this->smp);
    $row(fn (array $row): bool => ! $row['can_decide'] && ! array_key_exists('decided_by_id', $row) && ! array_key_exists('source', $row));
    expect($pending())->toBe(0);
    $approve()->assertForbidden();
    $this->post(route('finance.expenses.reject', $expense), ['decision_note' => 'Coba'])->assertForbidden();
    pstAs($this, 'bendahara', $this->mts);
    $approve()->assertNotFound();
    expect($pending())->toBe(-1);

    // Bendahara: hanya penarikan mitra, bukan pengeluaran lain.
    pstAs($this, 'bendahara', $this->smp);
    $this->get(route('finance.expenses.index'))->assertOk();
    $this->post(route('finance.expenses.store'), ['kas' => $this->smp->id, 'category_id' => (string) DB::table('fn_cash_categories')->where('code', 'ATK')->value('id'), 'description' => 'Spidol', 'amount' => '50000']);
    $other = DB::table('fn_expense_requests')->whereNull('source')->value('id');
    expect($other)->not->toBeNull();
    pstAs($this, 'bendahara', $this->smp);
    $this->post(route('finance.expenses.approve', ['expense' => $other]), ['approved_amount' => '50000'])->assertForbidden();
    $row(fn (array $row): bool => $row['can_decide']);
    expect($pending())->toBe(1);
    $approve()->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DISETUJUI');
    $row(fn (array $row): bool => ! $row['can_realize'] && $row['payer_must_differ']);
    pstRealize($this, $settlement, '240000')->assertSessionHasErrors('form');
    pstAs($this, 'bendahara', $this->smp);
    $row(fn (array $row): bool => $row['can_realize'] && ! $row['payer_must_differ']);
    pstRealize($this, $settlement, '240000')->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DIBAYAR');
});

test('alur lengkap: kasir membayar dari sesinya; penyetuju dan kasir dikabari ke halaman yang bisa mereka buka', function () {
    pstTwoPaid($this);
    $bendahara = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendahara, $this->tenant), $this->smp), 'bendahara');
    $kasir = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kasir, $this->tenant), $this->smp), 'kasir');
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $settlement = pstRequested($this, 240000);
    $as = function (User $user): void {
        $this->flushSession();
        $this->actingAs($user);
    };
    $as($kasir);
    pstCheck($this, $settlement)->assertSessionHasNoErrors();
    $settlement->refresh();
    expect(NoticeFixtures::inbox($bendahara, 'finance.expense_'))->toHaveCount(1)->and(NoticeFixtures::inbox($kepala, 'finance.expense_'))->toBe([]);
    $as($bendahara);
    $this->post(route('finance.expenses.approve', ['expense' => $settlement->expense_request_id]), ['approved_amount' => '240000'])->assertSessionHasNoErrors();
    $notices = NoticeFixtures::inbox($kasir, 'finance.expense_');
    expect($notices)->toHaveCount(1)->and($notices[0]->path)->toBe('/keuangan/sesi-kasir');

    $as($kasir);
    $this->post(route('finance.cashier-sessions.store'), ['organization_id' => $this->smp->id, 'opening_amount' => '500.000'])->assertSessionHasNoErrors();
    $session = (string) DB::table('fn_cashier_sessions')->value('id');
    $this->post(route('finance.cashier-sessions.pay', ['session' => $session, 'expense' => $settlement->expense_request_id]), ['amount' => '240000', 'proof' => pstProof()])->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DIBAYAR')
        ->and(DB::table('fn_cash_entries')->where('cashier_session_id', $session)->where('direction', 'KELUAR')->value('amount'))->toBe(240000);
});

test('penarikan ditolak bendahara: kasir dikabari ke rinciannya, haknya kembali ke saldo', function () {
    pstTwoPaid($this);
    $kasir = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kasir, $this->tenant), $this->smp), 'kasir');
    $settlement = pstRequested($this, 240000);
    $this->flushSession();
    $this->actingAs($kasir);
    pstCheck($this, $settlement)->assertSessionHasNoErrors();
    pstAs($this, 'bendahara', $this->smp);
    $this->post(route('finance.expenses.reject', ['expense' => $settlement->refresh()->expense_request_id]), ['decision_note' => 'Kas belum cukup'])->assertSessionHasNoErrors();
    $notices = NoticeFixtures::inbox($kasir, 'finance.expense_');
    expect($settlement->refresh()->status->value)->toBe('DIBATALKAN')->and(DB::table('pt_entitlements')->whereNotNull('settlement_id')->count())->toBe(0)
        ->and($notices[0]->path)->toBe("/mitra/settlement/{$settlement->id}");
    $this->flushSession();
    $this->actingAs($kasir)->get($notices[0]->path)->assertOk();
});

test('penarikan di atas batas berjenjang tetap naik ke Yayasan (PRD-004 §16)', function () {
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    pstAs($this, 'kasir', $this->smp);
    pstCheck($this, $settlement)->assertSessionHasNoErrors();
    pstAsAdmin($this);
    $this->post(route('finance.approval-limit.set'), ['target' => 'yayasan', 'limit' => '100.000'])->assertSessionHasNoErrors();
    $approve = fn (): TestResponse => $this->post(route('finance.expenses.approve', ['expense' => $settlement->refresh()->expense_request_id]), ['approved_amount' => '240000']);
    pstAs($this, 'bendahara', $this->smp);
    $approve()->assertSessionHasNoErrors();
    expect(DB::table('fn_expense_requests')->value('status'))->toBe('MENUNGGU_YAYASAN')->and($settlement->refresh()->status->value)->toBe('MENUNGGU');
    pstAs($this, 'bendahara', $this->smp);
    $approve()->assertSessionHasErrors('form');
    // Pimpinan punya persetujuan pengeluaran tingkat Yayasan, tetapi bukan untuk penarikan mitra.
    pstAs($this, 'pimpinan');
    $approve()->assertForbidden();
    pstAs($this, 'admin-keuangan');
    $approve()->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DISETUJUI');
});

test('database menjaga penarikan: tidak bisa dibayar tanpa pemeriksaan dan pengajuan; satu yang berjalan; rollback ditolak', function () {
    pstTwoPaid($this);
    $settlement = pstRequested($this, 240000);
    $row = (array) DB::table('pt_settlements')->where('id', $settlement->id)->first();
    $try = fn (Closure $action): Closure => fn () => DB::transaction($action);
    expect($try(fn () => DB::table('pt_settlements')->update(['status' => 'DIBAYAR', 'paid_on' => '2026-12-30'])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('pt_settlements')->insert(['id' => (string) Str::uuid7(), 'number' => 'SET-999999-000001'] + $row)))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('pt_settlements')->update(['origin' => 'PESANTREN'])))->toThrow(QueryException::class);
    $migration = require base_path('modules/Partner/Database/Migrations/2027_01_05_600005_add_withdrawals_to_pt_settlements.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});

/** Settlement Rp 120.000 Laundry A di SMP, sudah disetujui; belum dibayar. */
function pstApproved(mixed $test): Settlement
{
    pstBill($test);
    pstPay($test, 'Ahmad', '130.000');
    $settlement = pstSettle($test, $test->a, 120000);
    pstApprove($test, $settlement, '120000')->assertSessionHasNoErrors();

    return $settlement->refresh();
}

function pstAnswer(mixed $test, Settlement $settlement, string $answer, ?string $reason = null): TestResponse
{
    $response = $test->post(route('partner.my-settlements.answer', ['settlement' => $settlement->id]), ['answer' => $answer, 'reason' => $reason]);
    expect($response->status())->toBeLessThan(500);

    return $response;
}

test('bukti bayar wajib untuk penarikan mitra; mitra & petugas bisa mengunduhnya, mitra lain dan pegawai tidak (§7.2 butir 5)', function () {
    $settlement = pstApproved($this);
    $realize = fn (array $extra): TestResponse => $this->post(route('finance.expenses.realize', ['expense' => $settlement->expense_request_id]), ['account_id' => $this->cash, 'entry_date' => '2026-12-30', 'amount' => '120000'] + $extra);
    $realize([])->assertSessionHasErrors('proof');
    $realize(['proof' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('proof');
    expect($settlement->refresh()->status->value)->toBe('DISETUJUI')->and(DB::table('fn_cash_entries')->where('direction', 'KELUAR')->count())->toBe(0);
    $this->get(route('partner.settlements.proof', ['settlement' => $settlement->id]))->assertNotFound();

    $realize(['proof' => pstProof()])->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DIBAYAR');
    $this->get(route('partner.settlements.proof', ['settlement' => $settlement->id]))->assertOk();

    pstAsManager($this, $this->a, 'pj.a');
    // Nama file asli petugas tidak ikut keluar.
    $this->get(route('partner.my-settlements.proof', ['settlement' => $settlement->id]))->assertOk()->assertDownload("Bukti {$settlement->number}.jpg");
    $this->get(route('partner.my-settlements.show', ['settlement' => $settlement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('payment', ['method' => 'TUNAI', 'has_proof' => true])->where('settlement.receipt', null));
    $this->get(route('partner.settlements.proof', ['settlement' => $settlement->id]))->assertNotFound();
    $this->post(route('partner.my-business.employees.store'), ['name' => 'Pegawai A', 'username' => 'pegawai.a'])->assertSessionHasNoErrors();
    $employee = User::query()->where('username', 'pegawai.a')->sole();
    $employee->forceFill(['must_change_password' => false])->save();
    $this->flushSession();
    $this->actingAs($employee);
    $this->get(route('partner.my-settlements.proof', ['settlement' => $settlement->id]))->assertForbidden();
    pstAnswer($this, $settlement, 'DITERIMA')->assertForbidden();

    pstAsManager($this, $this->b, 'pj.b');
    $this->get(route('partner.my-settlements.proof', ['settlement' => $settlement->id]))->assertNotFound();
    pstAnswer($this, $settlement, 'DITERIMA')->assertNotFound();
});

test('kasir tidak bisa membayar penarikan dari laci tanpa bukti', function () {
    $settlement = pstApproved($this);
    pstAs($this, 'kasir', $this->smp);
    $this->post(route('finance.cashier-sessions.store'), ['organization_id' => $this->smp->id, 'opening_amount' => '500.000'])->assertSessionHasNoErrors();
    $session = (string) DB::table('fn_cashier_sessions')->value('id');
    $this->get(route('finance.cashier-sessions.show', ['session' => $session]))->assertInertia(fn (Assert $page) => $page
        ->where('payable.0.proof_required', true)->where('payable.0.source_url', "/mitra/settlement/{$settlement->id}"));
    $pay = fn (array $extra): TestResponse => $this->post(route('finance.cashier-sessions.pay', ['session' => $session, 'expense' => $settlement->expense_request_id]), ['amount' => '120000'] + $extra);
    $pay([])->assertSessionHasErrors('proof');
    $pay(['proof' => pstProof()])->assertSessionHasNoErrors();
    expect($settlement->refresh()->status->value)->toBe('DIBAYAR');
});

test('tanda terima: bisa dicetak sejak disetujui dan sesudah dibayar tunai, tidak sebelum disetujui', function () {
    pstBill($this);
    pstPay($this, 'Ahmad', '130.000');
    $settlement = pstSettle($this, $this->a, 120000);
    $receipt = fn (): TestResponse => $this->get(route('partner.settlements.receipt', ['settlement' => $settlement->id]));
    $receipt()->assertNotFound();
    pstApprove($this, $settlement, '120000')->assertSessionHasNoErrors();
    pstAs($this, 'kasir', $this->smp);
    $receipt()->assertOk()->assertInertia(fn (Assert $page) => $page->component('print/partner-receipt')
        ->where('words', 'seratus dua puluh ribu rupiah')->where('receiver', 'PJ')->where('date', '2026-12-30')->where('kinds.0.count', 1)->has('payer'));
    pstAs($this, 'kasir', $this->mts);
    $receipt()->assertNotFound();
    pstAsAdmin($this);
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    $receipt()->assertOk();

    // Transfer: buktinya bukti transfer, jadi tidak ada tanda terima tunai.
    DB::table('fn_cash_accounts')->where('id', $this->cash)->update(['kind' => 'BANK', 'bank_name' => 'BJB', 'account_number' => '123']);
    $receipt()->assertNotFound();
});

test('mitra mengonfirmasi diterima: tanpa jurnal baru, tidak bisa diubah, dan realisasinya tidak bisa dibatalkan (§7.2 butir 6–8)', function () {
    $settlement = pstApproved($this);
    pstAsManager($this, $this->a, 'pj.a');
    pstAnswer($this, $settlement, 'DITERIMA')->assertSessionHasErrors('form', null, 'receipt');
    pstAsAdmin($this);
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    $entries = DB::table('fn_cash_entries')->count();

    pstAsManager($this, $this->a, 'pj.a');
    $this->post(route('partner.my-settlements.answer', ['settlement' => $settlement->id]), ['answer' => 'ENTAH'])->assertStatus(422);
    pstAnswer($this, $settlement, 'DITERIMA')->assertSessionHasNoErrors();
    expect($settlement->refresh()->receipt_status?->value)->toBe('DITERIMA')->and($settlement->receipt_remind_on)->toBeNull()
        ->and(DB::table('fn_cash_entries')->count())->toBe($entries);
    pstAnswer($this, $settlement, 'BELUM', 'Ternyata kurang')->assertSessionHasErrors('form', null, 'receipt');

    pstAsAdmin($this);
    $this->post(route('finance.expenses.void-realization', ['expense' => $settlement->expense_request_id]), ['reason' => 'Salah bayar'])->assertSessionHasErrors('reason');
    expect($settlement->refresh()->status->value)->toBe('DIBAYAR')
        ->and(DB::table('fn_expense_requests')->where('id', $settlement->expense_request_id)->value('status'))->toBe('DIREALISASI')
        ->and(DB::table('fn_cash_entries')->where('direction', 'KELUAR')->where('status', 'SAH')->count())->toBe(1);
    $this->get(route('finance.expenses.file', ['expense' => $settlement->expense_request_id, 'kind' => 'bukti']))->assertOk();
});

test('mitra melapor belum diterima: bendahara dikabari tanpa alasannya, jurnal tidak berubah; bisa dibayar ulang lalu diterima (MT-U22)', function () {
    $bendahara = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendahara, $this->tenant), $this->smp), 'bendahara');
    $lain = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($lain, $this->tenant), $this->mts), 'bendahara');
    pstActivateLedger($this, '2026-12-01');
    $settlement = pstApproved($this);
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    $before = pstBalances($this);

    pstAsManager($this, $this->a, 'pj.a');
    pstAnswer($this, $settlement, 'BELUM', 'x')->assertSessionHasErrors('reason', null, 'receipt');
    pstAnswer($this, $settlement, 'BELUM', 'Uangnya belum sampai ke saya')->assertSessionHasNoErrors();
    pstAnswer($this, $settlement, 'BELUM', 'Uangnya belum sampai ke saya')->assertSessionHasErrors('form', null, 'receipt');
    $notices = NoticeFixtures::inbox($bendahara, 'partner.receipt_disputed');
    expect($notices)->toHaveCount(1)->and($notices[0]->path)->toBe("/mitra/settlement/{$settlement->id}")
        ->and(json_encode($notices))->not->toContain('belum sampai')
        ->and(NoticeFixtures::inbox($lain, 'partner.receipt_disputed'))->toBe([])
        ->and(DB::table('audit_logs')->where('action', 'partner.settlement_receipt_disputed')->value('changes'))->not->toContain('belum sampai');

    pstAsAdmin($this);
    expect(pstBalances($this))->toBe($before);
    $this->get(route('partner.settlements.show', ['settlement' => $settlement->id]))->assertInertia(fn (Assert $page) => $page
        ->where('settlement.receipt', 'BELUM')->where('settlement.receipt_note', 'Uangnya belum sampai ke saya'));
    // Memang belum dibayar: realisasinya dibatalkan, laporannya selesai, lalu dibayar ulang.
    $this->post(route('finance.expenses.void-realization', ['expense' => $settlement->expense_request_id]), ['reason' => 'Belum diserahkan'])->assertSessionHasNoErrors();
    expect($settlement->refresh()->receipt_status)->toBeNull()->and($settlement->receipt_note)->toBeNull();
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    pstAsManager($this, $this->a, 'pj.a');
    pstAnswer($this, $settlement, 'BELUM', 'Masih belum sampai')->assertSessionHasNoErrors();
    pstAnswer($this, $settlement, 'DITERIMA')->assertSessionHasNoErrors();
    expect($settlement->refresh()->receipt_status?->value)->toBe('DITERIMA')->and($settlement->receipt_note)->toBeNull();
});

test('pengingat konfirmasi: sekali, 3 hari sesudah dibayar; tidak untuk yang sudah menjawab atau pembayaran lama', function () {
    $settlement = pstApproved($this);
    pstRealize($this, $settlement, '120000')->assertSessionHasNoErrors();
    pstAsManager($this, $this->a, 'pj.a');
    $manager = User::query()->where('username', 'pj.a')->sole();
    $reminders = fn (): int => count(NoticeFixtures::inbox($manager, 'partner.receipt_reminder'));
    $this->travelTo(CarbonImmutable::parse('2027-01-01 07:00:00', BusinessClock::timezone()));
    $this->artisan('partner:remind-receipts')->assertSuccessful();
    expect($reminders())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 07:00:00', BusinessClock::timezone()));
    $this->artisan('partner:remind-receipts')->assertSuccessful();
    $this->artisan('partner:remind-receipts')->assertSuccessful();
    // Tidak pernah dianggap diterima otomatis.
    expect($reminders())->toBe(1)->and($settlement->refresh()->receipt_status)->toBeNull()->and($settlement->status->value)->toBe('DIBAYAR');

    // Dibayar sebelum MT-6: tanpa tanggal pengingat, tetapi tetap bisa dikonfirmasi.
    $this->travelTo(CarbonImmutable::parse('2027-03-01 07:00:00', BusinessClock::timezone()));
    $this->artisan('partner:remind-receipts')->assertSuccessful();
    expect($reminders())->toBe(1);
    pstAsManager($this, $this->a, 'pj.a');
    pstAnswer($this, $settlement, 'DITERIMA')->assertSessionHasNoErrors();
});
