<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Attendance\AttendanceCards;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Http\Controllers\KioskController;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Attendance\AttendanceKind;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Tap kartu di kios asrama (PRD-009 KR-3).
 *
 * Selasa 1 Des 2026. "Asrama Putra Unit 1" → Gedung A (putra) → A-101 (santri + pengawas: Ahmad, Budi, pengawas
 * Ustadz Hasan) dan A-102 (khusus santri: Eko). Fajar = siswa MA tanpa kamar. Jenis absen Subuh 04.00–05.30,
 * Malam 20.00–21.00. Semua punya kartu; kios "Pintu asrama" didaftarkan dari detail asrama.
 */

beforeEach(function () {
    dmkAt($this, '2026-12-01 09:00');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => CoreFixtures::node($this->tenant, 'PONPES-U1')->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $this->dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $this->dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $buildingId = (string) DB::table('dm_buildings')->value('id');
    $this->room = [];

    foreach ([['A-101', 'SANTRI_PENGAWAS'], ['A-102', 'KHUSUS_SANTRI']] as [$code, $composition]) {
        $this->post(route('dormitory.rooms.store', ['building' => $buildingId]), array_filter([
            'code' => $code, 'capacity_basis' => 'BED', 'composition' => $composition, 'supervisor_slots' => $composition === 'SANTRI_PENGAWAS' ? '1' : null,
        ]))->assertSessionHasNoErrors();
        $room = Room::query()->where('code', $code)->sole();
        $this->post(route('dormitory.resources.store', ['room' => $room->id]), ['kind' => 'bed', 'prefix' => 'B', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();
        $this->room[$code] = $room->id;
    }

    $this->person = [];

    foreach (['Ahmad', 'Budi', 'Eko', 'Fajar'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $this->person[$name] = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.membership_id');
    }

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $this->person['Hasan'] = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: null, name: 'Ustadz Hasan', gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;

    foreach ([['Ahmad', 'A-101', 'PENGHUNI'], ['Budi', 'A-101', 'PENGHUNI'], ['Hasan', 'A-101', 'PENGAWAS'], ['Eko', 'A-102', 'PENGHUNI']] as [$name, $room, $category]) {
        $this->post(route('dormitory.placements.store', ['room' => $this->room[$room]]), [
            'membership_id' => $this->person[$name], 'category' => $category, 'mode' => 'langsung', 'date' => '2026-11-20',
        ])->assertSessionHasNoErrors();
    }

    foreach ([['Subuh', '04:00', '05:30'], ['Malam', '20:00', '21:00']] as [$name, $from, $until]) {
        $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $this->dorm->id]), ['name' => $name, 'open_from' => $from, 'open_until' => $until])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    $this->kind = AttendanceKind::query()->pluck('id', 'name')->all();

    foreach (['Ahmad' => '04DD000001', 'Budi' => '04DD000002', 'Hasan' => '04DD000003', 'Eko' => '04DD000004', 'Fajar' => '04DD000005'] as $name => $uid) {
        app(AttendanceCards::class)->register($this->tenant->id, $this->person[$name], $uid, 'LAINNYA', null);
    }

    $this->post(route('dormitory.kiosks.store', ['dormitory' => $this->dorm->id]), ['name' => 'Pintu asrama'])
        ->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('kioskActivation.name', 'Pintu asrama');
    $this->token = app(AttendanceKiosks::class)->activate((string) data_get(session(SessionKey::FLASH_DATA), 'kioskActivation.code'));
    $this->kioskId = (string) DB::table('attendance_kiosks')->value('id');
});

function dmkAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

/**
 * @return array<string, mixed>
 */
function dmkTap(mixed $test, string $uid, string $moment): array
{
    dmkAt($test, $moment);
    app('auth')->forgetGuards();

    return $test->withCredentials()->withCookie(KioskController::COOKIE, $test->token)->postJson(route('kiosk.tap'), ['uid' => $uid])->assertOk()->json();
}

/**
 * @return array<string, string> nama => status
 */
function dmkStatuses(string $roomId, string $kindId): array
{
    return DB::table('dm_attendance_records as r')
        ->join('dm_attendance_sessions as s', 's.id', '=', 'r.session_id')
        ->join('memberships as m', 'm.id', '=', 'r.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('s.room_id', $roomId)->where('s.kind_id', $kindId)->orderBy('p.name')->pluck('r.status', 'p.name')->all();
}

test('jam buka jenis absen: wajib berpasangan, tidak melewati tengah malam, tidak bertumpuk', function () {
    $store = fn (array $data) => $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $this->dorm->id]), array_merge(['name' => 'Pagi'], $data));

    $store(['open_from' => '05:00', 'open_until' => '06:00'])->assertSessionHasErrors(['open_from' => 'Jam buka bertumpuk dengan Subuh (04.00–05.30).']);
    $store(['open_from' => '06:00', 'open_until' => ''])->assertSessionHasErrors(['open_until' => 'Isi jam mulai dan jam selesai, atau kosongkan keduanya.']);
    $store(['open_from' => '23:00', 'open_until' => '01:00'])->assertSessionHasErrors(['open_until' => 'Jam selesai harus sesudah jam mulai (tidak bisa melewati tengah malam).']);
    $store(['open_from' => '7:00', 'open_until' => '08:00'])->assertSessionHasErrors(['open_from' => 'Tulis jam dengan format JJ:MM, mis. 04:30.']);
    $store(['open_from' => '05:30', 'open_until' => '06:30'])->assertSessionHasErrors('open_from'); // batas sama = bertumpuk satu menit
    $store(['open_from' => '05:31', 'open_until' => '06:30'])->assertSessionHasNoErrors();
    $store(['name' => 'Tanpa kios'])->assertSessionHasNoErrors();

    // Nonaktif lalu jam diganti: mengaktifkan kembali yang bertumpuk ditolak.
    $this->post(route('dormitory.attendance-kinds.status', ['kind' => $this->kind['Malam']]), ['active' => '0'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $this->dorm->id]), ['name' => 'Isya', 'open_from' => '19:30', 'open_until' => '20:30'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.attendance-kinds.status', ['kind' => $this->kind['Malam']]), ['active' => '1'])->assertSessionHasErrors(['open_from' => 'Jam buka bertumpuk dengan Isya (19.30–20.30).']);

    $this->get(route('dormitory.dormitories.show', ['dormitory' => $this->dorm->id, 'tab' => 'pengaturan']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('attendanceKinds.0.name', 'Subuh')
            ->where('attendanceKinds.0.open_from', '04:00')
            ->where('attendanceKinds.0.open_until', '05:30')
            ->where('kiosks.rows.0.name', 'Pintu asrama'));
});

test('tap dalam jam buka: Hadir di sesi kamar, penghuni lain Tidak ada; pengawas ikut; tap ulang & status petugas tidak diubah', function () {
    expect(dmkTap($this, '04DD000001', '2026-12-01 04:42'))->toMatchArray(['result' => 'MASUK', 'name' => 'Ahmad', 'time' => '04.42', 'message' => 'Hadir absen Subuh · kamar A-101.'])
        ->and(dmkStatuses($this->room['A-101'], $this->kind['Subuh']))->toBe(['Ahmad' => 'H', 'Budi' => 'T', 'Ustadz Hasan' => 'T'])
        ->and(dmkStatuses($this->room['A-102'], $this->kind['Subuh']))->toBe([]);

    // Pengawas (pegawai) memakai kartu pegawainya; kios asrama tidak mencatat presensi kerja HR.
    expect(dmkTap($this, '04DD000003', '2026-12-01 04:50'))->toMatchArray(['result' => 'MASUK', 'name' => 'Ustadz Hasan'])
        ->and(DB::table('hr_attendances')->count())->toBe(0)
        ->and(dmkTap($this, '04DD000001', '2026-12-01 04:55'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Sudah tercatat hadir absen Subuh pukul 04.42.']);

    // Pengurus menyimpan Budi izin; jam tap tetap; tap Budi sesudahnya tidak menimpa.
    dmkAt($this, '2026-12-01 05:00');
    $entries = [];

    foreach (['Ahmad' => 'H', 'Budi' => 'I', 'Hasan' => 'H'] as $name => $status) {
        $entries[Placement::query()->where('membership_id', $this->person[$name])->sole()->id] = ['status' => $status, 'note' => ''];
    }

    $this->actingAs($this->admin)->post(route('dormitory.attendance.save', ['room' => $this->room['A-101']]), ['kind' => $this->kind['Subuh'], 'date' => '2026-12-01', 'entries' => $entries])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('dm_attendance_records')->whereNotNull('tapped_at')->count())->toBe(2)
        ->and(dmkTap($this, '04DD000002', '2026-12-01 05:10'))->toMatchArray(['result' => 'DIABAIKAN', 'message' => 'Untuk absen Subuh Anda sudah dicatat izin oleh wali kamar/pengurus. Lapor bila keliru.'])
        ->and(dmkStatuses($this->room['A-101'], $this->kind['Subuh']))->toBe(['Ahmad' => 'H', 'Budi' => 'I', 'Ustadz Hasan' => 'H']);

    // Lembar absen kamar A-102 untuk Malam: Eko tap → sesi dari kios.
    dmkTap($this, '04DD000004', '2026-12-01 20:05');
    dmkAt($this, '2026-12-01 20:10');
    $this->actingAs($this->admin)->get(route('dormitory.attendance.sheet', ['room' => $this->room['A-102'], 'jenis' => $this->kind['Malam'], 'tanggal' => '2026-12-01']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sheet.session.from_kiosk', true)
            ->where('sheet.session.tapped', 1)
            ->where('sheet.rows.0.tapped_at', '20.05'));
});

test('ditolak: di luar jam buka (jam berikutnya / besok), bukan penghuni; kios asrama dikelola dari detail asrama saja', function () {
    expect(dmkTap($this, '04DD000001', '2026-12-01 06:00'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Di luar jam absen. Absen berikutnya: Malam 20.00–21.00.'])
        ->and(dmkTap($this, '04DD000001', '2026-12-01 22:00'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Di luar jam absen. Absen berikutnya besok: Subuh 04.00–05.30.'])
        ->and(dmkTap($this, '04DD000005', '2026-12-01 04:30'))->toMatchArray(['result' => 'DITOLAK', 'name' => 'Fajar', 'message' => 'Anda tidak tercatat sebagai penghuni yang diabsen di kios ini (Pintu asrama).'])
        ->and(DB::table('dm_attendance_sessions')->count())->toBe(0);

    // Halaman kios pegawai tidak menampilkan & tidak bisa mencabut kios asrama.
    dmkAt($this, '2026-12-01 09:00');
    $this->actingAs($this->admin)->get(route('hr.kiosks.index', ['lembaga' => CoreFixtures::node($this->tenant, 'PONPES-U1')->id]))
        ->assertInertia(fn (Assert $page) => $page->has('kiosks', 0));
    $this->post(route('hr.kiosks.revoke', ['kiosk' => $this->kioskId]))->assertNotFound();

    // Kepala Asrama hanya melihat fasilitas: tidak bisa menambah kios.
    $kepala = DevAccounts::user('guru');
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), CoreFixtures::node($this->tenant, 'PONPES-U1')), 'kepala-asrama');
    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $kepala, 'PONPES-U1');
    $this->actingAs($kepala)->post(route('dormitory.kiosks.store', ['dormitory' => $this->dorm->id]), ['name' => 'Lain'])->assertForbidden();
    $this->actingAs($kepala)->post(route('dormitory.kiosks.revoke', ['kiosk' => $this->kioskId]))->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->admin)->post(route('dormitory.kiosks.revoke', ['kiosk' => $this->kioskId]))->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('attendance_kiosks')->value('status'))->toBe('DICABUT');
});
