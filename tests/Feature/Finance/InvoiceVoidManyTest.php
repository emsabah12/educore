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
 * FN-7b batal tagihan massal (PRD-003 §24.3). "Hari ini" Kamis 5 Nov 2026. SMP Unit 3, SPP Rp 150.000/bulan,
 * tagihan Juli–Oktober 2026 untuk Ahmad, Budi, Citra (12 tagihan).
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

    foreach (['Ahmad Fauzi', 'Budi Santoso', 'Citra Lestari'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
    }

    $spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly)->id;
    app(ManageFeeRates::class)->set($this->tenant->id, $spp, $this->smp->id, $this->year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $spp, 'from' => '2026-07', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();
});

/**
 * Id tagihan siswa (nama depan) untuk bulan YYYY-MM.
 */
function fvmInvoice(string $firstName, string $month): string
{
    return (string) DB::table('fn_invoices as i')
        ->join('ac_enrollments as e', 'e.id', '=', 'i.enrollment_id')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', 'like', $firstName.' %')->where('i.period', $month.'-01')->value('i.id');
}

/**
 * @param  list<string>  $ids
 * @return array<string, mixed>
 */
function fvmInput(mixed $test, array $ids, string $reason = 'Salah dibuat'): array
{
    return ['organization_id' => $test->smp->id, 'invoice_ids' => $ids, 'reason' => $reason];
}

test('batal massal: satu alasan, yang sudah berubah dilewati, audit per tagihan; isian salah ditolak', function () {
    $paid = fvmInvoice('Ahmad', '2026-07');
    DB::table('fn_invoices')->where('id', $paid)->update(['paid_amount' => 10000]);
    $alreadyVoid = fvmInvoice('Budi', '2026-08');
    $this->post(route('finance.invoices.void', ['invoice' => $alreadyVoid]), ['reason' => 'Satuan'])->assertSessionHasNoErrors();

    // Daftar menandai tagihan yang bisa dicentang.
    $this->get(route('finance.invoices.index', ['lembaga' => $this->smp->id, 'q' => 'ahmad', 'bulan' => '2026-07']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoices.rows.0.voidable', false));
    $this->get(route('finance.invoices.index', ['lembaga' => $this->smp->id, 'bulan' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.rows.0.voidable', true)->where('invoices.rows.2.voidable', true));

    $october = [fvmInvoice('Ahmad', '2026-10'), fvmInvoice('Budi', '2026-10'), fvmInvoice('Citra', '2026-10')];

    $this->post(route('finance.invoices.void-many'), fvmInput($this, $october, ''))->assertSessionHasErrors('reason');
    $this->post(route('finance.invoices.void-many'), fvmInput($this, []))->assertSessionHasErrors('invoice_ids');
    $this->post(route('finance.invoices.void-many'), fvmInput($this, array_fill(0, 51, $october[0])))->assertSessionHasErrors('invoice_ids');
    $this->post(route('finance.invoices.void-many'), fvmInput($this, [$paid, $alreadyVoid]))
        ->assertSessionHasErrors(['form' => 'Tidak ada tagihan terpilih yang masih bisa dibatalkan (sudah dibatalkan, sudah ada pembayaran, atau bulannya sudah tutup buku). Muat ulang halaman.']);

    $this->post(route('finance.invoices.void-many'), fvmInput($this, [...$october, $paid, $alreadyVoid]))->assertSessionHasNoErrors();

    expect(DB::table('fn_invoices')->whereIn('id', $october)->where('status', 'BATAL')->where('void_reason', 'Salah dibuat')->count())->toBe(3)
        ->and(DB::table('fn_invoices')->where('id', $paid)->value('status'))->toBe('TERBUKA')
        ->and(DB::table('fn_invoices')->where('id', $alreadyVoid)->value('void_reason'))->toBe('Satuan')
        ->and(DB::table('fn_invoices')->where('status', 'BATAL')->count())->toBe(4)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::INVOICE_VOIDED)->count())->toBe(4);
});

test('bulan tutup buku tidak bisa dicentang & dilewati; hak akses sama dengan batal satuan', function () {
    $this->post(route('finance.ledger-period.set'), ['start_date' => '2026-07-01', 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2026-09-30'])->assertSessionHasNoErrors();

    $this->get(route('finance.invoices.index', ['lembaga' => $this->smp->id, 'bulan' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.rows.0.voidable', false));

    $september = fvmInvoice('Ahmad', '2026-09');
    $october = fvmInvoice('Ahmad', '2026-10');

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $bendaharaMts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaMts, $this->tenant), $mts), FinanceAccess::ROLE_BENDAHARA);

    $this->flushSession();
    $this->actingAs($kepala)->post(route('finance.invoices.void-many'), fvmInput($this, [$october]))->assertForbidden();

    $this->flushSession();
    $this->actingAs($bendaharaMts)->post(route('finance.invoices.void-many'), fvmInput($this, [$october]))->assertNotFound();
    // Lembaga sendiri, tetapi tagihannya milik SMP: tidak tersentuh.
    $this->actingAs($bendaharaMts)->post(route('finance.invoices.void-many'), ['organization_id' => $mts->id, 'invoice_ids' => [$october], 'reason' => 'X'])
        ->assertSessionHasErrors('form');
    expect(DB::table('fn_invoices')->where('status', 'BATAL')->count())->toBe(0);

    $this->flushSession();
    $this->actingAs(DevAccounts::user('admin.yayasan'))->post(route('finance.invoices.void-many'), fvmInput($this, [$september, $october]))->assertSessionHasNoErrors();

    expect(DB::table('fn_invoices')->where('id', $september)->value('status'))->toBe('TERBUKA')
        ->and(DB::table('fn_invoices')->where('id', $october)->value('status'))->toBe('BATAL');
});
