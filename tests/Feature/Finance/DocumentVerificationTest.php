<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Application\Verification\DocumentVerification;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * UX-4a QR cek keaslian kuitansi & slip tabungan (STATUS § Usulan UX-3 butir 3). "Hari ini" Senin 30 Nov 2026.
 * Ahmad Fauzi (SMP Unit 3, NIS 2026001), SPP Rp 150.000 Juli–November.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU', 'student_number' => '2026001',
    ])->assertSessionHasNoErrors();
    $spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly);
    app(ManageFeeRates::class)->set($this->tenant->id, $spp->id, $this->smp->id, $year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $year->id, 'fee_type_id' => $spp->id, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    $this->enrollment = (string) DB::table('ac_enrollments')->where('organization_id', $this->smp->id)->value('id');
});

function fnuPay(mixed $test, string $amount): object
{
    $test->post(route('finance.payments.store'), [
        'organization_id' => $test->smp->id, 'enrollment_id' => $test->enrollment, 'amount' => $amount, 'paid_on' => '2026-11-30', 'method' => 'TUNAI',
    ])->assertRedirect()->assertSessionHasNoErrors();

    return DB::table('fn_payments')->orderByDesc('created_at')->orderByDesc('id')->first();
}

test('kuitansi mendapat kode acak unik, tautan & QR cek ada di halaman cetak', function () {
    $first = fnuPay($this, '150000');
    $second = fnuPay($this, '150000');

    expect($first->verify_token)->toMatch('/^[0-9a-f]{32}$/')
        ->and($first->verify_token)->not->toBe($second->verify_token)
        ->and(str_replace('-', '', (string) $first->id))->not->toBe($first->verify_token);

    $this->get(route('finance.receipts.show', $first->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('print/receipt')
            ->where('receipt.verify_url', url('/cek/'.$first->verify_token))
            ->where('receipt.verify_qr', fn (string $qr): bool => str_starts_with($qr, 'data:image/svg+xml;base64,')
                && str_contains((string) base64_decode(substr($qr, 26)), '<svg')));

    // Tautan selalu dari APP_URL, bukan alamat yang sedang dibuka petugas (mis. IP jaringan lokal).
    config(['app.url' => 'https://sekolah.example']);
    $this->get('http://192.168.1.10/keuangan/kuitansi/'.$first->id)
        ->assertInertia(fn (Assert $page) => $page->where('receipt.verify_url', 'https://sekolah.example/cek/'.$first->verify_token));

    // Database menjaga format dan keunikan kode.
    expect(fn () => DB::table('fn_payments')->where('id', $second->id)->update(['verify_token' => $first->verify_token]))->toThrow(QueryException::class);
    expect(fn () => DB::table('fn_payments')->where('id', $second->id)->update(['verify_token' => str_repeat('Z', 32)]))->toThrow(QueryException::class);
});

test('halaman cek terbuka tanpa login, hanya data ringkas dengan nama disamarkan; kuitansi batal tampil DIBATALKAN', function () {
    $payment = fnuPay($this, '200.000');
    $this->post(route('finance.payments.void', $payment->id), ['reason' => 'Salah ketik nominal'])->assertSessionHasNoErrors();
    $valid = fnuPay($this, '150000');

    $this->app['auth']->forgetGuards();
    $this->flushSession();

    $this->get('/cek/'.$valid->verify_token)
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/verify-document')
            ->where('document', [
                'type' => 'Kuitansi pembayaran', 'number' => $valid->receipt_number, 'tenant' => $this->tenant->name, 'organization' => $this->smp->name,
                'date' => '2026-11-30', 'amount' => 150000, 'student' => 'Ahm** Fau**', 'status' => 'SAH',
            ]));

    $this->get('/cek/'.$payment->verify_token)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('document.status', 'BATAL')->missing('document.void_reason'));

    $this->get('/cek/'.str_repeat('a', 32))
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('public/verify-document')->where('document', null));
    $this->get('/cek/'.strtoupper((string) $valid->verify_token))->assertNotFound();
    $this->get('/cek/abc')->assertNotFound();
});

test('slip tabungan juga punya QR cek; jenis slip tampil di halaman cek', function () {
    $this->post(route('finance.savings.deposit'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $this->enrollment, 'amount' => '75000', 'entry_date' => '2026-11-30', 'method' => 'TUNAI',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $entry = DB::table('fn_savings_entries')->sole();

    $this->get(route('finance.savings.slip', $entry->id))
        ->assertInertia(fn (Assert $page) => $page->where('slip.verify_url', url('/cek/'.$entry->verify_token))->has('slip.verify_qr'));

    $this->app['auth']->forgetGuards();
    $this->get('/cek/'.$entry->verify_token)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('document.type', 'Slip setoran tabungan')
            ->where('document.number', $entry->slip_number)
            ->where('document.amount', 75000)
            ->where('document.student', 'Ahm** Fau**'));
});

test('nama disamarkan per kata', function (string $name, string $masked) {
    expect(DocumentVerification::maskName($name))->toBe($masked);
})->with([
    ['Ahmad Fauzi', 'Ahm** Fau**'],
    ['Ali', 'A**'],
    ['Siti Nur Aminah', 'Sit* N** Ami***'],
    ['  Muhammad   Rizki ', 'Muh***** Riz**'],
    ['Ö', 'Ö*'],
]);
