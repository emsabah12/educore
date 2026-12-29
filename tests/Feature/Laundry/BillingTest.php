<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Discount\ManageDiscounts;
use Modules\Finance\Domain\Fee\FeeType;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Tarif & tagihan laundry LD-2 (PRD-014 §6, §8, §12: LD-U1, U3, U6, U11, U12; LD-U2 sebatas hak mitra yang disalin). "Hari ini" 30 Desember 2026.
 * SMP Unit 3: Ahmad, Citra, Dodi. Mitra A & B. Tarif Rp 130.000, fee Rp 10.000 → hak mitra Rp 120.000.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-30 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    foreach (['Ahmad', 'Citra', 'Dodi'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
    }

    $this->a = ldbPartner($this->tenant, 'Laundry A', $this->smp);
    $this->b = ldbPartner($this->tenant, 'Laundry B', $this->smp);
    CoreFixtures::syncAccess();
});

function ldbPartner(Tenant $tenant, string $name, Organization $organization): Partner
{
    $manage = app(ManagePartners::class);
    $partner = $manage->create($tenant->id, PartnerInput::from([
        'name' => $name, 'contact_name' => 'PJ', 'phone' => '081234567890', 'bank_name' => 'BJB', 'account_number' => '123456789', 'account_holder' => 'PJ',
    ]));
    $manage->addUnit($partner, $organization->id, BusinessKind::Laundry);

    return $partner;
}

function ldbEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

