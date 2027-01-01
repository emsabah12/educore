<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kartu Laundri & laporan LD-3 (PRD-014 §9, §10, §12: LD-U7). Tagihan dibuat 1 Oktober 2026, dilihat 30 Desember 2026.
 * SMP Unit 3, tarif Rp 130.000, tagihan Oktober 2026–Januari 2027:
 *   Ahmad — mitra A sejak 1 Okt; Oktober & November lunas.
 *   Citra — mitra A sejak 1 Okt, pindah ke mitra B 15 Desember; belum membayar.
 *   Dodi  — mitra B sejak 1 Okt, berhenti 30 November; belum membayar (Desember & Januari batal).
 *   Eka   — mitra A sejak 1 Februari; belum ditagih.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs($this->admin);

    foreach (['Ahmad', 'Citra', 'Dodi', 'Eka'] as $index => $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU', 'student_number' => "SMP-00{$index}",
        ])->assertSessionHasNoErrors();
    }

    $this->a = ldrPartner($this->tenant, 'Laundry A', $this->smp);
    $this->b = ldrPartner($this->tenant, 'Laundry B', $this->smp);
    $this->post(route('laundry.tariffs.store'), ['organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'tariff' => '130.000', 'fee' => '10.000'])->assertSessionHasNoErrors();
    ldrJoin($this, 'Ahmad', $this->a, '2026-10-01');
    $citra = ldrJoin($this, 'Citra', $this->a, '2026-10-01');
    $dodi = ldrJoin($this, 'Dodi', $this->b, '2026-10-01');
    ldrJoin($this, 'Eka', $this->a, '2027-02-01');
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'from' => '2026-10', 'to' => '2027-01',
        'fee_type_id' => (string) DB::table('fn_fee_types')->where('audience', 'LAUNDRY')->value('id'),
    ])->assertSessionHasNoErrors();
    $this->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => ldrEnrollment('Ahmad'), 'amount' => '260.000', 'paid_on' => '2026-10-01', 'method' => 'TUNAI',
    ])->assertSessionHasNoErrors();
    $this->post(route('laundry.participants.switch', ['participant' => $citra->id]), ['partner_id' => $this->b->id, 'effective_on' => '2026-12-15'])->assertSessionHasNoErrors();
    $this->post(route('laundry.participants.stop', ['participant' => $dodi->id]), ['last_on' => '2026-11-30', 'reason' => 'Cuci sendiri'])->assertSessionHasNoErrors();
    CoreFixtures::syncAccess();
    $this->travelTo(CarbonImmutable::parse('2026-12-30 09:00:00', BusinessClock::timezone()));
    $this->query = ['lembaga' => $this->smp->id, 'tahun' => $this->year->id];
});

function ldrPartner(Tenant $tenant, string $name, Organization $organization): Partner
{
    $manage = app(ManagePartners::class);
    $partner = $manage->create($tenant->id, PartnerInput::from([
        'name' => $name, 'contact_name' => 'PJ', 'phone' => '081234567890', 'bank_name' => 'BJB', 'account_number' => '123456789', 'account_holder' => 'PJ',
    ]));
    $manage->addUnit($partner, $organization->id, BusinessKind::Laundry);

    return $partner;
}

function ldrEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

function ldrJoin(mixed $test, string $name, Partner $partner, string $start): Participant
{
    $test->post(route('laundry.participants.store'), [
        'organization_id' => $test->smp->id, 'enrollment_id' => ldrEnrollment($name), 'partner_id' => $partner->id, 'start_on' => $start,
    ])->assertSessionHasNoErrors();

    return Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', ldrEnrollment($name))->firstOrFail();
}

/**
 * @param  iterable<array{name: string, cells: iterable<string>}>  $rows
 * @return array<string, string> nama → isi Oktober–Februari
 */
function ldrCells(iterable $rows): array
{
    $cells = [];

    foreach ($rows as $row) {
        $cells[$row['name']] = implode(',', array_slice([...$row['cells']], 3, 5));
    }

    return $cells;
}

function ldrLoginPartner(mixed $test, Partner $partner, string $username): void
{
    $test->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => $username, 'username' => $username])->assertSessionHasNoErrors();
    $user = User::query()->where('username', $username)->sole();
    $user->forceFill(['must_change_password' => false])->save();
    $test->flushSession();
    $test->actingAs($user);
}

