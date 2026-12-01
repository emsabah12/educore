<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Attendance\AttendanceCards;
use Modules\HR\Application\Audit\HrAuditAction;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Http\Controllers\KioskController;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kios presensi tap kartu (PRD-001 §22.2, HR-11b). "Hari ini" Rabu 2 Des 2026. Jam kerja staf bawaan 07.00–14.00,
 * toleransi 15 menit. Kios "Ruang guru MA" di MA Unit 1. Budi & Citra (MA Unit 1) punya kartu; Dedi (SMK Unit 3) juga.
 */

function kskEmployee(mixed $test, string $name, string $organizationCode): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Male,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: null, nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: CoreFixtures::node($test->tenant, $organizationCode)->id,
        positionId: $catalog(CatalogKind::Position, 'TU'),
    ))->id;
}

function kskAt(mixed $test, string $time): void
{
    $test->travelTo(CarbonImmutable::parse("2026-12-02 {$time}:00", BusinessClock::timezone()));
}

/**
 * @return array<string, mixed>
 */
function kskTap(mixed $test, string $uid, string $time): array
{
    kskAt($test, $time);

    return $test->withCredentials()->withCookie(KioskController::COOKIE, $test->token)->postJson(route('hr.kiosk.tap'), ['uid' => $uid])->assertOk()->json();
}

/**
 * Daftarkan kios di MA Unit 1 lewat halaman pengelola dan kembalikan kode aktivasinya.
 */
function kskCreateKiosk(mixed $test, string $name = 'Ruang guru MA'): string
{
    $test->post(route('hr.kiosks.store'), ['organization_id' => $test->ma, 'name' => $name])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('kioskActivation.name', $name);
    $code = (string) data_get(session(SessionKey::FLASH_DATA), 'kioskActivation.code');
    expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/');

    return $code;
}

beforeEach(function () {
    kskAt($this, '06:00');

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ma = CoreFixtures::node($this->tenant, 'U1-MA')->id;
    $this->budi = kskEmployee($this, 'Budi', 'U1-MA');
    $this->citra = kskEmployee($this, 'Citra', 'U1-MA');
    $this->dedi = kskEmployee($this, 'Dedi', 'U3-SMK');

    $cards = app(AttendanceCards::class);
    $cards->register($this->tenant->id, $this->budi, '04A1B2C3D4E5F6', 'EKTP', null);
    $cards->register($this->tenant->id, $this->citra, '04C1C2C3C4C5C6', 'EKTP', null);
    $cards->register($this->tenant->id, $this->dedi, '04D1D2D3D4D5D6', 'LAINNYA', null);

    $this->actingAs(DevAccounts::user('admin.yayasan'));
});

test('daftar perangkat → kode sekali pakai → aktivasi tanpa login memberi cookie perangkat; kode dipakai ulang/kedaluwarsa ditolak', function () {
    $code = kskCreateKiosk($this);

    $kiosk = DB::table('hr_attendance_kiosks')->sole();
    expect($kiosk->activation_code_hash)->toBe(hash('sha256', str_replace('-', '', $code)))
        ->and($kiosk->token_hash)->toBeNull()
        ->and(DB::table('audit_logs')->where('action', HrAuditAction::KIOSK_CREATED)->count())->toBe(1);

    $this->get(route('hr.kiosks.index', ['lembaga' => $this->ma]))
        ->assertInertia(fn (Assert $page) => $page->component('hr/attendance/kiosks')->where('kiosks.0.state', 'MENUNGGU_AKTIVASI'));

    // PC kios (tanpa login).
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->get(route('hr.kiosk.show'))->assertInertia(fn (Assert $page) => $page->component('public/kiosk-activate')->where('disconnected', false));
    $this->post(route('hr.kiosk.activate'), ['code' => 'AAAA-AAAA'])->assertSessionHasErrors(['code' => 'Kode aktivasi salah atau sudah kedaluwarsa. Minta kode baru ke petugas presensi.']);

    $response = $this->post(route('hr.kiosk.activate'), ['code' => strtolower($code)])->assertRedirect(route('hr.kiosk.show'))->assertCookie(KioskController::COOKIE);
    $token = (string) $response->getCookie(KioskController::COOKIE)?->getValue();
    $kiosk = DB::table('hr_attendance_kiosks')->sole();
    expect($kiosk->activation_code_hash)->toBeNull()
        ->and($kiosk->token_hash)->not->toBeNull()
        ->and($response->getCookie(KioskController::COOKIE, false)?->getSameSite())->toBe('strict')
        ->and($response->getCookie(KioskController::COOKIE, false)?->isHttpOnly())->toBeTrue();

    $this->post(route('hr.kiosk.activate'), ['code' => $code])->assertSessionHasErrors('code');

    // Kode lain yang lewat 24 jam.
    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $second = kskCreateKiosk($this, 'Gerbang');
    $this->travel(25)->hours();
    $this->post(route('hr.kiosk.activate'), ['code' => $second])->assertSessionHasErrors('code');
    expect($token)->not->toBe('');
});

