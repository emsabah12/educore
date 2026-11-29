<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Guardian\GuardianAccounts;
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
use Modules\Finance\Application\Online\MidtransGateway;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\FakeMidtransGateway;

/*
 * MG-4 Setoran tabungan lewat pembayaran online (PRD-006 §18, PRD-005 §16). "Hari ini" Minggu 29 Nov 2026.
 * Ibu Siti Aminah (akun portal) — anak: Ahmad Fauzi (SMP Unit 3). SPP Rp 150.000 Juli–November.
 * Metode dibuka: VA BCA (biaya Rp 4.000), QRIS (0,7%). Midtrans tiruan (tanpa internet).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 09:00:00', BusinessClock::timezone()));
    Http::preventStrayRequests();
    $this->midtrans = new FakeMidtransGateway;
    app()->instance(MidtransGateway::class, $this->midtrans);

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs($this->admin);

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        'guardians' => [['relation' => 'IBU', 'name' => 'Siti Aminah', 'gender' => 'P', 'phone' => '081311112222']], 'primary_guardian' => 0,
    ])->assertSessionHasNoErrors();

    $spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly);
    app(ManageFeeRates::class)->set($this->tenant->id, $spp->id, $this->smp->id, $year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $year->id, 'fee_type_id' => $spp->id, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    foreach ([['BCA_VA', 4000], ['QRIS', 70]] as [$method, $fee]) {
        DB::table('fn_online_payment_methods')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'method' => $method, 'is_enabled' => true, 'fee_value' => $fee, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->ahmad = DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', 'Ahmad Fauzi')->first(['e.id', 'e.student_id']);
    $link = (string) DB::table('ac_student_guardians')->where('student_id', $this->ahmad->student_id)->value('id');
    app(GuardianAccounts::class)->provision($this->tenant->id, $this->ahmad->student_id, $link);
    $this->siti = User::query()->where('username', '081311112222')->sole();
    $this->siti->forceFill(['must_change_password' => false])->save();

    $this->flushSession();
    $this->actingAs($this->siti);
});

/**
 * @param  list<string>  $periods
 */
function fnqOrder(mixed $test, array $periods, string $method, ?string $savings): mixed
{
    $invoiceIds = DB::table('fn_invoices')->where('enrollment_id', $test->ahmad->id)
        ->whereIn('period', array_map(fn (string $period): string => $period.'-01', $periods))->orderBy('period')->pluck('id')->map(fn ($id): string => (string) $id)->all();

    return $test->post(route('finance.child-online.store', ['student' => $test->ahmad->student_id]), array_filter([
        'enrollment_id' => $test->ahmad->id, 'invoice_ids' => $invoiceIds, 'method' => $method, 'savings_amount' => $savings,
    ], fn (mixed $value): bool => $value !== null && $value !== []));
}

function fnqSettle(mixed $test, object $order): mixed
{
    $gross = $order->gross_amount.'.00';
    $test->midtrans->statuses[$order->order_id] = [
        'order_id' => $order->order_id, 'transaction_status' => 'settlement', 'status_code' => '200', 'gross_amount' => $gross,
        'transaction_id' => 'trx-'.$order->order_id, 'settlement_time' => '2026-11-29 10:15:00',
    ];

    return $test->postJson(route('finance.midtrans.webhook'), [
        'order_id' => $order->order_id, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => 'settlement', 'payment_type' => 'bank_transfer',
        'signature_key' => FakeMidtransGateway::sign($order->order_id, '200', $gross),
    ]);
}

function fnqLatest(): object
{
    return DB::table('fn_online_payments')->orderByDesc('created_at')->orderByDesc('id')->first();
}

