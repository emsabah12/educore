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
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Http\Controllers\KioskController;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Permit\ManagePermits;
use Modules\Dormitory\Domain\Attendance\AttendanceKind;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Permit\Permit;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Surat izin ber-QR & kembali otomatis lewat kios asrama (PRD-010 DM-9b).
 *
 * Senin 30 Nov 2026 08.00. Susunan sama dengan DormitoryKioskTest: A-101 (Ahmad, Budi, pengawas Ustadz Hasan),
 * A-102 (Eko), Fajar tanpa kamar. Jenis absen Subuh 04.00–05.30, Malam 20.00–21.00. Kios "Pintu asrama".
 * Izin dibuat lewat ManagePermits (pencatat = Admin Yayasan, penyetuju = Ustadz Hasan) — alur HTTP-nya di PermitTest.
 */

beforeEach(function () {
    dmyAt($this, '2026-11-30 08:00');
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
    $this->actor = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->admin->person_id)->value('id');
});

function dmyAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

/**
 * @return array<string, mixed>
 */
function dmyTap(mixed $test, string $uid, string $moment): array
{
    dmyAt($test, $moment);
    app('auth')->forgetGuards();

    return $test->withCredentials()->withCookie(KioskController::COOKIE, $test->token)->postJson(route('kiosk.tap'), ['uid' => $uid])->assertOk()->json();
}

/**
 * @return array<string, string> nama => status
 */
