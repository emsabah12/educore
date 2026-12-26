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
use Modules\Finance\Application\Invoice\GenerateMonthlyInvoices;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * FN-10a tarif per angkatan (PRD-003 §25.3, OD-FN-27). "Hari ini" 5 Nov 2026; tahun ajaran 2026/2027 mulai 1 Juli.
 * Tagihan Syahriah di lembaga Pondok Pesantren (PONPES); sekolah formal = SMP/SMK Unit 3, nonformal = MDA Unit 3.
 *   Ahmad  pondok 2023, SMP 2023                       → angkatan 2023 (Rp 950.000)
 *   Budi   pondok 2026, SMP 2026 (pindahan kelas 8)     → angkatan 2026 (Rp 1.100.000), bukan tarif kelasnya
 *   Citra  pondok 2023, SMP 2023 lulus, SMK 2026        → angkatan 2026 (sekolah formal baru)
 *   Dedi   pondok 2025, hanya MDA 2024 (nonformal)      → angkatan 2025 — belum bertarif, dilewati
 *   Eka    pondok 2024, angkatan manual 2023            → Rp 950.000
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ponpes = CoreFixtures::node($this->tenant, 'PONPES');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    $this->mda = CoreFixtures::node($this->tenant, 'U3-MDA');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->enrollments = [];

    foreach ([
        'Ahmad' => ['2023-08-01', [['U3-SMP', '2023-08-01']]],
        'Budi' => ['2026-08-01', [['U3-SMP', '2026-08-01']]],
        'Citra' => ['2023-08-01', [['U3-SMP', '2023-08-01'], ['U3-SMK', '2026-08-01']]],
        'Dedi' => ['2025-08-01', [['U3-MDA', '2024-08-01']]],
        'Eka' => ['2024-08-01', []],
    ] as $name => [$since, $schools]) {
        $this->post(route('academic.students.store'), [
            'name' => "{$name} Santri", 'gender' => 'L', 'organization_id' => $this->ponpes->id, 'start_date' => $since, 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $studentId = fcaStudent($name);

        foreach ($schools as [$code, $start]) {
            $this->post(route('academic.enrollments.store', ['student' => $studentId]), [
                'organization_id' => CoreFixtures::node($this->tenant, $code)->id, 'start_date' => $start, 'entry_type' => 'BARU',
            ])->assertSessionHasNoErrors();
        }

        $this->enrollments[$name] = fcaEnrollment($studentId, $this->ponpes->id);
    }

    // Citra lulus SMP Juni 2026 lalu masuk SMK.
    $citraSmp = fcaEnrollment(fcaStudent('Citra'), $this->smp->id);
    $this->post(route('academic.enrollments.close', ['student' => fcaStudent('Citra'), 'enrollment' => $citraSmp]), ['end_date' => '2026-06-20', 'end_reason' => 'LULUS'])
        ->assertSessionHasNoErrors();

    $this->syahriah = app(ManageFeeTypes::class)->create($this->tenant->id, 'SYAH', 'Syahriah', FeeKind::Monthly)->id;
    // Tarif biasa tetap ada, tetapi tidak dipakai begitu jenis biaya punya tarif angkatan di lembaga ini.
    app(ManageFeeRates::class)->set($this->tenant->id, $this->syahriah, $this->ponpes->id, $this->year->id, null, '500000', null);
});

