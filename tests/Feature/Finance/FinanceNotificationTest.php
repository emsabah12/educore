<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Academic\Application\Guardian\GuardianAccounts;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Application\Notification\EmailNotice;
use Modules\Core\Application\Notification\PushDevices;
use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Application\Notification\SendPushNotification;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Notification\FinanceNotifications;
use Modules\Finance\Application\Notification\PrepareInvoiceNotices;
use Modules\Finance\Application\Notification\SendInvoiceNotices;
use Modules\Finance\Application\Notification\SendPaymentNotice;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\FakePushGateway;

/*
 * Notifikasi Keuangan (PRD-016 NT-2). "Hari ini" Jumat 30 Okt 2026, SMP Unit 3, SPP Rp 150.000/bulan.
 *   Bu Siti = ibu Ahmad & Aisyah (berakun); Pak Joko = ayah Citra (tanpa akun).
 *   Bendahara mengajukan pengeluaran; Kepala SMP tahap 1; Bu Ketua (pimpinan tingkat Yayasan) tahap 2.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 09:00:00', BusinessClock::timezone()));
    Notification::fake();
    $this->push = new FakePushGateway;
    $this->app->instance(PushGateway::class, $this->push);

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
});

function fntMember(mixed $test, User $user): string
{
    return (string) Membership::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('person_id', $user->person_id)->value('id');
}

/**
 * @return list<string> "jenis | judul"
 */
function fntInbox(mixed $test, User $user): array
{
    return DB::table('user_notifications')->where('membership_id', fntMember($test, $user))->orderBy('created_at')->orderBy('id')->get(['kind', 'title'])
        ->map(fn ($row): string => "{$row->kind} | {$row->title}")->all();
}

function fntEnrollment(string $name): object
{
    return DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->first(['e.id', 'e.student_id']);
}