function dmyStatuses(string $roomId, string $kindId): array
{
    return DB::table('dm_attendance_records as r')
        ->join('dm_attendance_sessions as s', 's.id', '=', 'r.session_id')
        ->join('memberships as m', 'm.id', '=', 'r.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('s.room_id', $roomId)->where('s.kind_id', $kindId)->orderBy('p.name')->pluck('r.status', 'p.name')->all();
}

/**
 * Izin disetujui (dan berangkat bila $departAt diisi) untuk santri itu.
 */
function dmyPermit(mixed $test, string $name, string $kind, string $out, string $return, ?string $departAt = null): Permit
{
    $placementId = (string) Placement::query()->where('membership_id', $test->person[$name])->where('status', 'AKTIF')->value('id');
    $permits = app(ManagePermits::class);
    $permit = $permits->request($test->tenant->id, $placementId, [
        'kind' => $kind, 'purpose' => 'Acara keluarga di rumah', 'destination' => 'Rumah orang tua', 'planned_out' => $out, 'planned_return' => $return,
        'pickup_name' => $kind === 'PULANG' ? 'Bapak Salim' : null, 'pickup_relation' => $kind === 'PULANG' ? 'Ayah' : null,
    ], $test->actor);
    $permits->approve($test->tenant->id, $permit->id, $test->person['Hasan'], null);

    if ($departAt !== null) {
        dmyAt($test, $departAt);
        $permits->depart($test->tenant->id, $permit->id, $test->actor, CarbonImmutable::now());
    }

    return $permit->refresh();
}

function dmyToken(Permit $permit): string
{
    return (string) DB::table('dm_permits')->where('id', $permit->id)->value('verify_token');
}

test('surat izin: hanya izin yang sudah disetujui, hanya yang boleh melihat izin, QR mengarah ke halaman cek', function () {
    $placementId = (string) Placement::query()->where('membership_id', $this->person['Budi'])->where('status', 'AKTIF')->value('id');
    $pending = app(ManagePermits::class)->request($this->tenant->id, $placementId, [
        'kind' => 'KELUAR', 'purpose' => 'Fotokopi', 'destination' => null, 'planned_out' => '2026-11-30T10:00', 'planned_return' => '2026-11-30T11:00',
        'pickup_name' => null, 'pickup_relation' => null,
    ], $this->actor);
    $this->actingAs($this->admin)->get(route('dormitory.permits.letter', ['permit' => $pending->id]))->assertNotFound();

    $permit = dmyPermit($this, 'Ahmad', 'PULANG', '2026-11-30T09:00', '2026-12-02T17:00');
    $token = dmyToken($permit);
    expect($token)->toMatch('/^[0-9a-f]{32}$/');

    $this->actingAs($this->admin)->get(route('dormitory.permits.letter', ['permit' => $permit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('print/permit-letter')
            ->where('letter.name', 'Ahmad')
            ->where('letter.room', 'A-101')
            ->where('letter.kind_label', 'Izin pulang')
            ->where('letter.purpose', 'Acara keluarga di rumah')
            ->where('letter.pickup_name', 'Bapak Salim')
            ->where('letter.decided_by_name', 'Ustadz Hasan')
            ->where('letter.verify_url', rtrim((string) config('app.url'), '/').'/cek/izin/'.$token)
            ->where('letter.verify_qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml;base64,'))
            ->where('backUrl', '/asrama/izin'));

    // Operator akademik di MA (tanpa hak asrama, bukan wali kamar): tidak terlihat.
    $other = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($other, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MA')), 'operator-akademik');
    $this->flushSession();
    $this->actingAs($other)->get(route('dormitory.permits.letter', ['permit' => $permit->id]))->assertNotFound();
});

test('halaman cek surat izin: tanpa login, isi minimal, keadaan mengikuti status izin', function () {
    $permit = dmyPermit($this, 'Ahmad', 'KELUAR', '2026-11-30T09:00', '2026-11-30T12:00');
    $check = fn () => $this->get(route('dormitory.permits.verify', ['token' => dmyToken($permit)]));
    app('auth')->forgetGuards();
    $this->flushSession();

    $check()->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('public/verify-permit')
            ->where('permit.state', 'BERLAKU')
            ->where('permit.student', 'Ahm**')
            ->where('permit.dormitory', 'Asrama Putra Unit 1')
            ->where('permit.kind_label', 'Izin keluar')
            ->missing('permit.purpose')
            ->missing('permit.destination')
            ->missing('permit.room'));

    // Berangkat, lalu lewat rencana kembali.
    app(ManagePermits::class)->depart($this->tenant->id, $permit->id, $this->actor, CarbonImmutable::now());
    dmyAt($this, '2026-11-30 13:00');
    $check()->assertInertia(fn (Assert $page) => $page->where('permit.state', 'TERLAMBAT'));

    app(ManagePermits::class)->markReturned($this->tenant->id, $permit->id, $this->actor, CarbonImmutable::now());
    $check()->assertInertia(fn (Assert $page) => $page->where('permit.state', 'SELESAI'));

    // Disetujui tetapi tidak pernah berangkat sampai lewat masa izin; dibatalkan.
    $late = dmyPermit($this, 'Eko', 'KELUAR', '2026-11-30T14:00', '2026-11-30T15:00');
    dmyAt($this, '2026-11-30 16:00');
    $this->get(route('dormitory.permits.verify', ['token' => dmyToken($late)]))->assertInertia(fn (Assert $page) => $page->where('permit.state', 'KEDALUWARSA'));
    app(ManagePermits::class)->cancel($this->tenant->id, $late->id, $this->actor);
    $this->get(route('dormitory.permits.verify', ['token' => dmyToken($late)]))->assertInertia(fn (Assert $page) => $page->where('permit.state', 'TIDAK_BERLAKU'));

    $this->get('/cek/izin/'.str_repeat('a', 32))->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('permit', null));
    $this->get('/cek/izin/bukan-kode')->assertNotFound();
});

test('kios asrama: santri yang sedang keluar tercatat kembali otomatis, Izin berganti Hadir', function () {
    dmyPermit($this, 'Ahmad', 'PULANG', '2026-11-30T09:00', '2026-12-02T17:00', departAt: '2026-11-30 09:00');

    // Subuh 1 Des: Budi menempel lebih dulu → Ahmad (sedang izin) tercatat Izin.
    expect(dmyTap($this, '04DD000002', '2026-12-01 04:10')['result'])->toBe('MASUK')
        ->and(dmyStatuses($this->room['A-101'], $this->kind['Subuh']))->toMatchArray(['Ahmad' => 'I', 'Budi' => 'H']);

    // Ahmad kembali dan menempel kartu saat Subuh masih buka.
    $tap = dmyTap($this, '04DD000001', '2026-12-01 05:00');
    expect($tap['result'])->toBe('MASUK')
        ->and($tap['message'])->toBe('Selamat datang kembali, izin pulang selesai. Hadir absen Subuh · kamar A-101.')
        ->and(dmyStatuses($this->room['A-101'], $this->kind['Subuh']))->toMatchArray(['Ahmad' => 'H']);

    $permit = Permit::query()->where('membership_id', $this->person['Ahmad'])->sole();
    expect($permit->status->value)->toBe('KEMBALI')
        ->and($permit->returned_by)->toBeNull()
        ->and($permit->returned_at?->toIso8601String())->toBe('2026-11-30T22:00:00+00:00');
    expect(DB::table('audit_logs')->where('action', 'dormitory.permit_returned')->whereNull('actor_user_id')->exists())->toBeTrue();

    // Tap berikutnya biasa saja.
    expect(dmyTap($this, '04DD000001', '2026-12-01 05:10')['message'])->toStartWith('Sudah tercatat hadir absen Subuh');
});

test('kios asrama: kembali di luar jam absen tetap tercatat; tanpa izin keluar tetap ditolak seperti biasa', function () {
    dmyPermit($this, 'Eko', 'KELUAR', '2026-11-30T09:00', '2026-11-30T12:00', departAt: '2026-11-30 09:00');

    $tap = dmyTap($this, '04DD000004', '2026-11-30 11:30');
    expect($tap['result'])->toBe('MASUK')
        ->and($tap['message'])->toBe('Selamat datang kembali, izin keluar selesai. Di luar jam absen. Absen berikutnya: Malam 20.00–21.00.');
    expect(Permit::query()->sole()->status->value)->toBe('KEMBALI');

    // Tidak sedang izin: penolakan biasa.
    expect(dmyTap($this, '04DD000004', '2026-11-30 11:40'))->toMatchArray(['result' => 'DITOLAK', 'message' => 'Di luar jam absen. Absen berikutnya: Malam 20.00–21.00.']);
});
