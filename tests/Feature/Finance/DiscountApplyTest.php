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
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * FN-7a bulan mulai berlaku & terapkan potongan ke tagihan yang sudah dibuat (PRD-003 §24.2). "Hari ini" Kamis
 * 5 Nov 2026. SMP Unit 3, SPP Rp 150.000/bulan, tagihan Juli 2026 – Juni 2027 untuk Ahmad Fauzi (12 tagihan).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $this->enrollment = fpdEnrollment('Ahmad Fauzi');

    $this->spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly)->id;
    app(ManageFeeRates::class)->set($this->tenant->id, $this->spp, $this->smp->id, $this->year->id, null, '150000', null);
    fpdGenerate($this);
});

function fpdEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

function fpdGenerate(mixed $test): void
{
    $test->post(route('finance.invoices.generate'), [
        'organization_id' => $test->smp->id, 'academic_year_id' => $test->year->id, 'fee_type_id' => $test->spp, 'from' => '2026-07', 'to' => '2027-06',
    ])->assertSessionHasNoErrors();
}

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function fpdInput(mixed $test, array $overrides = []): array
{
    return array_merge([
        'organization_id' => $test->smp->id,
        'academic_year_id' => $test->year->id,
        'enrollment_id' => $test->enrollment,
        'fee_type_id' => $test->spp,
        'kind' => 'PERSEN',
        'value' => '50',
        'reason' => 'Beasiswa prestasi',
    ], $overrides);
}

/**
 * @return array<string, string> "YYYY-MM" → "nominal dibayar status"
 */
function fpdState(string $enrollmentId): array
{
    $state = [];

    foreach (DB::table('fn_invoices')->where('enrollment_id', $enrollmentId)->where('status', '!=', 'BATAL')->orderBy('period')->get(['period', 'amount', 'paid_amount', 'status']) as $row) {
        $state[substr((string) $row->period, 0, 7)] = $row->amount.' '.$row->paid_amount.' '.$row->status;
    }

    return $state;
}

