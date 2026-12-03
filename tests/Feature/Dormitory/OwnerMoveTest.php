<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Attendance\AttendanceKiosks;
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
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Pindah asrama ke lembaga pemilik lain (PRD-010 DM-14, OD-DA-23 s.d. OD-DA-26).
 *
 * Asrama Putra Unit 1 (pemilik Unit 1): A-101 (Ahmad, Budi, pengawas Ustadz Hasan), A-102 (Eko). Santri terdaftar di
 * MA Unit 1, jadi di pemilik baru Unit 2 ketiganya akan bertanda Perlu ditinjau. Pengurus & Kepala Asrama hanya di Unit 1.
 */

beforeEach(function () {
    dmtAt($this, '2026-12-01 09:00');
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

    $this->u1 = $ponpes->id;
    $this->u2 = CoreFixtures::node($this->tenant, 'PONPES-U2')->id;
    $this->dorm = (string) DB::table('dm_dormitories')->where('code', 'ASR-U1')->value('id');

    $this->flushSession();
});

function dmtAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function dmtPlacement(string $membershipId): string
{
    return (string) Placement::query()->where('membership_id', $membershipId)->where('status', 'AKTIF')->value('id');
}

function dmtType(string $organizationId, string $name): ?string
{
    $id = DB::table('dm_violation_types')->where('organization_id', $organizationId)->where('name', $name)->value('id');

    return $id === null ? null : (string) $id;
}

