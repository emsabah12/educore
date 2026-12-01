<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Attendance\AttendanceCards;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Http\Controllers\KioskController;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Kartu presensi siswa/santri (PRD-009 KR-1).
 *
 * Akun `guru` = wali kelas X-A (Ahmad, Aisyah). XI-A (Budi) tanpa wali kelas. Admin Yayasan = pengelola data siswa & kelas.
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->guru = DevAccounts::user('guru');
    $this->ma = CoreFixtures::node($this->tenant, 'U1-MA')->id;
    $current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $membership = Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->sole();
    $employee = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membership->id, name: 'Guru MA & MDA', gender: Gender::Female,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: null, nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: $this->ma, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));

    foreach ([['X-A', 10, $employee->id], ['XI-A', 11, null]] as [$name, $grade, $homeroom]) {
        $this->actingAs($this->admin)->post(route('academic.classes.store'), [
            'organization_id' => $this->ma, 'academic_year_id' => $current->id, 'grade' => $grade, 'name' => $name,
            'homeroom_employee_id' => $homeroom ?? '',
        ])->assertSessionHasNoErrors();
    }

    foreach ([['Ahmad Fauzi', 'L', 'X-A'], ['Aisyah Putri', 'P', 'X-A'], ['Budi Santoso', 'L', 'XI-A']] as [$name, $gender, $class]) {
        $this->actingAs($this->admin)->post(route('academic.students.store'), [
            'name' => $name, 'gender' => $gender, 'organization_id' => $this->ma, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
            'class_id' => kscClass($class)->id,
        ])->assertSessionHasNoErrors();
    }

    $this->ahmad = kscStudent('Ahmad Fauzi');
    $this->budi = kscStudent('Budi Santoso');
});

function kscClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

function kscStudent(string $name): string
{
    return (string) DB::table('ac_students as s')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', $name)
        ->value('s.id');
}

function kscAsGuru(TestCase $test, mixed $guru): void
{
    $test->flushSession();
    DevAccounts::chooseWorkspace($test, $guru, 'U1-MA');
}

test('pengelola mendaftarkan kartu pelajar dari detail siswa: hanya sidik digital yang tersimpan, maks. 2 kartu', function () {
    $this->actingAs($this->admin)
        ->get(route('academic.students.show', ['student' => $this->ahmad]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('attendanceCards.max', 2)
            ->where('attendanceCards.active', true)
            ->has('attendanceCards.cards', 0)
            ->where('attendanceCards.kinds.0.value', 'LAINNYA'));

    $this->actingAs($this->admin)
        ->post(route('academic.student-cards.store', ['student' => $this->ahmad]), ['card_uid' => '04:a1:b2:c3:d4:e5:f6', 'kind' => 'LAINNYA'])
        ->assertSessionHasNoErrors();

    $card = DB::table('attendance_cards')->sole();
    $membership = DB::table('ac_students')->where('id', $this->ahmad)->value('membership_id');
    expect($card->membership_id)->toBe($membership)
        ->and($card->hint)->toBe('E5F6')
        ->and($card->fingerprint)->toBe(AttendanceCards::fingerprint('04A1B2C3D4E5F6'))
        ->and(json_encode(DB::table('audit_logs')->where('action', AuditAction::CARD_REGISTERED)->sole()))->not->toContain('04A1B2C3D4E5F6')
        ->and(session()->get('_old_input.card_uid'))->toBeNull();

    // Kartu yang sama tidak bisa dipakai siswa lain.
    $this->actingAs($this->admin)
        ->post(route('academic.student-cards.store', ['student' => $this->budi]), ['card_uid' => '04A1B2C3D4E5F6', 'kind' => 'LAINNYA'])
        ->assertSessionHasErrors(['card_uid' => 'Kartu ini sudah terdaftar atas nama Ahmad Fauzi. Cabut dulu di sana bila memang salah daftar.']);

    $this->actingAs($this->admin)->post(route('academic.student-cards.store', ['student' => $this->ahmad]), ['card_uid' => '1234567890', 'kind' => 'EKTP'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->post(route('academic.student-cards.store', ['student' => $this->ahmad]), ['card_uid' => 'ABCDEF01', 'kind' => 'LAINNYA'])
        ->assertSessionHasErrors(['card_uid' => 'Orang ini sudah punya 2 kartu aktif. Cabut salah satu dulu.']);

    $this->actingAs($this->admin)
        ->post(route('academic.student-cards.revoke', ['student' => $this->ahmad, 'card' => $card->id]))
        ->assertSessionHasNoErrors();
    expect(DB::table('attendance_cards')->where('id', $card->id)->value('status'))->toBe('DICABUT');
});

test('wali kelas mengelola kartu kelasnya dari Kelas saya, tidak untuk siswa kelas lain', function () {
    kscAsGuru($this, $this->guru);

    $this->actingAs($this->guru)
        ->get(route('academic.my-class-cards.index', ['class' => kscClass('X-A')->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('academic/classes/cards')
            ->has('rows', 2)
            ->where('rows.0.name', 'Ahmad Fauzi')
            ->where('counts', ['total' => 2, 'with' => 0, 'without' => 2]));

    $this->actingAs($this->guru)
        ->post(route('academic.student-cards.store', ['student' => $this->ahmad]), ['card_uid' => '04A1B2C3D4E5F6', 'kind' => 'LAINNYA'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->guru)
        ->get(route('academic.my-class-cards.index', ['class' => kscClass('X-A')->id]))
        ->assertInertia(fn (Assert $page) => $page->where('counts.with', 1)->where('rows.0.cards.0.hint', 'E5F6'));

    $this->actingAs($this->guru)->get(route('academic.my-class-cards.index', ['class' => kscClass('XI-A')->id]))->assertNotFound();
    $this->actingAs($this->guru)
        ->post(route('academic.student-cards.store', ['student' => $this->budi]), ['card_uid' => 'ABCDEF01', 'kind' => 'LAINNYA'])
        ->assertNotFound();
    expect(DB::table('attendance_cards')->count())->toBe(1);
});

test('halaman kartu per kelas untuk pengelola kelas', function () {
    $this->actingAs($this->admin)
        ->get(route('academic.class-cards.index', ['class' => kscClass('XI-A')->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('backUrl', '/kelas/'.kscClass('XI-A')->id));
});

test('siswa yang menempel kartu di kios sekolah ditolak di KR-1 (pencatatan menyusul KR-2)', function () {
    $this->actingAs($this->admin)
        ->post(route('academic.student-cards.store', ['student' => $this->ahmad]), ['card_uid' => '04A1B2C3D4E5F6', 'kind' => 'LAINNYA'])
        ->assertSessionHasNoErrors();

    $kiosks = app(AttendanceKiosks::class);
    $created = $kiosks->create($this->tenant->id, $this->ma, 'Gerbang MA', null);
    $token = $kiosks->activate($created['code']);

    $response = $this->withCredentials()->withCookie(KioskController::COOKIE, $token)
        ->postJson(route('kiosk.tap'), ['uid' => '04A1B2C3D4E5F6'])
        ->assertOk()
        ->json();

    expect($response['result'])->toBe('DITOLAK')->and($response['name'])->toBe('Ahmad Fauzi')
        ->and($response['message'])->toBe('Kartu ini tidak bisa dipakai absen di kios MA Unit 1. Absen di kios lembaga Anda atau hubungi petugas presensi.');
});