/** Siswa, orang tua, dan tarif SPP. */
function fntFamilies(mixed $test): void
{
    $test->actingAs($test->admin);
    $ibu = ['guardians' => [['relation' => 'IBU', 'name' => 'Siti Aminah', 'gender' => 'P', 'phone' => '081311112222']], 'primary_guardian' => 0];

    foreach ([['Ahmad Fauzi', $ibu], ['Aisyah Fauzi', $ibu], ['Citra Lestari', ['guardians' => [['relation' => 'AYAH', 'name' => 'Joko']], 'primary_guardian' => 0]]] as [$name, $extra]) {
        $test->post(route('academic.students.store'), ['name' => $name, 'gender' => 'L', 'organization_id' => $test->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU'] + $extra)->assertSessionHasNoErrors();
    }

    $studentId = fntEnrollment('Ahmad Fauzi')->student_id;
    app(GuardianAccounts::class)->provision($test->tenant->id, $studentId, (string) DB::table('ac_student_guardians')->where('student_id', $studentId)->value('id'));
    $test->siti = User::query()->where('username', '081311112222')->sole();
    $test->siti->forceFill(['must_change_password' => false, 'email' => 'siti@educore.test'])->save();
    $test->spp = app(ManageFeeTypes::class)->create($test->tenant->id, 'SPP', 'SPP', FeeKind::Monthly);
    app(ManageFeeRates::class)->set($test->tenant->id, $test->spp->id, $test->smp->id, $test->year->id, null, '150000', null);
}

function fntGenerate(mixed $test, string $from, string $to): void
{
    $test->actingAs($test->admin)->post(route('finance.invoices.generate'), [
        'organization_id' => $test->smp->id, 'academic_year_id' => $test->year->id, 'fee_type_id' => $test->spp->id, 'from' => $from, 'to' => $to,
    ])->assertSessionHasNoErrors();
}

test('tagihan baru: satu notifikasi per orang tua untuk semua bulan & anaknya; push tanpa nama atau nominal; diulang tidak mengirim lagi', function () {
    fntFamilies($this);
    app(PushDevices::class)->register($this->siti->id, 'https://fcm.googleapis.com/fcm/send/siti', str_repeat('B', 87), str_repeat('a', 22), 'Chrome Android');
    fntGenerate($this, '2026-07', '2026-09');

    expect(fntInbox($this, $this->siti))->toBe(['finance.child_invoice | Tagihan SPP baru']);
    $row = DB::table('user_notifications')->where('kind', FinanceNotifications::CHILD_INVOICE)->sole();
    expect($row->body)->toBe("Ahmad Fauzi: 3 tagihan, total Rp 450.000, jatuh tempo pertama 10 Juli 2026.\nAisyah Fauzi: 3 tagihan, total Rp 450.000, jatuh tempo pertama 10 Juli 2026.")
        ->and($row->path)->toBe('/anak-saya')
        ->and($this->push->sent)->toHaveCount(1)
        ->and($this->push->sent[0]['payload']['title'])->toBe('Tagihan baru')
        ->and(json_encode($this->push->sent))->not->toContain('Ahmad')->not->toContain('450.000')->not->toContain('Rp');
    Notification::assertSentOnDemandTimes(EmailNotice::class, 1);

    fntGenerate($this, '2026-07', '2026-09');
    expect(fntInbox($this, $this->siti))->toHaveCount(1);
});

test('tagihan satu anak: judul menyebut anaknya, tautan ke halaman tagihannya; Rp 0 tidak diberitahukan; petugas pembuat tagihan dikecualikan', function () {
    fntFamilies($this);
    $aisyah = fntEnrollment('Aisyah Fauzi');
    $this->actingAs($this->admin)->post(route('finance.discounts.store'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'enrollment_id' => $aisyah->id, 'fee_type_id' => $this->spp->id, 'kind' => 'PERSEN', 'value' => '100', 'reason' => 'Beasiswa penuh',
    ])->assertSessionHasNoErrors();
    fntGenerate($this, '2026-10', '2026-10');

    $row = DB::table('user_notifications')->where('kind', FinanceNotifications::CHILD_INVOICE)->sole();
    expect($row->title)->toBe('Tagihan SPP baru untuk Ahmad Fauzi')
        ->and($row->body)->toBe('Ahmad Fauzi: '.Rupiah::format(150000).', jatuh tempo 10 Oktober 2026.')
        ->and($row->path)->toBe('/anak-saya/'.fntEnrollment('Ahmad Fauzi')->student_id.'/tagihan');

    // Petugas yang juga orang tua: tidak diberi tahu tentang tagihan yang ia buat sendiri.
    DB::table('ac_student_guardians')->where('guardian_membership_id', fntMember($this, $this->siti))->update(['guardian_membership_id' => fntMember($this, $this->admin)]);
    fntGenerate($this, '2026-11', '2026-11');
    expect(DB::table('user_notifications')->where('kind', FinanceNotifications::CHILD_INVOICE)->count())->toBe(1);
});

test('pembuatan tagihan hanya mengantrekan, di antrean massal; tagihan yang batal sebelum gilirannya dilewati', function () {
    fntFamilies($this);
    Queue::fake();
    fntGenerate($this, '2026-10', '2026-10');
    Queue::assertPushedOn(SendEmailNotification::BULK_QUEUE, PrepareInvoiceNotices::class);
    expect(DB::table('user_notifications')->count())->toBe(0);
    $job = Queue::pushed(PrepareInvoiceNotices::class)->sole();

    $job->handle(app(FinanceNotifications::class));
    Queue::assertPushedOn(SendEmailNotification::BULK_QUEUE, SendInvoiceNotices::class);
    app(PushDevices::class)->register($this->siti->id, 'https://fcm.googleapis.com/fcm/send/siti', str_repeat('B', 87), str_repeat('a', 22), 'Chrome Android');
    Queue::pushed(SendInvoiceNotices::class)->sole()->handle(app(FinanceNotifications::class));
    Queue::assertPushedOn(SendEmailNotification::BULK_QUEUE, SendPushNotification::class);
    expect(DB::table('user_notifications')->count())->toBe(1);

    DB::table('fn_invoices')->update(['status' => 'BATAL', 'void_reason' => 'Salah', 'voided_at' => now()]);
    $job->handle(app(FinanceNotifications::class));
    Queue::assertPushed(SendInvoiceNotices::class, 1);
});

test('pembayaran diterima: orang tua mendapat kuitansi; yang dibatalkan sebelum gilirannya dan impor data lama tidak', function () {
    fntFamilies($this);
    fntGenerate($this, '2026-10', '2026-10');
    $pay = fn () => $this->actingAs($this->admin)->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => fntEnrollment('Ahmad Fauzi')->id, 'amount' => '50000', 'paid_on' => '2026-10-29', 'method' => 'TUNAI',
    ])->assertSessionHasNoErrors();
    $pay();

    $row = DB::table('user_notifications')->where('kind', FinanceNotifications::CHILD_PAYMENT)->sole();
    $number = (string) DB::table('fn_payments')->value('receipt_number');
    expect($row->title)->toBe('Pembayaran diterima untuk Ahmad Fauzi')
        ->and($row->body)->toContain(Rupiah::format(50000))->toContain('29 Oktober 2026')->toContain("Cara bayar: Tunai. Nomor kuitansi: {$number}.")
        ->and($row->membership_id)->toBe(fntMember($this, $this->siti));
    $this->actingAs($this->siti)->get(route('notifications.open', ['notification' => $row->id]))->assertRedirect($row->path);
    $this->get($row->path)->assertOk();

    $this->flushSession();
    Queue::fake();
    $pay();
    $job = Queue::pushed(SendPaymentNotice::class)->sole();
    DB::table('fn_payments')->where('id', $job->paymentId)->update(['status' => 'BATAL', 'void_reason' => 'Salah', 'voided_at' => now()]);
    $job->handle(app(FinanceNotifications::class));
    expect(DB::table('user_notifications')->where('kind', FinanceNotifications::CHILD_PAYMENT)->count())->toBe(1);

    $notifications = app(FinanceNotifications::class);
    $notifications->paymentRecorded($job->paymentId, CarbonImmutable::parse('2026-10-22'), true, null);
    Queue::assertPushed(SendPaymentNotice::class, 1);
    $notifications->paymentRecorded($job->paymentId, CarbonImmutable::parse('2026-10-23'), true, null);
    Queue::assertPushedOn(SendEmailNotification::BULK_QUEUE, SendPaymentNotice::class);
});