test('pindah pemilik: seluruh data ikut, jenis pelanggaran disalin, penghuni bertanda, pengajuan menunggu memblokir', function () {
    // Data di berbagai tabel: pelanggaran, kios asrama, izin yang menunggu.
    $this->actingAs($this->admin)->post(route('dormitory.violation-types.samples', ['organization' => $this->u1]))->assertSessionHasNoErrors();
    // Unit 2 sudah punya asrama lain beserta katalognya.
    $this->actingAs($this->admin)->post(route('dormitory.dormitories.store'), ['organization_id' => $this->u2, 'code' => 'ASR-U2', 'name' => 'Asrama Unit 2'])->assertRedirect();
    $this->actingAs($this->admin)->post(route('dormitory.violation-types.store', ['organization' => $this->u2]), [
        'name' => 'berkelahi', 'category' => 'BERAT', 'points' => '35',
    ])->assertRedirect()->assertSessionHasNoErrors();

    foreach (['Berkelahi', 'Mencuri'] as $type) {
        $this->actingAs($this->pengurus)->post(route('dormitory.violations.store'), [
            'placement_id' => dmtPlacement($this->member['Ahmad']), 'type_id' => dmtType($this->u1, $type), 'date' => '2026-12-01', 'note' => 'Kronologi',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    app(AttendanceKiosks::class)->create($this->tenant->id, $this->u1, 'Kios asrama', null, AttendanceKiosks::MODE_DORMITORY, $this->dorm);
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.store'), [
        'placement_id' => dmtPlacement($this->member['Budi']), 'kind' => 'KELUAR', 'purpose' => 'Berobat ke klinik',
        'planned_out' => '2026-12-01T10:00', 'planned_return' => '2026-12-01T13:00',
    ])->assertSessionHasNoErrors();

    // Hak: pengurus Unit 1 tidak mengelola Unit 2 (404), Kepala Asrama tidak mengelola fasilitas (403).
    $preview = route('dormitory.dormitories.move-preview', ['dormitory' => $this->dorm, 'lembaga' => $this->u2]);
    $this->actingAs($this->pengurus)->getJson($preview)->assertNotFound();
    $this->actingAs($this->kepala)->getJson($preview)->assertForbidden();
    $this->actingAs($this->admin)->get(route('dormitory.dormitories.show', ['dormitory' => $this->dorm]))
        ->assertInertia(fn (Assert $page) => $page->where('ownerMove.targets', fn ($rows) => collect($rows)->pluck('value')->contains($this->u2)
            && ! collect($rows)->pluck('value')->contains($this->u1)));

    $this->actingAs($this->admin)->getJson($preview)->assertOk()->assertJson([
        'blockers' => ['1 izin santri menunggu persetujuan (menu Perizinan)'],
        'buildings' => 1, 'rooms' => 2, 'residents' => 4, 'review' => 3, 'types_matched' => 1, 'types_created' => 1, 'kiosks' => 1,
    ]);
    $this->actingAs($this->admin)->getJson(route('dormitory.dormitories.move-preview', ['dormitory' => $this->dorm, 'lembaga' => $this->u1]))
        ->assertStatus(422)->assertJson(['message' => 'Asrama ini sudah milik Unit 1.']);

    $move = route('dormitory.dormitories.move', ['dormitory' => $this->dorm]);
    $this->actingAs($this->admin)->post($move, ['organization_id' => $this->u2, 'reason' => 'Reorganisasi unit'])
        ->assertSessionHasErrors(['form' => 'Belum bisa dipindah: 1 izin santri menunggu persetujuan (menu Perizinan).']);
    $this->actingAs($this->admin)->post($move, ['organization_id' => $this->u2, 'reason' => 'ok'])
        ->assertSessionHasErrors(['reason' => 'Tulis alasan pemindahan (5–300 karakter).']);

    $permit = (string) DB::table('dm_permits')->value('id');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.cancel', ['permit' => $permit]), ['reason' => 'Tidak jadi berangkat'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post($move, ['organization_id' => $this->u2, 'reason' => 'Reorganisasi unit'])
        ->assertRedirect(route('dormitory.dormitories.show', ['dormitory' => $this->dorm, 'tab' => 'pengaturan']))
        ->assertSessionHasNoErrors();

    // Semua tabel ber-dormitory_id kini milik Unit 2; tidak ada sisa Unit 1.
    foreach (['dm_dormitories' => 'id', 'dm_buildings' => 'dormitory_id', 'dm_rooms' => 'dormitory_id', 'dm_placements' => 'dormitory_id', 'dm_room_supervisors' => 'dormitory_id',
        'dm_permits' => 'dormitory_id', 'dm_violations' => 'dormitory_id', 'dm_attendance_kinds' => 'dormitory_id', 'attendance_kiosks' => 'dormitory_id'] as $table => $column) {
        expect(DB::table($table)->where($column, $this->dorm)->where('organization_id', $this->u1)->exists())->toBeFalse($table)
            ->and(DB::table($table)->where($column, $this->dorm)->where('organization_id', $this->u2)->exists())->toBeTrue($table);
    }

    expect(DB::table('dm_beds')->where('organization_id', $this->u1)->exists())->toBeFalse();

    // Jenis pelanggaran: "berkelahi" dicocokkan (nama sama, huruf beda), "Mencuri" dibuat nonaktif; poin tersalin tetap.
    $types = DB::table('dm_violations as v')->join('dm_violation_types as t', 't.id', '=', 'v.type_id')->orderBy('v.type_name')->get(['t.name', 't.is_active', 't.organization_id', 'v.points']);
    expect($types->pluck('name')->all())->toBe(['berkelahi', 'Mencuri'])
        ->and($types->pluck('organization_id')->unique()->all())->toBe([$this->u2])
        ->and($types->pluck('is_active')->all())->toBe([true, false])
        ->and($types->pluck('points')->all())->toBe([40, 50])
        ->and(dmtType($this->u1, 'Mencuri'))->not->toBeNull();

    // Pengurus Unit 1 tidak lagi melihat asrama ini; riwayat pemilik tampil bagi admin.
    $this->actingAs($this->pengurus)->get(route('dormitory.dormitories.show', ['dormitory' => $this->dorm]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('dormitory.dormitories.show', ['dormitory' => $this->dorm]))
        ->assertInertia(fn (Assert $page) => $page->where('dormitory.organization', 'Unit 2')
            ->where('ownerHistory.0.from', 'Unit 1')->where('ownerHistory.0.to', 'Unit 2')->where('ownerHistory.0.reason', 'Reorganisasi unit'));

    $audit = DB::table('audit_logs')->where('action', 'dormitory.owner_changed')->sole();
    expect($audit->organization_id)->toBe($this->u2)
        ->and((string) $audit->changes)->toContain('"perlu_ditinjau": 3')->not->toContain('Reorganisasi');

    // Database tetap menjaga rantai pemilik: mengubah pemilik asrama saja (tanpa turunannya) ditolak.
    expect(fn () => DB::transaction(fn () => DB::table('dm_dormitories')->where('id', $this->dorm)->update(['organization_id' => $this->u1])))
        ->toThrow(QueryException::class);
});
