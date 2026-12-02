<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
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
 * Izin keluar/pulang santri (PRD-010 DM-9a).
 *
 * Selasa 1 Des 2026 09.00. "Asrama Putra Unit 1" → A-101 (santri + pengawas: Ahmad, Budi, pengawas Ustadz Hasan) dan
 * A-102 (Eko). Akun `guru` = wali kamar A-101. Pengurus (Pengurus Asrama) dan Kepala (Kepala Asrama) di PONPES-U1.
 * Jenis absen Subuh 04.00–05.30.
 */

beforeEach(function () {
    dmzAt($this, '2026-12-01 09:00');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $ponpes = CoreFixtures::node($this->tenant, 'PONPES-U1');

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => $ponpes->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $this->room = [];

    foreach ([['A-101', 'SANTRI_PENGAWAS'], ['A-102', 'KHUSUS_SANTRI']] as [$code, $composition]) {
        $this->post(route('dormitory.rooms.store', ['building' => (string) DB::table('dm_buildings')->value('id')]), array_filter([
            'code' => $code, 'capacity_basis' => 'BED', 'composition' => $composition, 'supervisor_slots' => $composition === 'SANTRI_PENGAWAS' ? '1' : null,
        ]))->assertSessionHasNoErrors();
        $room = Room::query()->where('code', $code)->sole();
        $this->post(route('dormitory.resources.store', ['room' => $room->id]), ['kind' => 'bed', 'prefix' => 'B', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();
        $this->room[$code] = $room->id;
    }

    $this->member = [];

    foreach (['Ahmad', 'Budi', 'Eko'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $this->member[$name] = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.membership_id');
    }

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = fn (string $name, ?string $membershipId) => app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membershipId, name: $name, gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $this->member['Hasan'] = $employee('Ustadz Hasan', null)->membership_id;
    $this->guru = DevAccounts::user('guru');
    $guruMembership = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->value('id');
    $employee('Wali', $guruMembership);

    foreach ([['Ahmad', 'A-101', 'PENGHUNI'], ['Budi', 'A-101', 'PENGHUNI'], ['Hasan', 'A-101', 'PENGAWAS'], ['Eko', 'A-102', 'PENGHUNI']] as [$name, $room, $category]) {
        $this->post(route('dormitory.placements.store', ['room' => $this->room[$room]]), [
            'membership_id' => $this->member[$name], 'category' => $category, 'mode' => 'langsung', 'date' => '2026-11-20',
        ])->assertSessionHasNoErrors();
    }

    $this->post(route('dormitory.supervisors.store', ['room' => $this->room['A-101']]), ['membership_id' => $guruMembership, 'date' => '2026-11-20'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $dorm->id]), ['name' => 'Subuh', 'open_from' => '04:00', 'open_until' => '05:30'])->assertSessionHasNoErrors();
    $this->subuh = (string) AttendanceKind::query()->value('id');

    foreach (['pengurus' => 'pengurus-asrama', 'kepala' => 'kepala-asrama'] as $key => $role) {
        $this->{$key} = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->{$key}, $this->tenant), $ponpes), $role);
    }

    $this->flushSession();
});

function dmzAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function dmzPlacement(string $membershipId): string
{
    return (string) Placement::query()->where('membership_id', $membershipId)->where('status', 'AKTIF')->value('id');
}

/**
 * @param  array<string, string>  $data
 */
function dmzRequest(mixed $test, User $user, string $membershipId, array $data = []): mixed
{
    return $test->actingAs($user)->post(route('dormitory.permits.store'), array_merge([
        'placement_id' => dmzPlacement($membershipId), 'kind' => 'KELUAR', 'purpose' => 'Berobat ke klinik', 'destination' => 'Klinik Sehat',
        'planned_out' => '2026-12-01T10:00', 'planned_return' => '2026-12-01T13:00',
    ], $data));
}