function fcaStudent(string $firstName): string
{
    return (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', "{$firstName} Santri")->value('s.id');
}

function fcaEnrollment(string $studentId, string $organizationId): string
{
    return (string) DB::table('ac_enrollments')->where('student_id', $studentId)->where('organization_id', $organizationId)->value('id');
}

/**
 * @return array<string, mixed>
 */
function fcaRate(mixed $test, int|string $cohort, string $amount): array
{
    return ['organization_id' => $test->ponpes->id, 'cohort' => $cohort, 'amount' => $amount];
}

test('tarif angkatan: angkatan dihitung dari masuk pondok & sekolah formal, angkatan manual, tanpa tarif dilewati', function () {
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 2023, '950.000'))->assertSessionHasNoErrors();
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 2026, '1.100.000'))->assertSessionHasNoErrors();
    $this->post(route('finance.cohort-overrides.store'), [
        'organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Eka'], 'cohort' => 2023, 'reason' => 'Kesepakatan saat masuk',
    ])->assertSessionHasNoErrors();

    $input = [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-10', 'to' => '2026-10',
    ];
    $plan = app(GenerateMonthlyInvoices::class)->plan($this->tenant->id, $this->ponpes->id, $this->year->id, $this->syahriah, '2026-10', '2026-10');

    expect($plan['missing_count'])->toBe(1)
        ->and($plan['missing'][0])->toBe(['name' => 'Dedi Santri', 'class' => 'angkatan 2025/2026 belum bertarif']);

    $this->post(route('finance.invoices.generate'), $input)->assertSessionHasNoErrors();

    $amounts = DB::table('fn_invoices')->where('fee_type_id', $this->syahriah)->pluck('amount', 'enrollment_id')->map(fn ($amount): int => (int) $amount)->all();
    $cohorts = DB::table('fn_invoices')->where('fee_type_id', $this->syahriah)->pluck('cohort', 'enrollment_id')->map(fn ($cohort): int => (int) $cohort)->all();

    expect($amounts)->toBe([
        $this->enrollments['Ahmad'] => 950000,
        $this->enrollments['Budi'] => 1100000,
        $this->enrollments['Citra'] => 1100000,
        $this->enrollments['Eka'] => 950000,
    ])
        ->and($cohorts[$this->enrollments['Ahmad']])->toBe(2023)
        ->and($cohorts[$this->enrollments['Citra']])->toBe(2026)
        ->and($cohorts[$this->enrollments['Eka']])->toBe(2023);

    // Daftar tagihan & Kasir menampilkan angkatan; Kasir menyebut asalnya (manual) dan alasannya bagi pengelola.
    $this->get(route('finance.invoices.index', ['lembaga' => $this->ponpes->id, 'q' => 'ahmad']))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.rows.0.cohort', '2023/2024 · U3-SMP'));
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id, 'siswa' => $this->enrollments['Eka']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cohort.label', '2023/2024')
            ->where('cohort.manual', true)
            ->where('cohort.reason', 'Kesepakatan saat masuk')
            ->where('cohort.canManage', true));
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id, 'siswa' => $this->enrollments['Citra']]))
        ->assertInertia(fn (Assert $page) => $page->where('cohort.label', '2026/2027 · U3-SMK')->where('cohort.manual', false));

    // Kembali otomatis: tagihan yang sudah terbit tidak berubah.
    $this->delete(route('finance.cohort-overrides.destroy'), ['organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Eka']])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id, 'siswa' => $this->enrollments['Eka']]))
        ->assertInertia(fn (Assert $page) => $page->where('cohort.label', '2024/2025')->where('cohort.manual', false));

    expect(DB::table('fn_invoices')->where('enrollment_id', $this->enrollments['Eka'])->value('amount'))->toBe(950000)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::COHORT_OVERRIDE_SET)->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::COHORT_OVERRIDE_REMOVED)->count())->toBe(1)
        ->and(json_encode(DB::table('audit_logs')->where('action', FinanceAuditAction::COHORT_OVERRIDE_SET)->value('changes')))->not->toContain('Kesepakatan');

    // Lembaga tanpa tarif angkatan: Kasir tidak menampilkan angkatan.
    $this->get(route('finance.cashier.index', ['lembaga' => $this->smp->id, 'siswa' => fcaEnrollment(fcaStudent('Ahmad'), $this->smp->id)]))
        ->assertInertia(fn (Assert $page) => $page->where('cohort', null));
});