test('kartu petugas: lunas, terlambat, belum jatuh tempo, batal, belum ditagih; bulan pindah hanya di mitra terakhir', function () {
    DB::table('fn_invoices')->where('period', '2027-01-01')->update(['due_date' => '2027-01-10']);
    DB::table('fn_invoices')->where('period', '<', '2027-01-01')->update(['due_date' => '2026-12-10']);
    $this->get(route('laundry.cards.index', $this->query + ['mitra' => $this->a->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('laundry/cards')->has('months', 12)->where('months.0', '2026-07-01')->has('options.partners', 2)
        ->where('rows', fn ($rows): bool => ldrCells($rows) === [
            'Ahmad' => 'LUNAS,LUNAS,TERLAMBAT,BELUM,BELUM_DITAGIH',
            'Citra' => 'TERLAMBAT,TERLAMBAT,,,',
            'Eka' => ',,,,BELUM_DITAGIH',
        ]));
    $this->get(route('laundry.cards.index', $this->query + ['mitra' => $this->b->id]))->assertInertia(fn (Assert $page) => $page
        ->where('rows', fn ($rows): bool => ldrCells($rows) === [
            'Citra' => ',,TERLAMBAT,BELUM,BELUM_DITAGIH',
            'Dodi' => 'TERLAMBAT,TERLAMBAT,BATAL,BATAL,',
        ]));
    // Cetak memuat isi yang sama, tanpa nominal.
    $this->get(route('laundry.cards.print', $this->query + ['mitra' => $this->a->id]))->assertOk()->assertDontSee('130000')->assertInertia(fn (Assert $page) => $page
        ->component('print/laundry-card')->where('partnerName', 'Laundry A')->has('rows', 3));
});

test('mitra hanya mendapat kartunya sendiri walau alamatnya diganti (LD-U7); pegawai mitra lain tidak melihatnya', function () {
    ldrLoginPartner($this, $this->b, 'pj.b');
    $this->get(route('laundry.my-cards.index', $this->query + ['mitra' => $this->a->id]))->assertOk()->assertDontSee('130000')->assertDontSee('Ahmad')->assertInertia(fn (Assert $page) => $page
        ->component('laundry/my-cards')->has('rows', 2)->where('rows.0.name', 'Citra')->where('rows.1.name', 'Dodi'));
    $this->get(route('laundry.my-cards.print', $this->query + ['mitra' => $this->a->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('partnerName', 'Laundry B')->has('rows', 2));
    $this->get(route('laundry.my-cards.print', ['lembaga' => $this->mts->id, 'tahun' => $this->year->id]))->assertNotFound();
    $this->get(route('laundry.my-cards.print', ['lembaga' => $this->smp->id, 'tahun' => 'x']))->assertNotFound();
    $this->get(route('laundry.cards.index'))->assertForbidden();
    $this->get(route('laundry.cards.print', $this->query + ['mitra' => $this->b->id]))->assertForbidden();
    $this->get(route('laundry.reports.index'))->assertForbidden();
    $this->get(route('laundry.reports.export', $this->query))->assertForbidden();
});

test('laporan per mitra: batal tidak dihitung, tunggakan hanya yang lewat jatuh tempo, bisa per bulan, unduhan sama', function () {
    DB::table('fn_invoices')->where('period', '2027-01-01')->update(['due_date' => '2027-01-10']);
    DB::table('fn_invoices')->where('period', '<', '2027-01-01')->update(['due_date' => '2026-12-10']);
    // A: Ahmad 4 + Citra 2 tagihan; B: Citra 2 (Des, Jan) + Dodi 2 (Okt, Nov).
    $this->get(route('laundry.reports.index', $this->query))->assertOk()->assertInertia(fn (Assert $page) => $page->component('laundry/reports')
        ->where('report.partners', fn ($rows): bool => collect($rows)->map(fn ($row) => [$row['partner'], $row['students'], $row['invoices'], $row['amount'], $row['paid'], $row['outstanding'], $row['overdue']])->all() === [
            ['Laundry A', 2, 6, 780000, 260000, 520000, 390000],
            ['Laundry B', 2, 4, 520000, 0, 520000, 390000],
        ])
        ->where('report.total.students', 3)->where('report.total.overdue', 780000)
        ->where('report.overdue', fn ($rows): bool => collect($rows)->map(fn ($row) => "{$row['partner']} {$row['name']} {$row['total']}")->all() === ['Laundry A Ahmad 130000', 'Laundry A Citra 260000', 'Laundry B Citra 130000', 'Laundry B Dodi 260000']));
    $this->get(route('laundry.reports.index', $this->query + ['bulan' => '2027-01-01']))->assertInertia(fn (Assert $page) => $page->where('report.total.invoices', 2)->where('report.total.overdue', 0)->has('report.overdue', 0));

    $response = $this->get(route('laundry.reports.export', $this->query))->assertOk()->assertDownload('laporan-laundry-u3-smp-2026-12-30.xlsx');
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }

    $reader->close();
    expect($sheets['Per mitra'][2])->toBe([1, 'Laundry A', 2, 6, 780000, 260000, 520000, 390000])
        ->and($sheets['Per mitra'][4])->toBe(['', 'Total', 3, 10, 1300000, 260000, 1040000, 780000])
        ->and($sheets['Tunggakan'][3])->toBe([2, 'Citra', 'SMP-001', 'Laundry A', 'Oktober 2026, November 2026', 260000]);
});

test('petugas lembaga lain: kartu dan laporan lembaga ini tidak terbuka; tanpa izin 403', function () {
    $as = function (string $role, Organization $organization): void {
        $user = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $this->tenant), $organization), $role);
        $this->flushSession();
        $this->actingAs($user);
    };
    $as(LaundryAccess::ROLE_PENGURUS_LAUNDRY, $this->mts);
    $this->get(route('laundry.cards.index', $this->query + ['mitra' => $this->a->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.organization', null)->has('rows', 0));
    $this->get(route('laundry.cards.print', $this->query + ['mitra' => $this->a->id]))->assertNotFound();
    $this->get(route('laundry.reports.index', $this->query))->assertOk()->assertInertia(fn (Assert $page) => $page->where('report', null));
    $this->get(route('laundry.reports.export', $this->query))->assertNotFound();
    $as(LaundryAccess::ROLE_PENGURUS_LAUNDRY, $this->smp);
    $this->get(route('laundry.reports.index', $this->query))->assertOk()->assertInertia(fn (Assert $page) => $page->has('report.partners', 2));
    $as('operator-akademik', $this->smp);
    $this->get(route('laundry.cards.index'))->assertForbidden();
    $this->get(route('laundry.reports.index'))->assertForbidden();
});

test('kartu menampilkan penarikan mitra per bulan lunas: belum, diproses, atau tanggalnya; tanpa nominal (MT-U21)', function () {
    $payouts = function (string $route, array $query): array {
        $rows = [];
        $this->get(route($route, $query))->assertOk()->assertDontSee('130000')->assertDontSee('120000')->assertInertia(function (Assert $page) use (&$rows): void {
            $rows = collect($page->toArray()['props']['rows'])->mapWithKeys(fn (array $row): array => [$row['name'] => array_slice($row['payouts'], 3, 3)])->all();
        });

        return $rows;
    };
    $query = $this->query + ['mitra' => $this->a->id];
    $ready = ['status' => 'BELUM', 'paid_on' => null];
    expect($payouts('laundry.cards.index', $query))->toMatchArray(['Ahmad' => [$ready, $ready, null], 'Citra' => [null, null, null]]);

    $this->get(route('finance.cash.index', ['kas' => $this->smp->id]))->assertOk();
    $store = fn (int $total, string $cutoff): TestResponse => $this->post(route('partner.settlements.store'), ['partner_id' => $this->a->id, 'organization_id' => $this->smp->id, 'cutoff_on' => $cutoff, 'expected_total' => $total]);
    $store(120000, '2026-10-31')->assertSessionHasNoErrors();
    expect($payouts('laundry.cards.index', $query)['Ahmad'])->toBe([['status' => 'DIPROSES', 'paid_on' => null], $ready, null]);

    $expense = (string) DB::table('pt_settlements')->value('expense_request_id');
    $approver = User::factory()->create();
    CoreFixtures::tenantRole(CoreFixtures::member($approver, $this->tenant), 'admin-keuangan');
    $this->flushSession();
    $this->actingAs($approver)->post(route('finance.expenses.approve', ['expense' => $expense]), ['approved_amount' => '120000'])->assertSessionHasNoErrors();
    $this->flushSession();
    $this->actingAs($this->admin)->post(route('finance.expenses.realize', ['expense' => $expense]), [
        'account_id' => (string) DB::table('fn_cash_accounts')->where('organization_id', $this->smp->id)->where('kind', 'TUNAI')->value('id'), 'entry_date' => '2026-12-30', 'amount' => '120000', 'proof' => UploadedFile::fake()->image('bukti.jpg'),
    ])->assertSessionHasNoErrors();
    expect(DB::table('pt_settlements')->value('status'))->toBe('DIBAYAR');
    $paid = ['status' => 'DITARIK', 'paid_on' => '2026-12-30'];
    expect($payouts('laundry.cards.index', $query)['Ahmad'])->toBe([$paid, $ready, null])
        ->and($payouts('laundry.cards.print', $query)['Ahmad'])->toBe([$paid, $ready, null]);
    ldrLoginPartner($this, $this->a, 'pj.a');
    expect($payouts('laundry.my-cards.index', $this->query)['Ahmad'])->toBe([$paid, $ready, null]);
});
