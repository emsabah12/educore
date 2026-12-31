<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Database\Seeders\HrLeaveTypeSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Leave\LeaveRequest;
use Modules\HR\Domain\Leave\LeaveType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Notifikasi cuti (PRD-016 NT-2). "Hari ini" Kamis 22 Okt 2026. `guru` = pegawai MA Unit 1; tahap lembaga `kepala.unit1`,
 * tahap SDM `admin.yayasan`.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00:00', BusinessClock::timezone()));
    Notification::fake();
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);
    $this->seed(HrLeaveTypeSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->guru = DevAccounts::user('guru');
    $this->kepala = DevAccounts::user('kepala.unit1');
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->annual = LeaveType::query()->withoutGlobalScope('tenant')->where('code', 'CUTI-TAHUNAN')->sole();
    lntEmployee($this, $this->guru, 'Guru');
});

function lntMember(mixed $test, User $user): string
{
    return (string) Membership::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('person_id', $user->person_id)->value('id');
}

function lntEmployee(mixed $test, User $user, string $name): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: lntMember($test, $user), name: $name, gender: Gender::Male,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: null, nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: CoreFixtures::node($test->tenant, 'U1-MA')->id,
        positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->id;
}

/**
 * @return list<string>
 */
function lntInbox(mixed $test, User $user): array
{
    return DB::table('user_notifications')->where('membership_id', lntMember($test, $user))->orderBy('created_at')->orderBy('id')->pluck('kind')->all();
}

function lntSubmit(mixed $test, User $user, ?string $workspace = null): LeaveRequest
{
    $test->flushSession();

    if ($workspace !== null) {
        DevAccounts::chooseWorkspace($test, $user, $workspace);
    }

    $test->actingAs($user)->post(route('hr.my-leave.store'), [
        'leave_type_id' => $test->annual->id, 'start_date' => '2026-10-26', 'end_date' => '2026-10-30', 'reason' => 'Kontrol rahasia ke dokter',
    ])->assertSessionHasNoErrors();
    $test->flushSession();

    return LeaveRequest::query()->withoutGlobalScope('tenant')->sole();
}

function lntDecide(mixed $test, User $user, LeaveRequest $leave, string $decision, ?string $note = null): void
{
    $test->actingAs($user)->post(route('hr.leave-approvals.decide', ['leave' => $leave->id]), array_filter(['decision' => $decision, 'note' => $note]))->assertSessionHasNoErrors();
    $test->flushSession();
}

test('cuti: diajukan → tahap lembaga; disetujui tahap 1 → tahap SDM; disetujui akhir → pegawai; tanpa jenis & alasan', function () {
    $leave = lntSubmit($this, $this->guru, 'U1-MA');
    expect(lntInbox($this, $this->kepala))->toBe(['hr.leave_pending'])->and(lntInbox($this, $this->guru))->toBe([]);
    $sdm = count(lntInbox($this, $this->admin));

    lntDecide($this, $this->kepala, $leave, 'setuju');
    expect(lntInbox($this, $this->kepala))->toHaveCount(1)
        ->and(lntInbox($this, $this->admin))->toHaveCount($sdm + 1)
        ->and(lntInbox($this, $this->guru))->toBe([]);

    lntDecide($this, $this->admin, $leave, 'setuju');
    expect(lntInbox($this, $this->guru))->toBe(['hr.leave_approved']);
    $row = DB::table('user_notifications')->where('kind', 'hr.leave_approved')->sole();
    expect($row->body)->toBe('Cuti Anda 26 Oktober 2026 s.d. 30 Oktober 2026 (5 hari kerja) sudah disetujui.')->and($row->path)->toBe('/cuti-saya')
        ->and(DB::table('user_notifications')->where(fn ($query) => $query->where('body', 'like', '%dokter%')->orWhere('body', 'like', '%'.$this->annual->name.'%'))->exists())->toBeFalse();
});

test('cuti ditolak: pegawai diberi tahu tanpa alasannya', function () {
    $leave = lntSubmit($this, $this->guru, 'U1-MA');
    lntDecide($this, $this->kepala, $leave, 'tolak', 'Jadwal ujian padat');
    expect(lntInbox($this, $this->guru))->toBe(['hr.leave_rejected'])
        ->and(DB::table('user_notifications')->where('body', 'like', '%ujian%')->exists())->toBeFalse();
});

test('kepala lembaga mengajukan sendiri: langsung ke tahap SDM, dirinya tidak diberi tahu; cuti yang dicatat Admin SDM sampai ke pegawainya', function () {
    lntEmployee($this, $this->kepala, 'Kepala');
    lntSubmit($this, $this->kepala);
    expect(lntInbox($this, $this->kepala))->toBe([])->and(lntInbox($this, $this->admin))->toBe(['hr.leave_pending']);

    $employee = (string) DB::table('hr_employees')->where('membership_id', lntMember($this, $this->guru))->value('id');
    $this->actingAs($this->admin)->post(route('hr.leaves.store'), [
        'employee_id' => $employee, 'leave_type_id' => $this->annual->id, 'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'reason' => 'Melapor lewat telepon',
    ])->assertSessionHasNoErrors();
    expect(lntInbox($this, $this->guru))->toBe(['hr.leave_approved'])
        ->and(DB::table('user_notifications')->where('kind', 'hr.leave_approved')->value('body'))->toBe('Cuti Anda 2 November 2026 (1 hari kerja) sudah disetujui.');
});

test('cuti yang sudah disetujui lalu dibatalkan Admin SDM: hanya pegawainya yang diberi tahu, tanpa alasannya', function () {
    $leave = lntSubmit($this, $this->guru, 'U1-MA');
    $cancel = fn () => $this->actingAs($this->admin)->post(route('hr.leaves.cancel', ['leave' => $leave->id]), ['reason' => 'Akreditasi mendadak']);

    // Belum disetujui: ditolak sistem, jadi tidak ada kabar.
    $cancel()->assertSessionHasErrors(['form']);
    lntDecide($this, $this->kepala, $leave, 'setuju');
    lntDecide($this, $this->admin, $leave, 'setuju');
    expect(lntInbox($this, $this->guru))->toBe(['hr.leave_approved']);

    $cancel()->assertSessionHasNoErrors();
    $this->flushSession();
    expect(lntInbox($this, $this->guru))->toBe(['hr.leave_approved', 'hr.leave_cancelled'])
        ->and(DB::table('user_notifications')->where('kind', 'hr.leave_cancelled')->sole()->body)
        ->toBe("Cuti Anda 26 Oktober 2026 s.d. 30 Oktober 2026 (5 hari kerja) yang sudah disetujui dibatalkan Admin SDM; jatahnya kembali.\nAlasannya ada di halaman Cuti saya.")
        ->and(DB::table('user_notifications')->where('body', 'like', '%Akreditasi%')->exists())->toBeFalse();

    // Alasannya memang terbaca di Cuti saya.
    DevAccounts::chooseWorkspace($this, $this->guru, 'U1-MA');
    $this->actingAs($this->guru)->get('/cuti-saya')->assertOk()->assertSee('Akreditasi mendadak');
});