test('alur izin: dicatat pengurus, disetujui kepala (bukan pencatat), berangkat, kembali terlambat', function () {
    // Aturan isian.
    dmzRequest($this, $this->pengurus, $this->member['Ahmad'], ['planned_return' => '2026-12-02T08:00'])
        ->assertSessionHasErrors(['planned_return' => 'Izin keluar harus kembali di hari yang sama. Pakai izin pulang untuk menginap.']);
    dmzRequest($this, $this->pengurus, $this->member['Ahmad'], ['kind' => 'PULANG', 'planned_return' => '2027-01-15T08:00'])
        ->assertSessionHasErrors(['planned_return' => 'Izin pulang paling lama 30 hari.']);
    dmzRequest($this, $this->pengurus, $this->member['Ahmad'], ['planned_out' => '2026-11-30T10:00', 'planned_return' => '2026-11-30T12:00'])
        ->assertSessionHasErrors(['planned_out' => 'Rencana keluar tidak boleh sebelum hari ini.']);
    dmzRequest($this, $this->pengurus, $this->member['Hasan'])->assertSessionHasErrors(['placement_id' => 'Izin hanya untuk santri, bukan pengawas.']);
    dmzRequest($this, $this->pengurus, $this->member['Ahmad'], ['purpose' => ' '])->assertSessionHasErrors('purpose');

    dmzRequest($this, $this->pengurus, $this->member['Ahmad'])->assertRedirect()->assertSessionHasNoErrors();
    $permit = Permit::query()->sole();
    expect($permit->status->value)->toBe('MENUNGGU')
        ->and($permit->planned_out_at->toIso8601String())->toBe('2026-12-01T03:00:00+00:00');
    dmzRequest($this, $this->pengurus, $this->member['Ahmad'])->assertSessionHasErrors(['form' => 'Santri ini masih punya izin yang belum selesai. Selesaikan atau batalkan dulu.']);

    // Pengurus tidak bisa menyetujui; kepala bisa.
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.approve', ['permit' => $permit->id]))->assertForbidden();
    $this->actingAs($this->kepala)->post(route('dormitory.permits.depart', ['permit' => $permit->id]))->assertForbidden();
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit->id]), ['note' => 'Hati-hati'])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->pengurus)->get(route('dormitory.permits.index', ['tab' => 'berjalan']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('permits.data.0.status', 'DISETUJUI')
            ->where('permits.data.0.can_depart', true)
            ->where('permits.data.0.can_approve', false)
            ->where('permits.data.0.decided_by_name', $this->kepala->person->name));

    dmzAt($this, '2026-12-01 10:05');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit->id]))->assertRedirect()->assertSessionHasNoErrors();
    dmzAt($this, '2026-12-01 13:30');
    $this->actingAs($this->pengurus)->get(route('dormitory.permits.index'))
        ->assertInertia(fn (Assert $page) => $page->where('permits.data.0.overdue', true)->where('counts.overdue', 1));
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.return', ['permit' => $permit->id]))->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->pengurus)->get(route('dormitory.permits.index', ['tab' => 'riwayat']))
        ->assertInertia(fn (Assert $page) => $page->where('permits.data.0.status', 'KEMBALI')->where('permits.data.0.late', true)->where('permits.data.0.overdue', false));

    // Admin Yayasan yang mencatat tidak bisa menyetujui izinnya sendiri.
    dmzRequest($this, $this->admin, $this->member['Eko'])->assertSessionHasNoErrors();
    $own = Permit::query()->where('membership_id', $this->member['Eko'])->sole();
    $this->actingAs($this->admin)->post(route('dormitory.permits.approve', ['permit' => $own->id]))
        ->assertSessionHasErrors(['form' => 'Izin yang Anda catat sendiri tidak bisa Anda setujui. Minta Kepala Asrama lain.']);
    $this->actingAs($this->kepala)->post(route('dormitory.permits.reject', ['permit' => $own->id]), ['note' => ''])->assertSessionHasErrors(['note' => 'Tulis alasan penolakan.']);
    $this->actingAs($this->kepala)->post(route('dormitory.permits.reject', ['permit' => $own->id]), ['note' => 'Jadwal ujian'])->assertSessionHasNoErrors();

    $audit = DB::table('audit_logs')->where('action', 'like', 'dormitory.permit_%')->pluck('changes')->implode(' ');
    expect(DB::table('audit_logs')->where('action', 'like', 'dormitory.permit_%')->count())->toBe(6)
        ->and($audit)->not->toContain('Berobat')->and($audit)->not->toContain('Klinik');
});