test('pengaturan tarif angkatan: tampil, ubah, hapus, aturan isian; angkatan manual: isian & hak akses', function () {
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 2023, '950000'))->assertSessionHasNoErrors();
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 2023, '975000'))->assertSessionHasNoErrors();
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 1999, '950000'))->assertSessionHasErrors('cohort');
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), fcaRate($this, 2023, '0'))->assertSessionHasErrors('amount');
    $this->post(route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]), ['organization_id' => $this->ponpes->id, 'amount' => '1'])->assertSessionHasErrors('cohort');

    $rateId = (string) DB::table('fn_fee_cohort_rates')->value('id');

    $this->get(route('finance.settings.index', ['lembaga' => $this->ponpes->id, 'tahun' => $this->year->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rates.0.cohorts.0.label', '2023/2024')
            ->where('rates.0.cohorts.0.amount', 975000)
            ->where('cohortOptions.0.value', '2027')
            ->where('cohortOptions.1.label', '2026/2027'));

    expect(DB::table('audit_logs')->where('action', FinanceAuditAction::FEE_COHORT_RATE_SET)->count())->toBe(2);

    $this->delete(route('finance.fee-cohort-rates.remove', ['rate' => $rateId]))->assertSessionHasNoErrors();
    expect(DB::table('fn_fee_cohort_rates')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::FEE_COHORT_RATE_REMOVED)->count())->toBe(1);

    // Tanpa tarif angkatan lagi: tagihan kembali memakai tarif biasa.
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-10', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();
    expect(DB::table('fn_invoices')->where('fee_type_id', $this->syahriah)->distinct()->pluck('amount')->all())->toBe([500000])
        ->and(DB::table('fn_invoices')->whereNotNull('cohort')->count())->toBe(0);

    // Angkatan manual: alasan wajib, siswa harus di lembaga itu; Kepala Lembaga 403, lembaga di luar cakupan 404.
    $override = ['organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Budi'], 'cohort' => 2025, 'reason' => ''];
    $this->post(route('finance.cohort-overrides.store'), $override)->assertSessionHasErrors('reason');
    $this->post(route('finance.cohort-overrides.store'), ['enrollment_id' => fcaEnrollment(fcaStudent('Budi'), $this->smp->id), 'reason' => 'X'] + $override)
        ->assertSessionHasErrors('form');
    $this->delete(route('finance.cohort-overrides.destroy'), ['organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Budi']])
        ->assertSessionHasErrors('form');

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->ponpes), 'kepala-lembaga');
    $kepalaSmp = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepalaSmp, $this->tenant), $this->smp), 'kepala-lembaga');

    $this->flushSession();
    $this->actingAs($kepala)->post(route('finance.cohort-overrides.store'), ['reason' => 'X'] + $override)->assertForbidden();
    $this->flushSession();
    $this->actingAs($kepalaSmp)->post(route('finance.cohort-overrides.store'), ['reason' => 'X'] + $override)->assertNotFound();

    expect(DB::table('fn_cohort_overrides')->count())->toBe(0);
});

