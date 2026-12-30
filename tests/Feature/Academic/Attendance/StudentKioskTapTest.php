<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Attendance\AttendanceCards;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Http\Controllers\KioskController;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\NoticeFixtures;

/*
 * Tap kartu siswa di kios = Hadir di presensi harian (PRD-009 KR-2).
 *
 * Selasa 1 Desember 2026, kios "Gerbang MA" di MA Unit 1. Kelas X-A (wali kelas: akun `guru`) berisi Ahmad, Aisyah,
 * Budi; masing-masing punya kartu. Citra siswa SMP Unit 3 (bukan lembaga kios).
 */

beforeEach(function () {
    kstAt($this, '2026-12-01 06:50');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->guru = DevAccounts::user('guru');
    $this->ma = CoreFixtures::node($this->tenant, 'U1-MA')->id;
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $membership = Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->sole();
    $employee = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membership->id, name: 'Guru MA & MDA', gender: Gender::Female,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: null, nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: $this->ma, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));

    $this->actingAs($this->admin)->post(route('academic.classes.store'), [
        'organization_id' => $this->ma, 'academic_year_id' => $current->id, 'grade' => 10, 'name' => 'X-A', 'homeroom_employee_id' => $employee->id,
    ])->assertSessionHasNoErrors();

    foreach ([['Ahmad Fauzi', 'L', $this->ma, true], ['Aisyah Putri', 'P', $this->ma, true], ['Budi Santoso', 'L', $this->ma, true], ['Citra Lestari', 'P', $this->smp, false]] as [$name, $gender, $org, $inClass]) {
        $this->actingAs($this->admin)->post(route('academic.students.store'), [
            'name' => $name, 'gender' => $gender, 'organization_id' => $org, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ] + ($inClass ? ['class_id' => kstClass()->id] : []))->assertSessionHasNoErrors();
    }

    foreach (['Ahmad Fauzi' => '04AA000001', 'Aisyah Putri' => '04AA000002', 'Budi Santoso' => '04AA000003', 'Citra Lestari' => '04AA000004'] as $name => $uid) {
        app(AttendanceCards::class)->register($this->tenant->id, kstMembership($name), $uid, 'LAINNYA', null);
    }

    $kiosks = app(AttendanceKiosks::class);
    $this->token = $kiosks->activate($kiosks->create($this->tenant->id, $this->ma, 'Gerbang MA', null)['code']);
    $this->kioskId = (string) DB::table('attendance_kiosks')->value('id');
    app('auth')->forgetGuards();
});

function kstAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function kstClass(): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', 'X-A')->sole();
}

function kstMembership(string $name): string
{
    return (string) DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('m.id');
}

function kstEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', $name)->value('e.id');
}

/**
 * @return array<string, mixed>
 */
function kstTap(mixed $test, string $uid, string $moment): array
{
    kstAt($test, $moment);
    app('auth')->forgetGuards();

    return $test->withCredentials()->withCookie(KioskController::COOKIE, $test->token)->postJson(route('kiosk.tap'), ['uid' => $uid])->assertOk()->json();
}

/**
 * @return array<string, string> nama => status
 */