test('selama izin berjalan, absen asrama santri itu otomatis Izin (juga di sesi dari kios)', function () {
    dmzRequest($this, $this->pengurus, $this->member['Budi'], ['kind' => 'PULANG', 'planned_out' => '2026-12-01T10:00', 'planned_return' => '2026-12-03T17:00', 'pickup_name' => 'Pak Slamet', 'pickup_relation' => 'Ayah'])
        ->assertSessionHasNoErrors();
    $permit = Permit::query()->sole();
    expect($permit->pickup_name)->toBe('Pak Slamet');
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit->id]))->assertSessionHasNoErrors();
    dmzAt($this, '2026-12-01 10:10');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit->id]))->assertSessionHasNoErrors();

    $sheet = fn (string $date) => $this->actingAs($this->admin)->get(route('dormitory.attendance.sheet', ['room' => $this->room['A-101'], 'jenis' => $this->subuh, 'tanggal' => $date]));

    // 1 Des: berangkat 10.10, sesudah Subuh tutup → tidak tercakup. 2 Des: tercakup.
    dmzAt($this, '2026-12-02 09:00');
    $sheet('2026-12-01')->assertInertia(fn (Assert $page) => $page->where('sheet.rows.1.name', 'Budi')->where('sheet.rows.1.permit', null)->where('sheet.rows.1.status', 'H'));
    $sheet('2026-12-02')->assertInertia(fn (Assert $page) => $page->where('sheet.rows.1.permit', 'Izin pulang')->where('sheet.rows.1.status', 'I')->where('sheet.rows.0.status', 'H'));

    // Kembali 3 Des pukul 04.30 (sudah Subuh dibuka) → 3 Des masih Izin; pukul 03.00 → sudah hadir.
    dmzAt($this, '2026-12-03 03:00');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.return', ['permit' => $permit->id]))->assertSessionHasNoErrors();
    dmzAt($this, '2026-12-03 09:00');
    $sheet('2026-12-03')->assertInertia(fn (Assert $page) => $page->where('sheet.rows.1.permit', null));

    // Simpan absen 2 Des: Budi tersimpan Izin.
    $entries = [];

    foreach (['Ahmad' => 'H', 'Budi' => 'I', 'Hasan' => 'H'] as $name => $status) {
        $entries[(string) Placement::query()->where('membership_id', $this->member[$name])->value('id')] = ['status' => $status, 'note' => ''];
    }

    $this->actingAs($this->admin)->post(route('dormitory.attendance.save', ['room' => $this->room['A-101']]), ['kind' => $this->subuh, 'date' => '2026-12-02', 'entries' => $entries])
        ->assertRedirect()->assertSessionHasNoErrors();
});

test('wali kamar mencatat & mengurus izin santri kamarnya dari Kamar saya; tidak untuk kamar lain', function () {
    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');

    dmzRequest($this, $this->guru, $this->member['Ahmad'])->assertRedirect()->assertSessionHasNoErrors();
    dmzRequest($this, $this->guru, $this->member['Eko'])->assertNotFound();
    $permit = Permit::query()->sole();

    $this->actingAs($this->guru)->get(route('dormitory.my-rooms.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("permits.{$this->member['Ahmad']}.status", 'MENUNGGU')
            ->where("permits.{$this->member['Ahmad']}.can_approve", false)
            ->where("permits.{$this->member['Ahmad']}.can_cancel", true)
            ->where('permitOptions.homeMaxDays', 30));
    $this->actingAs($this->guru)->getJson(route('dormitory.permits.candidates', ['q' => 'ek']))->assertOk()->assertExactJson([]);
    $this->actingAs($this->guru)->post(route('dormitory.permits.approve', ['permit' => $permit->id]))->assertForbidden();
    $this->actingAs($this->guru)->get(route('dormitory.permits.index'))->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit->id]))->assertSessionHasNoErrors();
    $this->actingAs($this->kepala)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->contains(fn ($card) => $card['key'] === 'dormitory.permits_pending' && $card['value'] === 0)));

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    dmzAt($this, '2026-12-01 10:00');
    $this->actingAs($this->guru)->post(route('dormitory.permits.depart', ['permit' => $permit->id]))->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->guru)->post(route('dormitory.permits.return', ['permit' => $permit->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect(Permit::query()->sole()->status->value)->toBe('KEMBALI');

    // Operator Akademik tanpa izin asrama.
    $operator = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($operator, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MA')), 'operator-akademik');
    $this->flushSession();
    $this->actingAs($operator)->get(route('dormitory.permits.index'))->assertForbidden();
    $this->actingAs($operator)->post(route('dormitory.permits.cancel', ['permit' => $permit->id]))->assertNotFound();
});