function ldbAdd(mixed $test, string $name, Partner $partner, string $start): Participant
{
    $test->post(route('laundry.participants.store'), [
        'organization_id' => $test->smp->id, 'enrollment_id' => ldbEnrollment($name), 'partner_id' => $partner->id, 'start_on' => $start,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', ldbEnrollment($name))->orderByDesc('start_on')->firstOrFail();
}

/** @return array<string, mixed> */
function ldbTariff(mixed $test, mixed $tariff = '130.000', mixed $fee = '10.000'): array
{
    return ['organization_id' => $test->smp->id, 'academic_year_id' => $test->year->id, 'tariff' => $tariff, 'fee' => $fee];
}

function ldbSetTariff(mixed $test, string $tariff = '130.000', string $fee = '10.000'): void
{
    $test->post(route('laundry.tariffs.store'), ldbTariff($test, $tariff, $fee))->assertRedirect()->assertSessionHasNoErrors();
}

/** @return array<string, string> */
function ldbMonths(mixed $test, string $from, string $to): array
{
    return [
        'organization_id' => $test->smp->id, 'academic_year_id' => $test->year->id, 'from' => $from, 'to' => $to,
        'fee_type_id' => (string) DB::table('fn_fee_types')->where('audience', 'LAUNDRY')->value('id'),
    ];
}

function ldbGenerate(mixed $test, string $from, string $to): void
{
    $test->post(route('finance.invoices.generate'), ldbMonths($test, $from, $to))->assertRedirect()->assertSessionHasNoErrors();
}

/**
 * @return list<string> "Nama Y-m status mitra tagihan/hak mitra", urut nama, bulan, lalu yang batal belakangan
 */
function ldbInvoices(): array
{
    return DB::table('fn_invoices as i')->join('ld_invoice_partners as l', 'l.invoice_id', '=', 'i.id')->join('pt_partners as v', 'v.id', '=', 'l.partner_id')
        ->join('ac_enrollments as e', 'e.id', '=', 'i.enrollment_id')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->orderBy('p.name')->orderBy('i.period')->orderByRaw("i.status = 'BATAL'")
        ->get(['p.name', 'i.period', 'i.status', 'v.name as partner', 'i.amount', 'l.partner_amount'])
        ->map(fn ($row): string => $row->name.' '.substr((string) $row->period, 0, 7)." {$row->status} {$row->partner} {$row->amount}/{$row->partner_amount}")->all();
}

function ldbActivateLedger(mixed $test, string $start): void
{
    $test->post(route('finance.ledger-period.set'), ['start_date' => $start, 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    ldbRebuild($test);
}

function ldbRebuild(mixed $test): void
{
    $test->post(route('finance.ledger-rebuild'), ['mulai' => '1'])->assertSessionHasNoErrors();

    for ($i = 0; $i < 20 && DB::table('fn_ledger_settings')->whereNotNull('rebuild_version')->exists(); $i++) {
        $test->post(route('finance.ledger-rebuild'))->assertSessionHasNoErrors();
    }
}

/** @return list<array{0: string, 1: int, 2: int}> */
function ldbJournal(mixed $test, string $source, string $sourceId): array
{
    $test->get(route('finance.journals.index'))->assertOk();

    return DB::table('fn_journal_lines as l')->join('fn_journals as j', 'j.id', '=', 'l.journal_id')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('j.source', $source)->where('j.source_id', $sourceId)->orderBy('l.line_no')->get(['a.code', 'l.debit', 'l.credit'])
        ->map(fn ($line) => [(string) $line->code, (int) $line->debit, (int) $line->credit])->all();
}

test('tarif & fee satu form: hak mitra dihitung, fee tidak melebihi tarif, jenis biaya dibuat sekali, tercatat di audit (LD-U11)', function () {
    foreach ([
        [ldbTariff($this, '130.000', '130.001'), 'fee'], [ldbTariff($this, '130.000', '-1'), 'fee'], [ldbTariff($this, '130.000', ''), 'fee'], [ldbTariff($this, '130.000', '10,5'), 'fee'],
        [ldbTariff($this, 'abc'), 'tariff'], [ldbTariff($this, ''), 'tariff'], [[...ldbTariff($this), 'academic_year_id' => 'x'], 'academic_year_id'],
    ] as [$input, $field]) {
        $this->post(route('laundry.tariffs.store'), $input)->assertSessionHasErrorsIn('tariff', [$field]);
    }

    // Gagal = tidak ada yang tersimpan, termasuk jenis biaya & tarif di Keuangan.
    expect(DB::table('fn_fee_types')->count())->toBe(0)->and(DB::table('ld_fees')->count())->toBe(0);

    ldbSetTariff($this);
    ldbSetTariff($this, '140.000', '0');
    ldbSetTariff($this);
    expect(DB::table('fn_fee_types')->get(['code', 'name', 'kind', 'audience'])->map(fn ($row) => (array) $row)->all())->toBe([['code' => 'LAUNDRY', 'name' => 'Laundry', 'kind' => 'BULANAN', 'audience' => 'LAUNDRY']])
        ->and(DB::table('ld_fees')->pluck('amount')->all())->toBe([10000])
        ->and(DB::table('audit_logs')->where('action', 'laundry.fee_set')->count())->toBe(3);
    $this->get(route('laundry.tariffs.index', ['lembaga' => $this->smp->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('laundry/tariffs')
        ->where('rows', fn ($rows): bool => collect($rows)->firstWhere('year_id', $this->year->id)['partner_amount'] === 120000));
});

test('kode LAUNDRY sudah dipakai jenis biaya biasa: dipakai kode bebas berikutnya, tarif lama tidak tersentuh', function () {
    $this->post(route('finance.fee-types.store'), ['code' => 'LAUNDRY', 'name' => 'Laundry lama', 'kind' => 'BULANAN'])->assertSessionHasNoErrors();
    ldbSetTariff($this);
    expect(DB::table('fn_fee_types')->where('audience', 'LAUNDRY')->value('code'))->toBe('LAUNDRY-2')
        ->and(DB::table('fn_fee_types')->where('code', 'LAUNDRY')->value('audience'))->toBeNull();
});

test('tarif laundry tidak bisa diubah dari Pengaturan keuangan atau dipakai tunggakan awal', function () {
    ldbSetTariff($this);
    $type = FeeType::query()->where('audience', 'LAUNDRY')->sole();
    $rate = (string) DB::table('fn_fee_rates')->value('id');
    $input = ['organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'amount' => '200000'];

    $this->post(route('finance.fee-rates.set', ['type' => $type->id]), $input);
    $this->post(route('finance.fee-rates.set', ['type' => $type->id]), [...$input, 'grade' => '7']);
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $type->id]), [...$input, 'entry_year' => '2026', 'cohort' => '2026']);
    $this->delete(route('finance.fee-rates.remove', ['rate' => $rate]));
    expect(DB::table('fn_fee_rates')->pluck('amount')->all())->toBe([130000])->and(DB::table('fn_fee_cohort_rates')->count())->toBe(0);

    $this->post(route('finance.opening-invoices.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => ldbEnrollment('Ahmad'), 'fee_type_id' => $type->id, 'amount' => '100000', 'due_date' => '2026-06-30', 'description' => 'Tunggakan laundry',
    ]);
    expect(DB::table('fn_invoices')->count())->toBe(0);
    $this->get(route('finance.settings.index', ['lembaga' => $this->smp->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('types.0.audience.label', 'peserta laundry'));
});

test('tagihan hanya untuk peserta minimal satu hari di bulan itu; mitra & hak mitra direkam; diulang tidak ganda; tarif baru hanya untuk sesudahnya (LD-U1, U2, U6)', function () {
    ldbSetTariff($this);
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbAdd($this, 'Citra', $this->b, '2027-01-31');

    $this->getJson(route('finance.invoices.preview', ldbMonths($this, '2026-12', '2027-01')))->assertOk()
        ->assertJsonPath('summary.created', 3)->assertJsonPath('summary.not_participant', 3)->assertJsonPath('summary.audience', 'peserta laundry')->assertJsonPath('summary.total', 390000);
    expect(DB::table('fn_invoices')->count())->toBe(0);

    ldbGenerate($this, '2026-12', '2027-01');
    ldbGenerate($this, '2026-12', '2027-01');
    expect(ldbInvoices())->toBe([
        'Ahmad 2026-12 TERBUKA Laundry A 130000/120000',
        'Ahmad 2027-01 TERBUKA Laundry A 130000/120000',
        'Citra 2027-01 TERBUKA Laundry B 130000/120000',
    ])->and(DB::table('fn_invoices')->pluck('partner_amount')->unique()->all())->toBe([120000]);

    // Tarif & fee baru hanya untuk tagihan sesudahnya.
    ldbSetTariff($this, '150.000', '20.000');
    ldbGenerate($this, '2027-01', '2027-02');
    expect(ldbInvoices())->toContain('Ahmad 2027-01 TERBUKA Laundry A 130000/120000', 'Ahmad 2027-02 TERBUKA Laundry A 150000/130000');
});

test('jenis biaya lain tidak terpengaruh: SPP tetap untuk semua santri, tanpa hak mitra (LD-U12)', function () {
    ldbSetTariff($this);
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    $this->post(route('finance.fee-types.store'), ['code' => 'SPP', 'name' => 'SPP', 'kind' => 'BULANAN'])->assertSessionHasNoErrors();
    $spp = (string) DB::table('fn_fee_types')->where('code', 'SPP')->value('id');
    $this->post(route('finance.fee-rates.set', ['type' => $spp]), ['organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'amount' => '150000'])->assertSessionHasNoErrors();
    $this->post(route('finance.invoices.generate'), [...ldbMonths($this, '2026-12', '2026-12'), 'fee_type_id' => $spp])->assertSessionHasNoErrors();
    expect(DB::table('fn_invoices')->get(['amount', 'partner_amount'])->map(fn ($row) => [(int) $row->amount, (int) $row->partner_amount])->all())->toBe([[150000, 0], [150000, 0], [150000, 0]])
        ->and(DB::table('ld_invoice_partners')->count())->toBe(0);
});

test('ganti mitra: bulan yang terpengaruh pindah ke mitra baru tanpa mengubah nominal (LD-U3)', function () {
    ldbSetTariff($this);
    $row = ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbGenerate($this, '2026-12', '2027-02');
    ldbSetTariff($this, '150.000', '20.000');
    $this->post(route('laundry.participants.switch', ['participant' => $row->id]), ['partner_id' => $this->b->id, 'effective_on' => '2027-01-20'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ldbInvoices())->toBe([
        'Ahmad 2026-12 TERBUKA Laundry A 130000/120000',
        'Ahmad 2027-01 TERBUKA Laundry B 130000/120000',
        'Ahmad 2027-02 TERBUKA Laundry B 130000/120000',
    ]);
});

test('berhenti: tagihan bulan sesudahnya batal otomatis, yang sudah dibayar tetap; ikut lagi bisa ditagih ulang', function () {
    ldbSetTariff($this);
    $row = ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbGenerate($this, '2026-12', '2027-03');
    // Rp 270.000: Desember & Januari lunas, Februari dibayar sebagian.
    $this->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $row->enrollment_id, 'amount' => '270.000', 'paid_on' => '2026-12-30', 'method' => 'TUNAI',
    ])->assertSessionHasNoErrors();
    $this->post(route('laundry.participants.stop', ['participant' => $row->id]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertRedirect()->assertSessionHasNoErrors();

    $status = fn (): array => DB::table('fn_invoices')->orderBy('period')->orderBy('created_at')->get()->map(fn ($invoice) => substr((string) $invoice->period, 0, 7)." {$invoice->status}")->all();
    expect($status())->toHaveCount(4)->and($status()[3])->toBe('2027-03 BATAL')
        ->and(DB::table('fn_invoices')->where('status', 'BATAL')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'finance.invoices_voided_on_audience_exit')->count())->toBe(1);

    ldbAdd($this, 'Ahmad', $this->b, '2027-01-01');
    ldbGenerate($this, '2026-12', '2027-03');
    expect(DB::table('fn_invoices')->where('status', '!=', 'BATAL')->count())->toBe(4)
        ->and(ldbInvoices())->toContain('Ahmad 2027-03 TERBUKA Laundry B 130000/120000', 'Ahmad 2027-03 BATAL Laundry A 130000/120000')
        ->and(ldbInvoices()[1])->toContain('Laundry B');
});

test('pendaftaran ditutup: tagihan laundry bulan sesudahnya ikut batal', function () {
    ldbSetTariff($this);
    $row = ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbGenerate($this, '2026-12', '2027-02');
    $this->post(route('academic.enrollments.close', ['student' => DB::table('ac_enrollments')->where('id', $row->enrollment_id)->value('student_id'), 'enrollment' => $row->enrollment_id]), ['end_date' => '2026-12-29', 'end_reason' => 'PINDAH'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('fn_invoices')->orderBy('period')->pluck('status')->all())->toBe(['TERBUKA', 'BATAL', 'BATAL']);
});

test('jurnal: piutang penuh, utang mitra & fee; potongan ditanggung pesantren; batal membalik semuanya; susun ulang sama', function () {
    ldbSetTariff($this);
    $type = FeeType::query()->where('audience', 'LAUNDRY')->sole();
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbAdd($this, 'Citra', $this->a, '2026-12-01');
    app(ManageDiscounts::class)->set($this->tenant->id, $this->smp->id, ldbEnrollment('Citra'), $type->id, $this->year->id, ManageDiscounts::KIND_PERCENT, '50', 'Keringanan', null);
    ldbGenerate($this, '2026-12', '2027-01');
    ldbActivateLedger($this, '2027-01-01');
    // Sesudah tarif berubah pun jurnal tagihan lama tetap memakai hak mitra saat terbit.
    ldbSetTariff($this, '150.000', '50.000');
    ldbRebuild($this);

    $invoice = fn (string $name): string => (string) DB::table('fn_invoices')->where('enrollment_id', ldbEnrollment($name))->where('period', '2027-01-01')->value('id');
    expect(ldbJournal($this, 'TAGIHAN', $invoice('Ahmad')))->toBe([['1-1400', 130000, 0], ['2-1200', 0, 120000], ['4-1800', 0, 10000]])
        ->and(ldbJournal($this, 'TAGIHAN', $invoice('Citra')))->toBe([['1-1400', 65000, 0], ['4-1900', 65000, 0], ['2-1200', 0, 120000], ['4-1800', 0, 10000]])
        // Desember terbit sebelum tanggal mulai → saldo awal: piutang 195.000, utang mitra 240.000.
        ->and(ldbJournal($this, 'SALDO_AWAL', $this->smp->id))->toContain(['1-1400', 195000, 0], ['2-1200', 0, 240000]);

    $this->post(route('finance.invoices.void', ['invoice' => $invoice('Ahmad')]), ['reason' => 'Tidak pernah dibayar'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('finance.journals.index'))->assertOk();
    $net = DB::table('fn_journal_lines as l')->join('fn_journals as j', 'j.id', '=', 'l.journal_id')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('j.source', '!=', 'SALDO_AWAL')->where('j.status', 'SAH')->groupBy('a.code')->orderBy('a.code')->selectRaw('a.code, sum(l.debit - l.credit) as net')->pluck('net', 'code')->map(fn ($value) => (int) $value)->all();
    expect($net)->toBe(['1-1400' => 65000, '2-1200' => -120000, '4-1800' => -10000, '4-1900' => 65000]);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

test('fee Rp 0 dan fee = tarif tidak membuat baris jurnal kosong', function () {
    ldbSetTariff($this, '130.000', '0');
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbActivateLedger($this, '2026-12-01');
    ldbGenerate($this, '2026-12', '2026-12');
    ldbSetTariff($this, '130.000', '130.000');
    ldbGenerate($this, '2027-01', '2027-01');
    $invoice = fn (string $period): string => (string) DB::table('fn_invoices')->where('period', $period)->value('id');
    expect(ldbJournal($this, 'TAGIHAN', $invoice('2026-12-01')))->toBe([['1-1400', 130000, 0], ['2-1200', 0, 130000]])
        ->and(ldbJournal($this, 'TAGIHAN', $invoice('2027-01-01')))->toBe([['1-1400', 130000, 0], ['4-1800', 0, 130000]]);
});

test('hak akses tarif: pengurus laundry & bendahara 403; admin keuangan boleh; fee tidak terlihat di halaman tagihan', function () {
    ldbSetTariff($this);
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbGenerate($this, '2026-12', '2026-12');
    $this->get(route('finance.invoices.index', ['lembaga' => $this->smp->id]))->assertOk()->assertDontSee('partner_amount')->assertDontSee('120000');

    foreach ([LaundryAccess::ROLE_PENGURUS_LAUNDRY => 403, 'bendahara' => 403, 'admin-keuangan' => 200] as $role => $status) {
        $user = User::factory()->create();
        $member = CoreFixtures::member($user, $this->tenant);
        $role === 'admin-keuangan' ? CoreFixtures::tenantRole($member, $role) : CoreFixtures::assignmentRole(CoreFixtures::assign($member, $this->smp), $role);
        $this->flushSession();
        $this->actingAs($user);
        $this->get(route('laundry.tariffs.index'))->assertStatus($status);
        $this->post(route('laundry.tariffs.store'), ldbTariff($this))->assertStatus($status === 200 ? 302 : 403);
    }
});

test('database menjaga hak mitra = tarif − fee dan satu jenis biaya per sasaran', function () {
    ldbSetTariff($this);
    ldbAdd($this, 'Ahmad', $this->a, '2026-12-01');
    ldbGenerate($this, '2026-12', '2026-12');
    $try = fn (Closure $action): Closure => fn () => DB::transaction($action);
    expect($try(fn () => DB::table('ld_invoice_partners')->update(['partner_amount' => 125000])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('fn_invoices')->update(['partner_amount' => 130001])))->toThrow(QueryException::class)
        ->and($try(fn () => DB::table('fn_fee_types')->update(['dormitory_only' => true])))->toThrow(QueryException::class);
});

test('migrasi menambah dua akun ke COA lama; kode yang sudah dipakai dilewati ke kode bebas', function () {
    ldbActivateLedger($this, '2026-12-01');
    DB::table('fn_ledger_accounts')->where('system_key', 'PARTNER_PAYABLE')->delete();
    DB::table('fn_ledger_accounts')->where('system_key', 'LAUNDRY_FEE_REVENUE')->update(['system_key' => null, 'name' => 'Akun buatan sendiri']);
    $migration = require base_path('modules/Finance/Database/Migrations/2026_12_31_300033_add_audience_fees_to_finance.php');
    $migration->down();
    $migration->up();
    expect(DB::table('fn_ledger_accounts')->whereIn('system_key', ['PARTNER_PAYABLE', 'LAUNDRY_FEE_REVENUE'])->orderBy('code')->pluck('name', 'code')->all())
        ->toBe(['2-1200' => 'Utang mitra', '4-1801' => 'Pendapatan fee laundry'])
        ->and(DB::table('fn_ledger_accounts')->whereNull('parent_id')->where('is_header', false)->count())->toBe(0);
});