test('FN-11 tarif angkatan per sekolah: tarif sekolah didahulukan, lalu semua sekolah; tanpa keduanya dilewati dengan nama sekolah', function () {
    $set = fn (int $cohort, string $amount, ?string $school = null) => $this->post(
        route('finance.fee-cohort-rates.set', ['type' => $this->syahriah]),
        fcaRate($this, $cohort, $amount) + ['school_organization_id' => $school ?? ''],
    );

    $set(2023, '950000')->assertSessionHasNoErrors();
    $set(2024, '900000')->assertSessionHasNoErrors();
    $set(2026, '1100000')->assertSessionHasNoErrors();
    $set(2026, '1300000', $this->smk->id)->assertSessionHasNoErrors();
    // FN11-6: sekolah nonformal / bukan uuid ditolak; simpan ulang = ubah nominal (tidak dobel).
    $set(2026, '1300000', $this->mda->id)->assertSessionHasErrors('school_organization_id');
    $set(2026, '1300000', 'bukan-uuid')->assertSessionHasErrors('school_organization_id');
    $set(2026, '1350000', $this->smk->id)->assertSessionHasNoErrors();
    expect(DB::table('fn_fee_cohort_rates')->count())->toBe(4)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::FEE_COHORT_RATE_SET)->orderByDesc('id')->value('changes'))->toContain('U3-SMK');

    // Pengaturan: baris semua sekolah dulu, lalu per sekolah; pilihan sekolah hanya lembaga formal.
    $this->get(route('finance.settings.index', ['lembaga' => $this->ponpes->id, 'tahun' => $this->year->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rates.0.cohorts.0.school', null)
            ->where('rates.0.cohorts.1.school_id', $this->smk->id)
            ->where('rates.0.cohorts.1.amount', 1350000)
            ->where('schoolOptions', fn ($options) => collect($options)->pluck('value')->contains($this->smp->id) && ! collect($options)->pluck('value')->contains($this->mda->id)));

    // FN11-5: angkatan manual Citra 2023 → sekolah tetap otomatis (SMK); SMK 2023 tanpa tarif → semua sekolah.
    $this->post(route('finance.cohort-overrides.store'), [
        'organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Citra'], 'cohort' => 2023, 'reason' => 'Kesepakatan',
    ])->assertSessionHasNoErrors();
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id, 'siswa' => $this->enrollments['Citra']]))
        ->assertInertia(fn (Assert $page) => $page->where('cohort.label', '2023/2024 · U3-SMK')->where('cohort.manual', true));
    $this->delete(route('finance.cohort-overrides.destroy'), ['organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Citra']])->assertSessionHasNoErrors();

    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-10', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();

    $rows = DB::table('fn_invoices')->where('fee_type_id', $this->syahriah)->get(['enrollment_id', 'amount', 'cohort_school_organization_id'])->keyBy('enrollment_id');

    // FN11-1: SMK 2026 bertarif sekolah; SMP 2026 jatuh ke semua sekolah; FN11-3: tanpa sekolah formal → semua sekolah.
    expect((int) $rows[$this->enrollments['Citra']]->amount)->toBe(1350000)
        ->and($rows[$this->enrollments['Citra']]->cohort_school_organization_id)->toBe($this->smk->id)
        ->and((int) $rows[$this->enrollments['Budi']]->amount)->toBe(1100000)
        ->and($rows[$this->enrollments['Budi']]->cohort_school_organization_id)->toBe($this->smp->id)
        ->and((int) $rows[$this->enrollments['Eka']]->amount)->toBe(900000)
        ->and($rows[$this->enrollments['Eka']]->cohort_school_organization_id)->toBeNull()
        ->and((int) $rows[$this->enrollments['Ahmad']]->amount)->toBe(950000);

    $this->get(route('finance.invoices.index', ['lembaga' => $this->ponpes->id, 'q' => 'citra']))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.rows.0.cohort', '2026/2027 · U3-SMK'));
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id, 'siswa' => $this->enrollments['Citra']]))
        ->assertInertia(fn (Assert $page) => $page->where('student.invoices.0.cohort', '2026/2027 · U3-SMK'));

    // FN11-2: tanpa tarif semua sekolah 2026, santri SMP 2026 dilewati dan sekolahnya disebut.
    DB::table('fn_fee_cohort_rates')->where('cohort', 2026)->whereNull('school_organization_id')->delete();
    $plan = app(GenerateMonthlyInvoices::class)->plan($this->tenant->id, $this->ponpes->id, $this->year->id, $this->syahriah, '2026-11', '2026-11');
    expect(collect($plan['missing'])->firstWhere('name', 'Budi Santri')['class'])->toBe('angkatan 2026/2027 · U3-SMP belum bertarif')
        ->and(collect($plan['missing'])->firstWhere('name', 'Dedi Santri')['class'])->toBe('angkatan 2025/2026 belum bertarif');
});
