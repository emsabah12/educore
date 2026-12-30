<?php

use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotice;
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
 * Notifikasi email Asrama (PRD-010 DM-15). Selasa 1 Des 2026 09.00; asrama Unit 1 seperti PermitTest. Pengurus mencatat,
 * Kepala Asrama & Admin Yayasan menyetujui, guru = wali kamar A-101. Ahmad punya dua orang tua: ayah (berakun email)
 * dan ibu (akun tanpa email).
 */

beforeEach(function () {
    dmeAt($this, '2026-12-01 09:00');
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

    // Orang tua Ahmad: satu berakun email, satu hanya username (tanpa email).
    $this->ayah = dmeGuardian($this, 'Pak Ahmad', 'ayah@contoh.test');
    $this->ibu = dmeGuardian($this, 'Bu Ahmad', null);
    $this->u1 = $ponpes->id;
    Notification::fake();

    $this->flushSession();
});

function dmeAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function dmeGuardian(mixed $test, string $name, ?string $email): User
{
    $user = User::factory()->create(['email' => $email ?? 'tmp-'.Str::random(6).'@contoh.test']);

    if ($email === null) {
        DB::table('users')->where('id', $user->id)->update(['username' => 'ortu'.Str::lower(Str::random(6)), 'email' => null]);
    }

    DB::table('persons')->where('id', $user->person_id)->update(['name' => $name]);
    $membership = CoreFixtures::member($user, $test->tenant);
    DB::table('ac_student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $test->tenant->id,
        'student_id' => (string) DB::table('ac_students')->where('membership_id', $test->member['Ahmad'])->value('id'),
        'guardian_membership_id' => $membership->id, 'relation' => $email === null ? 'IBU' : 'AYAH', 'is_primary_contact' => $email !== null,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $user->fresh() ?? $user;
}

/**
 * Email yang terkirim sejak Notification::fake() terakhir: [alamat, subjek, isi].
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function dmeMails(): array
{
    $mails = [];

    try {
        Notification::assertSentOnDemand(EmailNotice::class, function (EmailNotice $notice, array $channels, AnonymousNotifiable $notifiable) use (&$mails): bool {
            $mails[] = [(string) array_key_first($notifiable->routes['mail']), $notice->message->subject, implode(' ', $notice->message->lines)];

            return true;
        });
    } catch (Throwable) {
        // Belum ada email.
    }

    return $mails;
}

/**
 * @return list<string>
 */
function dmeTo(string $subjectPart): array
{
    $to = [];

    foreach (dmeMails() as [$email, $subject]) {
        if (str_contains($subject, $subjectPart)) {
            $to[] = $email;
        }
    }

    sort($to);

    return $to;
}

function dmePermit(mixed $test, string $name, array $data = []): string
{
    $placement = (string) Placement::query()->where('membership_id', $test->member[$name])->where('status', 'AKTIF')->value('id');
    $test->actingAs($test->pengurus)->post(route('dormitory.permits.store'), array_merge([
        'placement_id' => $placement, 'kind' => 'KELUAR', 'purpose' => 'Berobat ke klinik rahasia', 'destination' => 'Klinik Sehat',
        'planned_out' => '2026-12-01T10:00', 'planned_return' => '2026-12-01T13:00',
    ], $data))->assertRedirect()->assertSessionHasNoErrors();

    return (string) DB::table('dm_permits')->where('membership_id', $test->member[$name])->latest('created_at')->value('id');
}

test('izin: penyetuju & orang tua menerima email per kejadian; tanpa email dilewati; bisa dimatikan; isi tanpa keperluan', function () {
    $approvers = [$this->admin->email, $this->kepala->email];
    sort($approvers);

    $permit = dmePermit($this, 'Ahmad');
    expect(dmeTo('menunggu persetujuan'))->toBe($approvers);
    [, $subject, $body] = dmeMails()[0];
    expect($subject)->toBe('Izin keluar Ahmad menunggu persetujuan')
        ->and($body)->toContain('Asrama Putra Unit 1, kamar A-101')->toContain('1 Desember 2026 10.00')
        ->not->toContain('Berobat')->not->toContain('Klinik');

    // Disetujui → berangkat → kembali: tiap kejadian satu email ke orang tua berakun email saja.
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit]))->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit]))->assertSessionHasNoErrors();
    dmeAt($this, '2026-12-01 12:15');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.return', ['permit' => $permit]))->assertSessionHasNoErrors();

    expect(dmeTo('Ahmad disetujui'))->toBe(['ayah@contoh.test'])
        ->and(dmeTo('Ahmad berangkat'))->toBe(['ayah@contoh.test'])
        ->and(dmeTo('Ahmad sudah kembali'))->toBe(['ayah@contoh.test'])
        ->and(collect(dmeMails())->firstWhere(1, 'Ahmad sudah kembali ke asrama')[2])->toContain('pada 1 Desember 2026 12.15');

    // Kepala mematikan email izin menunggu.
    $this->actingAs($this->kepala)->get(route('email-notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->component('settings/notifications')
            ->where('kinds', fn ($kinds) => collect($kinds)->pluck('key')->contains('dormitory.permit_pending')
                && ! collect($kinds)->pluck('key')->contains('dormitory.child_permit')));
    $this->actingAs($this->ayah)->get(route('email-notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('kinds', fn ($kinds) => collect($kinds)->pluck('key')->sort()->values()->all() === ['academic.child_absent', 'dormitory.child_permit', 'dormitory.child_violation', 'finance.child_invoice', 'finance.child_payment']));
    $this->actingAs($this->kepala)->post(route('email-notifications.update'), ['enabled' => ['dormitory.mutation_pending', 'dormitory.overflow_pending']])->assertSessionHasNoErrors();

    Notification::fake();
    dmePermit($this, 'Budi', ['planned_out' => '2026-12-01T13:00', 'planned_return' => '2026-12-01T16:00']);
    expect(dmeTo('menunggu persetujuan'))->toBe([$this->admin->email]);
});

test('mutasi, kelebihan muatan, pelanggaran, dan santri terlambat kembali (sekali per izin)', function () {
    $approvers = [$this->admin->email, $this->kepala->email];
    sort($approvers);
    $placement = fn (string $name): string => (string) Placement::query()->where('membership_id', $this->member[$name])->where('status', 'AKTIF')->value('id');

    $this->actingAs($this->pengurus)->post(route('dormitory.mutations.store', ['placement' => $placement('Budi')]), [
        'to_room_id' => $this->room['A-102'], 'reason' => 'Rahasia pindah kamar',
    ])->assertSessionHasNoErrors();
    expect(dmeTo('Mutasi kamar Budi'))->toBe($approvers)
        ->and(collect(dmeMails())->first()[2])->toContain('dari kamar A-101 ke Asrama Putra Unit 1, kamar A-102')->not->toContain('Rahasia');

    Notification::fake();
    $this->actingAs($this->pengurus)->post(route('dormitory.overflow.store'), [
        'kind' => 'TEMPATKAN', 'room_id' => $this->room['A-102'], 'membership_id' => $this->member['Eko'], 'placement_id' => '',
        'category' => 'KESEHATAN', 'reason' => 'Alasan rahasia kelebihan muatan', 'until' => '2026-12-15',
    ]);
    // Eko sudah tinggal di A-102 → pengajuan ditolak, tidak ada email.
    expect(dmeMails())->toBe([]);
    $this->actingAs($this->pengurus)->post(route('dormitory.overflow.store'), [
        'kind' => 'PINDAH', 'room_id' => $this->room['A-102'], 'membership_id' => $this->member['Ahmad'], 'placement_id' => $placement('Ahmad'),
        'category' => 'KESEHATAN', 'reason' => 'Alasan rahasia kelebihan muatan', 'until' => '2026-12-15',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(dmeTo('Kelebihan muatan darurat Ahmad'))->toBe($approvers)
        ->and(collect(dmeMails())->first()[2])->toContain('kamar A-102, sampai 15 Desember 2026')->not->toContain('rahasia');
    $this->actingAs($this->pengurus)->post(route('dormitory.overflow.cancel', ['overflow' => (string) DB::table('dm_overflow_requests')->value('id')]))->assertSessionHasNoErrors();

    // Pelanggaran → orang tua (dengan total poin tahun ajaran), tanpa kronologi.
    $this->actingAs($this->admin)->post(route('dormitory.violation-types.samples', ['organization' => $this->u1]))->assertSessionHasNoErrors();
    $type = (string) DB::table('dm_violation_types')->where('name', 'Berkelahi')->value('id');
    $this->actingAs($this->pengurus)->post(route('dormitory.violations.store'), [
        'placement_id' => $placement('Ahmad'), 'type_id' => $type, 'date' => '2026-12-01', 'note' => 'Kronologi rahasia',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $mail = collect(dmeMails())->firstWhere(1, 'Catatan pelanggaran asrama: Ahmad');
    expect($mail[0])->toBe('ayah@contoh.test')
        ->and($mail[2])->toContain('Berkelahi (40 poin)')->toContain(': 40.')->not->toContain('Kronologi');

    // Terlambat kembali: pengurus, pencatat (pengurus), dan wali kamar A-101 (guru) — sekali saja.
    $permit = dmePermit($this, 'Ahmad');
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit]))->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit]))->assertSessionHasNoErrors();
    Notification::fake();
    dmeAt($this, '2026-12-01 12:59');
    $this->artisan('dormitory:notify-late')->assertSuccessful();
    expect(dmeMails())->toBe([]);

    dmeAt($this, '2026-12-01 13:05');
    $this->artisan('dormitory:notify-late')->expectsOutput('1 izin terlambat diberitahukan.')->assertSuccessful();
    $late = [$this->admin->email, $this->guru->email, $this->pengurus->email];
    sort($late);
    expect(dmeTo('terlambat kembali'))->toBe($late);

    Notification::fake();
    $this->artisan('dormitory:notify-late')->expectsOutput('0 izin terlambat diberitahukan.');
    expect(dmeMails())->toBe([]);
});

test('isi email: sapaan, tombol ke aplikasi, tautan pengaturan', function () {
    $html = (string) (new EmailNotice('Pak Ahmad', new EmailMessage('Judul', ['Baris satu.'], 'Buka Perizinan', '/asrama/izin')))
        ->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('Halo, Pak Ahmad.')->toContain('Baris satu.')->toContain('Buka Perizinan')
        ->toContain(rtrim((string) config('app.url'), '/').'/asrama/izin')->toContain('/settings/notifikasi');
});
