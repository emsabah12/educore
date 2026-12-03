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
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kelebihan muatan darurat dengan izin khusus (PRD-010 DM-13, OD-DA-19 s.d. OD-DA-22).
 *
 * Selasa 1 Des 2026 09.00. Gedung A putra: A-101 (4 bed; Ahmad, Budi, pengawas Ustadz Hasan) dan A-102 (khusus santri,
 * tinggal 1 bed tersedia, dipakai Eko → penuh). Fajar & Hadi santri putra tanpa kamar, Gita santri putri. Pengurus
 * (Pengurus Asrama) mengajukan, Kepala (Kepala Asrama) menyetujui.
 */

beforeEach(function () {
    dmcAt($this, '2026-12-01 09:00');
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

    foreach (['Ahmad' => 'L', 'Budi' => 'L', 'Eko' => 'L', 'Fajar' => 'L', 'Gita' => 'P', 'Hadi' => 'L'] as $name => $gender) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => $gender, 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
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

    // A-102 penuh: 3 dari 4 bed rusak, tinggal 1 bed (dipakai Eko).
    $ekoBed = DB::table('dm_placements')->where('membership_id', $this->member['Eko'])->value('bed_id');
    DB::table('dm_beds')->where('room_id', $this->room['A-102'])->whereNot('id', $ekoBed)
        ->update(['status' => 'TIDAK_TERSEDIA', 'unavailable_reason' => 'RUSAK']);

    $this->flushSession();
});

function dmcAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

/**
 * @param  array<string, string>  $data
 */
function dmcRequest(mixed $test, User $user, string $name, array $data = []): mixed
{
    return $test->actingAs($user)->post(route('dormitory.overflow.store'), array_merge([
        'kind' => 'TEMPATKAN', 'room_id' => $test->room['A-102'], 'membership_id' => $test->member[$name], 'placement_id' => '',
        'category' => 'KESEHATAN', 'reason' => 'Kamar lain sedang diperbaiki, perlu tempat sementara', 'until' => '2026-12-15',
    ], $data));
}

function dmcOpen(mixed $test, string $name): string
{
    return (string) DB::table('dm_overflow_requests')->where('membership_id', $test->member[$name])->where('status', 'DIAJUKAN')->value('id');
}

function dmcActive(mixed $test, string $name): object
{
    return DB::table('dm_placements')->where('membership_id', $test->member[$name])->where('status', 'AKTIF')->sole();
}