test('beasiswa mulai bulan ke-7: diterapkan ke tagihan Januari–Juni yang sudah dibuat; bulan sebelumnya tetap; tagihan baru ikut bulan mulai', function () {
    // Pratinjau (JSON) tidak menulis apa pun.
    $this->getJson(route('finance.discounts.preview', fpdInput($this, ['starts_month' => '2027-01'])))
        ->assertOk()
        ->assertJsonCount(6, 'plan.changes')
        ->assertJsonPath('plan.changes.0.description', 'SPP — Januari 2027')
        ->assertJsonPath('plan.changes.0.old_amount', 150000)
        ->assertJsonPath('plan.changes.0.new_amount', 75000)
        ->assertJsonPath('plan.difference', -450000)
        ->assertJsonPath('plan.skipped', []);
    expect(DB::table('fn_discounts')->count())->toBe(0);

    $this->post(route('finance.discounts.store'), fpdInput($this, ['starts_month' => '2027-01', 'apply' => '1']))
        ->assertSessionHasNoErrors()->assertRedirect();

    $state = fpdState($this->enrollment);
    expect(DB::table('fn_discounts')->value('starts_on'))->toBe('2027-01-01')
        ->and($state['2026-12'])->toBe('150000 0 TERBUKA')
        ->and($state['2027-01'])->toBe('75000 0 TERBUKA')
        ->and($state['2027-06'])->toBe('75000 0 TERBUKA')
        ->and(DB::table('fn_invoices')->where('period', '2027-01-01')->value('discount_label'))->toBe('50%')
        ->and(json_decode((string) DB::table('audit_logs')->where('action', FinanceAuditAction::DISCOUNT_APPLIED)->sole()->changes, true))
        ->toMatchArray(['disesuaikan' => 6, 'dilewati' => 0, 'selisih' => -450000]);

    $this->get(route('finance.discounts.index', ['lembaga' => $this->smp->id]))->assertInertia(fn (Assert $page) => $page
        ->where('discounts.0.starts_month', '2027-01')
        ->where('discounts.0.monthly', true)
        ->where('months.0.value', '2026-07'));

    // Bulan pertama tahun ajaran = seluruh tahun (disimpan kosong); bulan di luar tahun ajaran ditolak.
    $this->post(route('finance.discounts.store'), fpdInput($this, ['starts_month' => '2027-08']))->assertSessionHasErrors('starts_month');

    // Siswa baru: potongan diatur dulu (mulai Januari, tanpa "terapkan"), lalu tagihan dibuat → hanya Januari–Juni terpotong.
    $this->post(route('academic.students.store'), [
        'name' => 'Citra Lestari', 'gender' => 'P', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $citra = fpdEnrollment('Citra Lestari');
    $this->post(route('finance.discounts.store'), fpdInput($this, ['enrollment_id' => $citra, 'starts_month' => '2027-01', 'value' => '100']))->assertSessionHasNoErrors();
    fpdGenerate($this);

    $citraState = fpdState($citra);
    expect($citraState['2026-12'])->toBe('150000 0 TERBUKA')
        ->and($citraState['2027-01'])->toBe('0 0 LUNAS');
});

test('sudah dicicil: disesuaikan bila nominal baru ≥ yang dibayar, dilewati bila lebih kecil; hapus potongan mengembalikan tarif penuh', function () {
    // Juli & Agustus lunas, September dicicil Rp 100.000.
    foreach (['300000', '100000'] as $amount) {
        $this->post(route('finance.payments.store'), [
            'organization_id' => $this->smp->id, 'enrollment_id' => $this->enrollment, 'amount' => $amount, 'paid_on' => '2026-11-05', 'method' => 'TUNAI',
        ])->assertSessionHasNoErrors();
    }

    // Potongan nominal Rp 50.000 seluruh tahun: Juli & Agustus (dibayar 150.000 > 100.000) dilewati; September pas → Lunas.
    $this->post(route('finance.discounts.store'), fpdInput($this, ['kind' => 'NOMINAL', 'value' => '50.000', 'apply' => '1']))->assertSessionHasNoErrors();

    $state = fpdState($this->enrollment);
    expect($state['2026-07'])->toBe('150000 150000 LUNAS')
        ->and($state['2026-08'])->toBe('150000 150000 LUNAS')
        ->and($state['2026-09'])->toBe('100000 100000 LUNAS')
        ->and($state['2026-10'])->toBe('100000 0 TERBUKA')
        ->and(json_decode((string) DB::table('audit_logs')->where('action', FinanceAuditAction::DISCOUNT_APPLIED)->sole()->changes, true))
        ->toMatchArray(['disesuaikan' => 10, 'dilewati' => 2]);

    // Hapus potongan + kembalikan: September yang tadi lunas kembali Belum lunas dengan sisa Rp 50.000.
    $discount = (string) DB::table('fn_discounts')->value('id');
    $this->getJson(route('finance.discounts.preview', ['discount_id' => $discount]))
        ->assertOk()
        ->assertJsonCount(10, 'plan.changes')
        ->assertJsonPath('plan.difference', 500000);
    $this->delete(route('finance.discounts.destroy', ['discount' => $discount]), ['apply' => '1'])->assertSessionHasNoErrors();

    $state = fpdState($this->enrollment);
    expect(DB::table('fn_discounts')->count())->toBe(0)
        ->and($state['2026-09'])->toBe('150000 100000 TERBUKA')
        ->and($state['2026-10'])->toBe('150000 0 TERBUKA');

    // Tanpa "terapkan": tagihan yang sudah dibuat tidak berubah (perilaku lama).
    $this->post(route('finance.discounts.store'), fpdInput($this, ['value' => '100']))->assertSessionHasNoErrors();
    expect(fpdState($this->enrollment)['2026-10'])->toBe('150000 0 TERBUKA');
});

test('bulan tutup buku dilewati; Kepala Lembaga tidak boleh pratinjau', function () {
    $this->post(route('finance.ledger-period.set'), ['start_date' => '2026-07-01', 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2026-09-30'])->assertSessionHasNoErrors();

    $this->getJson(route('finance.discounts.preview', fpdInput($this)))
        ->assertOk()
        ->assertJsonCount(9, 'plan.changes')
        ->assertJsonCount(3, 'plan.skipped')
        ->assertJsonPath('plan.skipped.0.reason', 'bulan ini sudah tutup buku');

    $this->post(route('finance.discounts.store'), fpdInput($this, ['apply' => '1']))->assertSessionHasNoErrors();
    $state = fpdState($this->enrollment);
    expect($state['2026-09'])->toBe('150000 0 TERBUKA')
        ->and($state['2026-10'])->toBe('75000 0 TERBUKA');

    // Jurnal tagihan Oktober ikut diperbarui.
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $october = (string) DB::table('fn_invoices')->where('period', '2026-10-01')->value('id');
    $journal = DB::table('fn_journals')->where('source', 'TAGIHAN')->where('source_id', $october)->value('id');
    $receivable = (int) DB::table('fn_journal_lines as l')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('l.journal_id', $journal)->where('a.code', '1-1400')->sum('l.debit');
    expect($receivable)->toBe(75000);

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $this->flushSession();
    $this->actingAs($kepala)->getJson(route('finance.discounts.preview', fpdInput($this)))->assertForbidden();
});