test('pengeluaran: diajukan → penyetuju; naik ke Yayasan → penyetuju Yayasan; disetujui/ditolak → pengaju & bendahara, tanpa alasan', function () {
    $this->actingAs($this->admin)->get(route('finance.cash.index', ['kas' => $this->smp->id]))->assertOk();
    $this->post(route('finance.approval-limit.set'), ['target' => 'yayasan', 'limit' => '5.000.000'])->assertSessionHasNoErrors();
    CoreFixtures::syncAccess();
    $staff = [];

    foreach (['bendahara' => FinanceAccess::ROLE_BENDAHARA, 'bendahara2' => FinanceAccess::ROLE_BENDAHARA, 'kepala' => 'kepala-lembaga'] as $key => $role) {
        $staff[$key] = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($staff[$key], $this->tenant), $this->smp), $role);
    }

    $kepalaLain = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepalaLain, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MTS')), 'kepala-lembaga');
    $ketua = User::factory()->create();
    CoreFixtures::tenantRole(CoreFixtures::member($ketua, $this->tenant), 'pimpinan');

    $request = function (string $description, string $amount) use ($staff): string {
        $this->flushSession();
        $this->actingAs($staff['bendahara'])->post(route('finance.expenses.store'), [
            'kas' => $this->smp->id, 'category_id' => (string) DB::table('fn_cash_categories')->where('code', 'ATK')->value('id'), 'description' => $description, 'amount' => $amount,
        ])->assertSessionHasNoErrors();
        $this->flushSession();

        return (string) DB::table('fn_expense_requests')->where('description', $description)->value('id');
    };

    $id = $request('Proyektor kelas', '8000000');
    $pending = 'finance.expense_pending | Pengeluaran menunggu persetujuan: Proyektor kelas';
    expect(fntInbox($this, $staff['kepala']))->toBe([$pending])
        ->and(fntInbox($this, $ketua))->toBe([$pending])
        ->and(fntInbox($this, $staff['bendahara']))->toBe([])
        ->and(fntInbox($this, $staff['bendahara2']))->toBe([])
        ->and(fntInbox($this, $kepalaLain))->toBe([]);

    $this->actingAs($staff['kepala'])->post(route('finance.expenses.approve', ['expense' => $id]), ['approved_amount' => '7500000'])->assertSessionHasNoErrors();
    expect(fntInbox($this, $ketua))->toBe([$pending, $pending])->and(fntInbox($this, $staff['kepala']))->toBe([$pending])->and(fntInbox($this, $staff['bendahara']))->toBe([]);
    expect(DB::table('user_notifications')->where('membership_id', fntMember($this, $ketua))->where('path', '/keuangan/pengeluaran?status=MENUNGGU_YAYASAN')->value('body'))->toContain('persetujuan kedua dari Yayasan');

    $this->flushSession();
    $this->actingAs($ketua)->post(route('finance.expenses.approve', ['expense' => $id]), ['approved_amount' => '7000000'])->assertSessionHasNoErrors();
    $approved = 'finance.expense_approved | Pengeluaran disetujui: Proyektor kelas';
    expect(fntInbox($this, $staff['bendahara']))->toBe([$approved])->and(fntInbox($this, $staff['bendahara2']))->toBe([$approved])
        ->and(fntInbox($this, $staff['kepala']))->toBe([$pending]);

    $second = $request('Karpet aula', '900000');
    $this->actingAs($staff['kepala'])->post(route('finance.expenses.reject', ['expense' => $second]), ['decision_note' => 'Anggaran habis'])->assertSessionHasNoErrors();
    expect(fntInbox($this, $staff['bendahara'])[1])->toBe('finance.expense_rejected | Pengeluaran ditolak: Karpet aula')
        ->and(DB::table('user_notifications')->where('body', 'like', '%Anggaran habis%')->exists())->toBeFalse();
});

test('pengaturan: jenis Keuangan tampil sesuai peran; yang dimatikan tidak dikirim lewat email', function () {
    fntFamilies($this);
    $this->flushSession();
    $keys = fn (User $user): array => collect($this->actingAs($user)->get(route('email-notifications.edit'))->assertOk()->inertiaProps('kinds'))->pluck('key')->filter(fn (string $key): bool => str_starts_with($key, 'finance.'))->values()->all();
    expect($keys($this->siti))->toBe(['finance.child_invoice', 'finance.child_payment']);
    $this->post(route('email-notifications.update'), ['enabled' => [], 'push' => ['finance.child_invoice']])->assertSessionHasNoErrors();
    $this->flushSession();
    expect($keys($this->admin))->toBe(['finance.expense_pending', 'finance.expense_approved', 'finance.expense_rejected']);

    fntGenerate($this, '2026-10', '2026-10');
    Notification::assertNothingSent();
    expect(fntInbox($this, $this->siti))->toHaveCount(1);
});