test('tempatkan melebihi kapasitas: diajukan pengurus, disetujui kepala, tanpa bed/loker; aturan lain tetap', function () {
    // Penempatan biasa ke kamar penuh tetap ditolak.
    $this->actingAs($this->pengurus)->post(route('dormitory.placements.store', ['room' => $this->room['A-102']]), [
        'membership_id' => $this->member['Fajar'], 'category' => 'PENGHUNI', 'mode' => 'langsung', 'date' => '2026-12-01',
    ])->assertSessionHasErrors();

    // Pengaman pengajuan.
    dmcRequest($this, $this->kepala, 'Fajar')->assertForbidden();
    dmcRequest($this, $this->pengurus, 'Fajar', ['until' => '2027-01-05'])->assertSessionHasErrors(['until' => 'Tanggal batas antara hari ini dan 30 hari ke depan.']);
    dmcRequest($this, $this->pengurus, 'Fajar', ['reason' => 'darurat'])->assertSessionHasErrors(['reason' => 'Tulis alasan 10–500 karakter.']);
    dmcRequest($this, $this->pengurus, 'Gita')->assertSessionHasErrors(['membership_id' => 'Kamar A-102 untuk putra, sedangkan Gita putri.']);
    dmcRequest($this, $this->pengurus, 'Ahmad')->assertSessionHasErrors('membership_id');

    dmcRequest($this, $this->pengurus, 'Fajar')->assertRedirect()->assertSessionHasNoErrors();
    dmcRequest($this, $this->pengurus, 'Fajar')->assertSessionHasErrors(['membership_id' => 'Santri ini sudah punya pengajuan kelebihan muatan yang menunggu persetujuan.']);
    $request = dmcOpen($this, 'Fajar');

    $this->actingAs($this->kepala)->get(route('dormitory.overflow.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dormitory/overflow')
            ->where('counts.menunggu', 1)
            ->where('requests.data.0.name', 'Fajar')
            ->where('requests.data.0.can_decide', true)
            ->where('canRequest', false));
    $this->actingAs($this->pengurus)->get(route('dormitory.overflow.index'))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.can_decide', false)->where('requests.data.0.can_cancel', true));
    $this->actingAs($this->pengurus)->post(route('dormitory.overflow.approve', ['overflow' => $request]))->assertForbidden();

    // Admin Yayasan yang mengajukan sendiri tidak bisa menyetujui pengajuannya.
    dmcRequest($this, $this->admin, 'Hadi')->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('dormitory.overflow.approve', ['overflow' => dmcOpen($this, 'Hadi')]))
        ->assertSessionHasErrors(['form' => 'Pengaju tidak bisa menyetujui pengajuannya sendiri. Minta Kepala Asrama lain.']);

    $this->actingAs($this->kepala)->post(route('dormitory.overflow.approve', ['overflow' => $request]), ['note' => 'Sementara'])->assertSessionHasNoErrors();
    $placement = dmcActive($this, 'Fajar');
    expect($placement->room_id)->toBe($this->room['A-102'])
        ->and($placement->bed_id)->toBeNull()
        ->and(substr((string) $placement->overflow_until, 0, 10))->toBe('2026-12-15')
        ->and(DB::table('dm_overflow_requests')->where('id', $request)->value('status'))->toBe('DISETUJUI');

    // Kamar kini kelebihan muatan; santri bertanda di daftar penghuni kamar.
    $this->actingAs($this->pengurus)->get(route('dormitory.rooms.show', ['room' => $this->room['A-102']]))
        ->assertInertia(fn (Assert $page) => $page->where('over_capacity', true)
            ->where('holders', fn ($rows) => collect($rows)->firstWhere('name', 'Fajar')['overflow_until'] === '2026-12-15'));

    // Belum ada slot biasa → belum bisa diberi bed; bed diperbaiki → bisa, dan tanda hilang.
    $resources = route('dormitory.placements.resources', ['placement' => $placement->id]);
    $this->actingAs($this->pengurus)->post($resources, [])->assertSessionHasErrors(['form' => 'Kamar A-102 masih penuh (1 dari 1). Santri ini tetap kelebihan muatan darurat sampai ada slot kosong.']);
    $broken = DB::table('dm_beds')->where('room_id', $this->room['A-102'])->where('status', 'TIDAK_TERSEDIA')->orderBy('code')->value('id');
    DB::table('dm_beds')->where('id', $broken)->update(['status' => 'TERSEDIA', 'unavailable_reason' => null]);
    $this->actingAs($this->pengurus)->post($resources, [])->assertSessionHasNoErrors();
    $placement = dmcActive($this, 'Fajar');
    expect($placement->overflow_until)->toBeNull()->and($placement->bed_id)->not->toBeNull();
    $this->actingAs($this->pengurus)->get(route('dormitory.overflow.index', ['tab' => 'riwayat']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data', fn ($rows) => collect($rows)->firstWhere('name', 'Fajar')['state'] === 'SELESAI'));

    $audit = DB::table('audit_logs')->where('action', 'like', 'dormitory.overflow_%')->pluck('changes')->implode(' ');
    expect($audit)->toContain('Fajar')->not->toContain('sedang diperbaiki')->not->toContain('Sementara');
});

test('pindah santri ke kamar penuh, maks. 2 per kamar, kartu lewat batas; tolak & batal', function () {
    $ahmad = dmcActive($this, 'Ahmad');
    dmcRequest($this, $this->pengurus, 'Ahmad', ['kind' => 'PINDAH', 'placement_id' => $ahmad->id])->assertSessionHasNoErrors();
    $this->actingAs($this->kepala)->post(route('dormitory.overflow.approve', ['overflow' => dmcOpen($this, 'Ahmad')]))->assertSessionHasNoErrors();

    expect(DB::table('dm_placements')->where('id', $ahmad->id)->value('end_reason'))->toBe('MUTASI')
        ->and(dmcActive($this, 'Ahmad')->room_id)->toBe($this->room['A-102']);

    // Penolakan wajib alasan; pembatalan hanya oleh pengaju.
    dmcRequest($this, $this->pengurus, 'Fajar')->assertSessionHasNoErrors();
    $fajar = dmcOpen($this, 'Fajar');
    $this->actingAs($this->kepala)->post(route('dormitory.overflow.reject', ['overflow' => $fajar]), ['note' => ''])->assertSessionHasErrors(['note' => 'Tulis alasan penolakan (5–300 karakter).']);
    $this->actingAs($this->kepala)->post(route('dormitory.overflow.cancel', ['overflow' => $fajar]))->assertSessionHasErrors(['form' => 'Hanya pengaju yang bisa membatalkan pengajuan ini.']);
    $this->actingAs($this->pengurus)->post(route('dormitory.overflow.cancel', ['overflow' => $fajar]))->assertSessionHasNoErrors();

    dmcRequest($this, $this->pengurus, 'Fajar')->assertSessionHasNoErrors();
    $this->actingAs($this->kepala)->post(route('dormitory.overflow.approve', ['overflow' => dmcOpen($this, 'Fajar')]))->assertSessionHasNoErrors();

    // Kamar sudah menampung 2 santri kelebihan muatan.
    dmcRequest($this, $this->pengurus, 'Hadi')->assertSessionHasErrors(['room_id' => 'Kamar A-102 sudah menampung 2 santri kelebihan muatan darurat (maks. 2).']);

    dmcRequest($this, $this->pengurus, 'Budi', ['kind' => 'PINDAH', 'placement_id' => dmcActive($this, 'Budi')->id, 'room_id' => $this->room['A-101']])
        ->assertSessionHasErrors(['room_id' => 'Kamar tujuan sama dengan kamar sekarang.']);

    // Lewat batas: tanda & kartu Beranda, tanpa tindakan otomatis.
    dmcAt($this, '2026-12-16 08:00');
    $this->actingAs($this->pengurus)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'dormitory.overflow_overdue')['value'] === 2));
    $this->actingAs($this->pengurus)->get(route('dormitory.overflow.index', ['tab' => 'berjalan']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.lewat', 2)->where('requests.data.0.overdue', true));
    expect(dmcActive($this, 'Fajar')->status)->toBe('AKTIF');
});