test('tap kartu: masuk, tap ganda diabaikan, pulang ≥ 30 menit, tap pulang terakhir dipakai, lokasi = kios', function () {
    $this->token = kskActivate($this);

    expect(kskTap($this, '04:A1:B2:C3:D4:E5:F6', '06:55'))->toMatchArray(['result' => 'MASUK', 'name' => 'Budi', 'time' => '06.55', 'late' => 0]);
    expect(kskTap($this, '04A1B2C3D4E5F6', '06:56'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Sudah tercatat MASUK pukul 06.55.']);
    expect(kskTap($this, '04A1B2C3D4E5F6', '07:10'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Sudah absen masuk pukul 06.55. Tap pulang paling cepat pukul 07.25.']);
    expect(kskTap($this, '04A1B2C3D4E5F6', '13:30'))->toMatchArray(['result' => 'PULANG', 'time' => '13.30', 'early' => 30]);
    expect(kskTap($this, '04A1B2C3D4E5F6', '13:31'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Sudah tercatat PULANG pukul 13.30.']);
    expect(kskTap($this, '04A1B2C3D4E5F6', '14:05'))->toMatchArray(['result' => 'PULANG', 'time' => '14.05', 'early' => 0]);

    $row = DB::table('hr_attendances')->where('employee_id', $this->budi)->sole();
    expect(substr((string) $row->check_in, 0, 5))->toBe('06:55')
        ->and(substr((string) $row->check_out, 0, 5))->toBe('14:05')
        ->and($row->check_in_source)->toBe('KIOS')
        ->and($row->check_out_source)->toBe('KIOS')
        ->and($row->check_in_location)->toBe('DI_DALAM')
        ->and($row->check_in_location_org_id)->toBe($this->ma)
        ->and((int) $row->early_minutes)->toBe(0)
        ->and(DB::table('audit_logs')->where('action', HrAuditAction::ATTENDANCE_CHECKED_OUT)->count())->toBe(2);

    // Terlambat, kartu tak dikenal, pegawai lembaga lain.
    expect(kskTap($this, '04C1C2C3C4C5C6', '07:20'))->toMatchArray(['result' => 'MASUK', 'name' => 'Citra', 'late' => 20])
        ->and(kskTap($this, '0499999999', '07:21'))->toMatchArray(['result' => 'TIDAK_DIKENAL', 'name' => null])
        ->and(kskTap($this, '04D1D2D3D4D5D6', '07:22'))->toMatchArray(['result' => 'DITOLAK', 'name' => 'Dedi']);

    // Jam pulang yang sudah diisi petugas tidak ditimpa tap kartu.
    DB::table('hr_attendances')->where('employee_id', $this->citra)->update(['check_out' => '12:00:00', 'check_out_source' => 'PETUGAS']);
    expect(kskTap($this, '04C1C2C3C4C5C6', '14:10'))->toMatchArray(['result' => 'DITOLAK']);

    // Lembar presensi petugas menampilkan sumber & lokasi kios.
    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $this->get(route('hr.attendance.index', ['lembaga' => $this->ma, 'tanggal' => '2026-12-02']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.name', 'Budi')
            ->where('rows.0.record.check_in_source', 'KIOS')
            ->where('rows.0.record.check_in_location.result', 'DI_DALAM')
            ->where('rows.0.record.check_in_location.distance', null));
});

test('cabut / kode baru memutus perangkat; tap tanpa cookie sah ditolak; rute tap tanpa CSRF; hak kelola per lembaga', function () {
    $this->token = kskActivate($this);
    $kioskId = (string) DB::table('hr_attendance_kiosks')->value('id');

    expect(Route::getRoutes()->getByName('hr.kiosk.tap')?->excludedMiddleware())->toContain(PreventRequestForgery::class);

    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $this->post(route('hr.kiosks.reissue', $kioskId))->assertSessionHasNoErrors()->assertInertiaFlash('kioskActivation.code');

    $this->app['auth']->forgetGuards();
    $this->withCredentials()->withCookie(KioskController::COOKIE, $this->token)->postJson(route('hr.kiosk.tap'), ['uid' => '04A1B2C3D4E5F6'])->assertUnauthorized();
    $this->withCookie(KioskController::COOKIE, $this->token)->get(route('hr.kiosk.show'))
        ->assertInertia(fn (Assert $page) => $page->component('public/kiosk-activate')->where('disconnected', true));
    $this->postJson(route('hr.kiosk.tap'), ['uid' => '04A1B2C3D4E5F6'])->assertUnauthorized();

    $this->actingAs(DevAccounts::user('admin.yayasan'));
    $this->post(route('hr.kiosks.revoke', $kioskId))->assertSessionHasNoErrors();
    expect(DB::table('hr_attendance_kiosks')->value('status'))->toBe('DICABUT');
    $this->post(route('hr.kiosks.revoke', $kioskId))->assertSessionHasErrors(['form' => 'Perangkat ini sudah dicabut.']);

    // Kepala Unit 1 mengelola kios Unit 1 saja; kios SMK Unit 3 di luar cakupan.
    $smk = CoreFixtures::node($this->tenant, 'U3-SMK')->id;
    $this->post(route('hr.kiosks.store'), ['organization_id' => $smk, 'name' => 'Ruang guru SMK'])->assertSessionHasNoErrors();
    $smkKiosk = (string) DB::table('hr_attendance_kiosks')->where('organization_id', $smk)->value('id');

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->post(route('hr.kiosks.revoke', $smkKiosk))->assertNotFound();
    $this->post(route('hr.kiosks.store'), ['organization_id' => $smk, 'name' => 'Coba'])->assertNotFound();
    $this->get(route('hr.kiosks.index', ['lembaga' => $this->ma]))->assertOk();
});

function kskActivate(mixed $test): string
{
    $code = kskCreateKiosk($test);
    app('auth')->forgetGuards();
    $test->flushSession();
    $response = $test->post(route('hr.kiosk.activate'), ['code' => $code])->assertRedirect();

    return (string) $response->getCookie(KioskController::COOKIE)?->getValue();
}