function kstStatuses(string $date): array
{
    return DB::table('ac_attendance_records as r')
        ->join('ac_attendance_sessions as s', 's.id', '=', 'r.session_id')
        ->join('ac_enrollments as e', 'e.id', '=', 'r.enrollment_id')->join('ac_students as st', 'st.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 'st.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->whereDate('s.date', $date)->orderBy('p.name')->pluck('r.status', 'p.name')->all();
}

test('tap pertama membuat presensi harian dari kios: yang tap Hadir + jam tap, lainnya Alpa; tap ulang diabaikan', function () {
    $first = kstTap($this, '04AA000001', '2026-12-01 06:52');

    expect($first)->toMatchArray(['result' => 'MASUK', 'name' => 'Ahmad Fauzi', 'time' => '06.52', 'message' => 'Hadir di kelas X-A.'])
        ->and(kstStatuses('2026-12-01'))->toBe(['Ahmad Fauzi' => 'H', 'Aisyah Putri' => 'A', 'Budi Santoso' => 'A']);

    $session = DB::table('ac_attendance_sessions')->sole();
    expect($session->recorded_by_membership_id)->toBeNull();
    $record = DB::table('ac_attendance_records')->where('enrollment_id', kstEnrollment('Ahmad Fauzi'))->sole();
    expect($record->tapped_kiosk_id)->toBe($this->kioskId);

    expect(kstTap($this, '04AA000002', '2026-12-01 07:05')['message'])->toBe('Hadir di kelas X-A.')
        ->and(kstTap($this, '04AA000001', '2026-12-01 07:10'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Sudah tercatat hadir di kelas X-A pukul 06.52.'])
        ->and(kstStatuses('2026-12-01'))->toBe(['Ahmad Fauzi' => 'H', 'Aisyah Putri' => 'H', 'Budi Santoso' => 'A']);

    // Lembar wali kelas: tanda dari kios, jam tap, dan yang belum tap Alpa.
    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->get(route('academic.my-attendance.show', ['class' => kstClass()->id, 'tanggal' => '2026-12-01']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sheet.session.from_kiosk', true)
            ->where('sheet.session.tapped', 2)
            ->where('sheet.students.0.tapped_at', '06.52')
            ->where('sheet.students.2.name', 'Budi Santoso')
            ->where('sheet.students.2.status', 'A')
            ->where('sheet.students.2.tapped_at', null));
});

test('wali kelas menyimpan: jam tap tetap; tap telat mengubah Alpa → Hadir; Sakit/Izin tidak ditimpa', function () {
    kstTap($this, '04AA000001', '2026-12-01 06:52');

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->post(route('academic.my-attendance.store', ['class' => kstClass()->id]), ['date' => '2026-12-01', 'attendance' => [
        kstEnrollment('Ahmad Fauzi') => ['status' => 'H', 'note' => ''],
        kstEnrollment('Aisyah Putri') => ['status' => 'S', 'note' => 'Demam'],
        kstEnrollment('Budi Santoso') => ['status' => 'A', 'note' => ''],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('ac_attendance_sessions')->value('recorded_by_membership_id'))->not->toBeNull()
        ->and(DB::table('ac_attendance_records')->where('enrollment_id', kstEnrollment('Ahmad Fauzi'))->value('tapped_kiosk_id'))->toBe($this->kioskId);

    expect(kstTap($this, '04AA000003', '2026-12-01 08:15'))->toMatchArray(['result' => 'MASUK', 'time' => '08.15'])
        ->and(kstTap($this, '04AA000002', '2026-12-01 08:20'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Hari ini sudah dicatat wali kelas di kelas X-A (Sakit). Lapor ke wali kelas bila keliru.'])
        ->and(kstStatuses('2026-12-01'))->toBe(['Ahmad Fauzi' => 'H', 'Aisyah Putri' => 'S', 'Budi Santoso' => 'H']);
});

test('ditolak: hari libur, lembaga per pertemuan, belum punya kelas; siswa lembaga lain tidak diproses', function () {
    // Ahad = libur mingguan bawaan.
    expect(kstTap($this, '04AA000001', '2026-12-06 07:00'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Hari ini libur sekolah (Ahad (libur mingguan)). Presensi tidak dicatat.']);

    // Siswa SMP Unit 3 di kios MA: bukan lembaga kios.
    expect(kstTap($this, '04AA000004', '2026-12-01 07:00'))->toMatchArray(['result' => 'DITOLAK', 'name' => 'Citra Lestari', 'message' => 'Kartu ini tidak bisa dipakai absen di kios MA Unit 1. Absen di kios lembaga Anda atau hubungi petugas presensi.']);

    // Keluar dari kelas → belum tercatat di kelas.
    DB::table('ac_class_members')->where('enrollment_id', kstEnrollment('Budi Santoso'))->update(['end_date' => '2026-11-30']);
    expect(kstTap($this, '04AA000003', '2026-12-01 07:00'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Anda belum tercatat di kelas mana pun tahun ajaran ini. Hubungi wali kelas.']);

    kstAt($this, '2026-12-01 07:00');
    $this->actingAs($this->admin)->post(route('academic.attendance-mode.assign'), [
        'target' => 'lembaga', 'organization_id' => $this->ma, 'mode' => 'PER_PERTEMUAN',
    ])->assertSessionHasNoErrors();
    expect(kstTap($this, '04AA000001', '2026-12-01 07:01'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Kelas X-A memakai presensi per pertemuan; kartu hanya untuk presensi harian.'])
        ->and(DB::table('ac_attendance_sessions')->count())->toBe(0);
});

test('Alpa bawaan kios tidak dikabarkan ke orang tua; baru sesudah wali kelas menyimpan (PRD-016 NT-3)', function () {
    $siti = NoticeFixtures::guardian($this, $this->admin, $this->tenant->id, 'Budi Santoso');
    kstTap($this, '04AA000001', '2026-12-01 06:52');
    expect(kstStatuses('2026-12-01')['Budi Santoso'])->toBe('A')->and(NoticeFixtures::inbox($siti, 'academic.'))->toBe([]);

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->post(route('academic.my-attendance.store', ['class' => kstClass()->id]), ['date' => '2026-12-01', 'attendance' => [
        kstEnrollment('Ahmad Fauzi') => ['status' => 'H'], kstEnrollment('Aisyah Putri') => ['status' => 'H'], kstEnrollment('Budi Santoso') => ['status' => 'A'],
    ]])->assertSessionHasNoErrors();

    $rows = NoticeFixtures::inbox($siti, 'academic.');
    expect($rows)->toHaveCount(1)->and($rows[0]->title)->toBe('Budi Santoso tidak hadir di MA Unit 1, Selasa, 1 Desember 2026');
});