test('halaman bayar online: lembaga yang bisa menabung, saldo, batas setoran, dan ?tabungan=1 dari halaman Tabungan', function () {
    $this->get(route('finance.child-online.create', ['student' => $this->ahmad->student_id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/child-online-pay')
            ->where('organizations.0.can_save', true)
            ->where('organizations.0.savings_balance', 0)
            ->has('organizations.0.invoices', 5)
            ->where('savings', ['min' => 10000, 'max' => 5000000, 'preselect' => false]));
    $this->get(route('finance.child-online.create', ['student' => $this->ahmad->student_id, 'tabungan' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('savings.preselect', true));
    $this->get(route('finance.child-savings.index', ['student' => $this->ahmad->student_id]))
        ->assertInertia(fn (Assert $page) => $page->where('canDepositOnline', true));
});

test('setoran tabungan saja: biaya dari total, item Snap "Setoran tabungan", batas nominal, minimal salah satu dipilih', function () {
    fnqOrder($this, [], 'QRIS', '5.000')->assertSessionHasErrors(['savings_amount' => 'Setoran tabungan harus rupiah bulat Rp 10.000 s.d. Rp 5.000.000 (tanpa koma).']);
    fnqOrder($this, [], 'QRIS', '6000000')->assertSessionHasErrors('savings_amount');
    fnqOrder($this, [], 'QRIS', null)->assertSessionHasErrors(['invoice_ids' => 'Pilih minimal satu tagihan yang belum lunas, atau isi setoran tabungan.']);
    expect(DB::table('fn_online_payments')->count())->toBe(0);

    fnqOrder($this, [], 'QRIS', '50.000')->assertRedirect();
    $order = fnqLatest();
    expect((int) $order->invoice_amount)->toBe(0)
        ->and((int) $order->savings_amount)->toBe(50000)
        // QRIS 0,7% dari Rp 50.000 = Rp 350.
        ->and((int) $order->fee_amount)->toBe(350)
        ->and((int) $order->gross_amount)->toBe(50350)
        ->and(collect($this->midtrans->created[0]['item_details'])->map(fn (array $item): array => [$item['id'], $item['price']])->all())
        ->toBe([['SETORAN-TABUNGAN', 50000], ['BIAYA-LAYANAN', 350]]);

    fnqSettle($this, $order)->assertOk();
    $paid = DB::table('fn_online_payments')->where('id', $order->id)->first();
    $entry = DB::table('fn_savings_entries')->where('id', $paid->savings_entry_id)->first();

    expect($paid->status)->toBe('LUNAS')
        ->and($paid->payment_id)->toBeNull()
        ->and($entry->method)->toBe('ONLINE')
        ->and((int) $entry->amount)->toBe(50000)
        ->and($entry->recorded_by_membership_id)->toBeNull()
        ->and((int) DB::table('fn_savings_accounts')->where('student_id', $this->ahmad->student_id)->value('balance'))->toBe(50000)
        // Uangnya dicatat MASUK di rekening Titipan tabungan (OD-TB-04).
        ->and((int) DB::table('fn_cash_entries as c')->join('fn_cash_accounts as a', 'a.id', '=', 'c.account_id')
            ->where('a.kind', 'TITIPAN')->where('c.direction', 'MASUK')->where('c.status', 'SAH')->sum('c.amount'))->toBe(50000);

    // Database menjaga: setoran ONLINE wajib menempel ke pembayaran online, dan bukan penarikan.
    expect(fn () => DB::table('fn_savings_entries')->where('id', $entry->id)->update(['online_payment_id' => null]))->toThrow(QueryException::class);
    expect(fn () => DB::table('fn_savings_entries')->where('id', $entry->id)->update(['kind' => 'TARIK']))->toThrow(QueryException::class);
});

test('tagihan + tabungan dalam satu pembayaran: kuitansi sebesar tagihan, slip setoran sebesar tabungan; notifikasi ganda aman', function () {
    fnqOrder($this, ['2026-07'], 'BCA_VA', '100000')->assertRedirect();
    $order = fnqLatest();
    expect((int) $order->gross_amount)->toBe(150000 + 100000 + 4000);

    fnqSettle($this, $order)->assertOk();
    fnqSettle($this, $order)->assertOk();

    $paid = DB::table('fn_online_payments')->where('id', $order->id)->first();
    $slip = (string) DB::table('fn_savings_entries')->where('id', $paid->savings_entry_id)->value('slip_number');

    expect((int) DB::table('fn_payments')->where('id', $paid->payment_id)->value('amount'))->toBe(150000)
        ->and(DB::table('fn_savings_entries')->where('online_payment_id', $order->id)->count())->toBe(1)
        ->and($slip)->toStartWith('TAB-U3-SMP/2026/')
        ->and((int) DB::table('fn_savings_accounts')->where('student_id', $this->ahmad->student_id)->value('balance'))->toBe(100000)
        ->and(json_decode((string) DB::table('audit_logs')->where('action', FinanceAuditAction::ONLINE_PAYMENT_PAID)->value('changes'), true))
        ->toMatchArray(['jumlah' => 150000, 'tabungan' => 100000, 'slip_tabungan' => $slip]);

    $this->get(route('finance.child-online.show', ['student' => $this->ahmad->student_id, 'order' => $order->id]))
        ->assertInertia(fn (Assert $page) => $page->where('order.savings_amount', 100000)->where('order.savings_entry_id', $paid->savings_entry_id));
    $this->get(route('finance.child-savings.slip', ['student' => $this->ahmad->student_id, 'entry' => $paid->savings_entry_id]))->assertOk();
});

test('anak sudah keluar: tidak bisa setor tabungan; setoran pesanan yang keburu lunas ditandai perlu dikembalikan; kasir tidak bisa memakai cara ONLINE', function () {
    // Pesanan dibuat saat masih terdaftar, lalu anak pindah sebelum Midtrans mengonfirmasi.
    fnqOrder($this, [], 'BCA_VA', '20000')->assertRedirect();
    $order = fnqLatest();

    $this->flushSession();
    $this->actingAs($this->admin);
    $this->post(route('academic.enrollments.close', ['student' => $this->ahmad->student_id, 'enrollment' => $this->ahmad->id]), ['end_date' => '2026-11-28', 'end_reason' => 'PINDAH'])
        ->assertSessionHasNoErrors();
    $this->post(route('finance.savings.deposit'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $this->ahmad->id, 'amount' => '40000', 'entry_date' => '2026-11-29', 'method' => 'ONLINE',
    ])->assertSessionHasErrors(['method' => 'Pilih cara: tunai atau transfer.']);

    fnqSettle($this, $order)->assertOk();
    $paid = DB::table('fn_online_payments')->where('id', $order->id)->first();
    expect($paid->status)->toBe('LUNAS')
        ->and($paid->savings_entry_id)->toBeNull()
        ->and((int) $paid->overpaid_amount)->toBe(20000);

    $this->flushSession();
    $this->actingAs($this->siti);
    $this->get(route('finance.child-online.create', ['student' => $this->ahmad->student_id]))
        ->assertInertia(fn (Assert $page) => $page->where('organizations.0.can_save', false));
    $this->get(route('finance.child-savings.index', ['student' => $this->ahmad->student_id]))
        ->assertInertia(fn (Assert $page) => $page->where('canDepositOnline', false));
    fnqOrder($this, ['2026-07'], 'BCA_VA', '20000')
        ->assertSessionHasErrors(['savings_amount' => 'Anak ini sudah keluar dari lembaga, jadi tidak bisa menabung lagi.']);
});
