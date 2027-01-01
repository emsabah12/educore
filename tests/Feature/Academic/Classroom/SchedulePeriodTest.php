<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Attendance\ManageAttendance;
use Modules\Academic\Application\Classroom\ManageClassSubjects;
use Modules\Academic\Application\Classroom\ManageSchedule;
use Modules\Academic\Application\Classroom\MyClasses;
use Modules\Academic\Application\Classroom\ScheduleConflicts;
use Modules\Academic\Application\Classroom\ScheduleData;
use Modules\Academic\Application\Teaching\Lessons;
use Modules\Academic\Application\Teaching\SubstituteFinder;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ClassSubject;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\ManagePlacements;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Contracts\TeachingLoad;
use Modules\HR\Contracts\TeachingSchedule;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Employee\Employee;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Periode jadwal khusus (AC-14c-1a): semua pembaca jadwal memakai jadwal yang berlaku pada tanggalnya.
 *
 * Hari ini dikunci Senin 15 Februari 2027; SMP Unit 3 punya periode "Ramadan" 8 Feb – 9 Mar 2027.
 *   SMP Unit 3 — VII-A: Matematika (Ani), reguler Senin 07.00–08.20, Ramadan Senin 08.00–08.40
 *   MDA Unit 3 — Ula 1: Nahwu (Ani), tanpa periode
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-15 09:00', 'Asia/Jakarta'));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    $node = fn (string $code): string => CoreFixtures::node($this->tenant, $code)->id;
    $this->smp = $node('U3-SMP');
    $this->mda = $node('U3-MDA');
    $this->mts = $node('U1-MTS');

    $this->ani = prdEmployee($this->tenant, 'Ani Guru', 'U3-SMP');
    $position = (string) CatalogKind::Position->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'GURU')->value('id');
    app(ManagePlacements::class)->add($this->tenant->id, $this->ani->id, $this->mda, $position, '2020-07-01', false);

    foreach ([['VII-A', 7, $this->smp], ['VII-B', 7, $this->smp], ['Ula 1', 1, $this->mda], ['VII-MTs', 7, $this->mts]] as [$name, $grade, $organization]) {
        $this->actingAs($this->admin)->post(route('academic.classes.store'), [
            'organization_id' => $organization, 'academic_year_id' => $this->current->id, 'grade' => $grade, 'name' => $name,
        ])->assertSessionHasNoErrors();
    }

    foreach ([['VII-A', $this->smp, ['Matematika', 'Fiqih']], ['VII-B', $this->smp, ['IPA']], ['Ula 1', $this->mda, ['Nahwu']], ['VII-MTs', $this->mts, ['Fiqih']]] as [$class, $organization, $names]) {
        $ids = [];

        foreach ($names as $name) {
            $existing = DB::table('ac_subjects')->where('organization_id', $organization)->where('name', $name)->value('id');

            if ($existing === null) {
                $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $organization, 'name' => $name])->assertSessionHasNoErrors();
                $existing = DB::table('ac_subjects')->where('organization_id', $organization)->where('name', $name)->value('id');
            }

            $ids[] = (string) $existing;
        }

        $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => prdClass($class)->id]), ['subject_ids' => $ids])->assertSessionHasNoErrors();
    }

    foreach ([['VII-A', 'Matematika'], ['Ula 1', 'Nahwu']] as [$class, $subject]) {
        $this->actingAs($this->admin)
            ->patch(route('academic.class-subjects.update', ['classSubject' => prdClassSubject($class, $subject)->id]), ['teacher_employee_id' => $this->ani->id])
            ->assertSessionHasNoErrors();
    }

    $this->regular = prdRow('VII-A', 'Matematika', 1, '07:00', '08:20');
    $this->period = prdPeriod($this->tenant, $this->smp, $this->current->id);
    $this->ramadan = prdRow('VII-A', 'Matematika', 1, '08:00', '08:40', $this->period->id);
});

function prdEmployee(Tenant $tenant, string $name, string $organizationCode): Employee
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $tenant->id,
        membershipId: null,
        name: $name,
        gender: Gender::Female,
        birthPlace: null,
        birthDate: null,
        phone: null,
        address: null,
        employeeNumber: null,
        nuptk: null,
        educationLevel: null,
        educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null,
        startDate: '2020-07-01',
        organizationId: CoreFixtures::node($tenant, $organizationCode)->id,
        positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
}

function prdClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

function prdClassSubject(string $class, string $subject): ClassSubject
{
    $classId = prdClass($class)->id;
    $subjectId = DB::table('ac_class_subjects as cs')->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')->where('cs.class_id', $classId)->where('s.name', $subject)->value('cs.subject_id');

    return ClassSubject::query()->withoutGlobalScope('tenant')->where('class_id', $classId)->where('subject_id', $subjectId)->sole();
}

function prdPeriod(Tenant $tenant, string $organizationId, string $yearId, string $start = '2027-02-08', string $end = '2027-03-09', string $status = SchedulePeriod::ACTIVE): SchedulePeriod
{
    return SchedulePeriod::query()->create([
        'tenant_id' => $tenant->id, 'organization_id' => $organizationId, 'academic_year_id' => $yearId,
        'name' => 'Ramadan', 'start_date' => $start, 'end_date' => $end, 'status' => $status,
    ]);
}

/** Baris langsung ke database: pengisian periode lewat halaman baru ada di AC-14c-1b. */
function prdRow(string $class, string $subject, int $day, string $start, string $end, ?string $periodId = null): ScheduleEntry
{
    $target = prdClass($class);

    return ScheduleEntry::query()->create([
        'tenant_id' => $target->tenant_id, 'organization_id' => $target->organization_id, 'academic_year_id' => $target->academic_year_id,
        'class_id' => $target->id, 'class_subject_id' => prdClassSubject($class, $subject)->id, 'schedule_period_id' => $periodId,
        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
    ]);
}

/** @return list<string|null> baris jadwal yang tampil di Presensi mengajar lembaga pada tanggal itu */
function prdLessons(Tenant $tenant, string $organizationId, string $date): array
{
    return array_column(app(Lessons::class)->forOrganization($tenant->id, $organizationId, $date)['lessons'], 'entry_id');
}

test('pertemuan: reguler sebelum & sesudah periode, jadwal khusus di dalamnya (termasuk hari pertama & terakhir)', function () {
    expect(prdLessons($this->tenant, $this->smp, '2027-02-01'))->toBe([$this->regular->id])
        ->and(prdLessons($this->tenant, $this->smp, '2027-02-08'))->toBe([$this->ramadan->id])
        ->and(prdLessons($this->tenant, $this->smp, '2027-03-08'))->toBe([$this->ramadan->id])
        ->and(prdLessons($this->tenant, $this->smp, '2027-03-15'))->toBe([$this->regular->id]);

    $this->period->update(['end_date' => '2027-03-08']);
    expect(prdLessons($this->tenant, $this->smp, '2027-03-08'))->toBe([$this->ramadan->id]);
});

test('periode draf tidak memengaruhi modul mana pun', function () {
    $this->period->update(['status' => SchedulePeriod::DRAFT]);

    expect(prdLessons($this->tenant, $this->smp, '2027-02-15'))->toBe([$this->regular->id])
        ->and(app(TeachingSchedule::class)->windows($this->tenant->id, [$this->ani->id], '2027-02-15', '2027-02-15'))
        ->toBe([$this->ani->id => ['2027-02-15' => ['start' => '07:00', 'end' => '08:20']]]);
});

test('hari tanpa baris di periode = tidak ada pelajaran; lembaga lain tanpa periode tetap reguler', function () {
    prdRow('VII-A', 'Fiqih', 2, '07:00', '08:00');
    $nahwu = prdRow('Ula 1', 'Nahwu', 2, '14:00', '15:00');

    expect(prdLessons($this->tenant, $this->smp, '2027-02-16'))->toBe([])
        ->and(prdLessons($this->tenant, $this->mda, '2027-02-16'))->toBe([$nahwu->id]);
});

test('jam wajib guru mengikuti jadwal tanggal itu; jam mati tetap memakai jadwal reguler', function () {
    $windows = app(TeachingSchedule::class)->windows($this->tenant->id, [$this->ani->id], '2027-02-01', '2027-03-15')[$this->ani->id];

    expect($windows['2027-02-01'])->toBe(['start' => '07:00', 'end' => '08:20'])
        ->and($windows['2027-02-15'])->toBe(['start' => '08:00', 'end' => '08:40'])
        ->and($windows['2027-02-16'])->toBeNull()
        ->and($windows['2027-03-15'])->toBe(['start' => '07:00', 'end' => '08:20'])
        ->and(app(TeachingLoad::class)->weekly($this->tenant->id, [$this->ani->id], '2027-02-28'))
        ->toBe([$this->ani->id => [$this->smp => [80]]]);
});

test('Kelas saya menampilkan jadwal yang berlaku hari ini; detail kelas tetap jadwal reguler', function () {
    $mine = fn (): array => array_column(app(MyClasses::class)->schedule($this->ani->id, [prdClass('VII-A')->id]), 'entry_id');

    expect($mine())->toBe([$this->ramadan->id]);

    $this->actingAs($this->admin)->get(route('academic.classes.show', ['class' => prdClass('VII-A')->id]))
        ->assertInertia(fn (Assert $page) => $page->has('schedule', 1)->where('schedule.0.id', $this->regular->id));

    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Asia/Jakarta'));
    expect($mine())->toBe([$this->regular->id]);
});

test('calon pengganti: bentrok dihitung dari jadwal tanggal itu', function () {
    $reason = fn (string $date, string $start, string $end): ?string => app(SubstituteFinder::class)->unavailableReason($this->tenant->id, $this->ani->id, $date, $start, $end, null);

    expect($reason('2027-02-01', '07:00', '07:40'))->toContain('Mengajar VII-A')
        ->and($reason('2027-02-15', '07:00', '07:40'))->toBeNull()
        ->and($reason('2027-02-15', '08:00', '08:30'))->toContain('08.00–08.40');
});

test('bentrok guru lintas lembaga hanya bila ada tanggal ketika kedua jadwal berlaku', function () {
    $nahwu = prdClassSubject('Ula 1', 'Nahwu')->id;
    $add = fn (int $day, string $start, string $end): ScheduleEntry => app(ManageSchedule::class)->add($this->tenant->id, prdClass('Ula 1')->id, new ScheduleData($nahwu, $day, $start, $end));

    // Hanya beririsan dengan jadwal Ramadan SMP (08.20–08.40): MDA tetap reguler selama Ramadan.
    expect(fn () => $add(1, '08:20', '09:00'))->toThrow(ClassException::class, 'Senin 08.00–08.40');

    // MDA ikut punya periode pada tanggal yang sama → jadwal reguler MDA tidak berlaku bersamaan.
    $mdaPeriod = prdPeriod($this->tenant, $this->mda, $this->current->id);
    $entry = $add(1, '08:20', '09:00');
    expect($entry->schedule_period_id)->toBeNull();

    // Ramadan MDA vs Ramadan SMP bentrok; vs jam reguler SMP tidak.
    $check = fn (string $start, string $end, string $periodId, array $assume = []): ?string => app(ScheduleConflicts::class)
        ->teacherClash($this->tenant->id, $this->mda, $this->ani->id, $this->current, 1, $start, $end, null, [], null, $periodId, $assume);
    expect($check('08:30', '09:00', $mdaPeriod->id))->toContain('08.00–08.40')
        ->and($check('07:00', '07:45', $mdaPeriod->id))->toBeNull();

    // Draf diperiksa seolah-olah sudah aktif.
    $mdaPeriod->update(['status' => SchedulePeriod::DRAFT]);
    expect($check('08:30', '09:00', $mdaPeriod->id, [$mdaPeriod->id]))->toContain('08.00–08.40');
});

test('bentrok kelas hanya di dalam jadwal yang sama; ubah baris periode tetap di periodenya', function () {
    $fiqih = prdClassSubject('VII-A', 'Fiqih')->id;
    $service = app(ManageSchedule::class);

    // 08.20–09.00 beririsan dengan baris Ramadan, tetapi tidak dengan jadwal reguler.
    $service->add($this->tenant->id, prdClass('VII-A')->id, new ScheduleData($fiqih, 1, '08:20', '09:00'));

    $other = prdRow('VII-A', 'Fiqih', 1, '09:00', '09:30', $this->period->id);
    expect(fn () => $service->update($this->tenant->id, $other->id, new ScheduleData($fiqih, 1, '08:30', '09:30')))
        ->toThrow(ClassException::class, '08.00–08.40');
    expect($service->update($this->tenant->id, $other->id, new ScheduleData($fiqih, 1, '08:40', '09:10')))->toBeTrue()
        ->and($other->refresh()->schedule_period_id)->toBe($this->period->id);
});

test('ganti pengampu memeriksa juga jadwal periode aktif', function () {
    prdRow('VII-A', 'Fiqih', 3, '07:00', '08:00');
    prdRow('VII-A', 'Fiqih', 3, '13:00', '13:40', $this->period->id);
    prdRow('Ula 1', 'Nahwu', 3, '13:00', '14:00');
    $set = fn () => app(ManageClassSubjects::class)->setTeacher($this->tenant->id, prdClassSubject('VII-A', 'Fiqih')->id, $this->ani->id);

    expect($set)->toThrow(ClassException::class, 'Rabu 13.00–14.00');

    $this->period->update(['status' => SchedulePeriod::DRAFT]);
    expect($set())->toBeTrue();
});

test('presensi pertemuan: jadwal reguler melompat ke tanggal terakhir yang berlaku dan ditolak di dalam periode', function () {
    $this->actingAs($this->admin)->post(route('academic.attendance-mode.assign'), [
        'target' => 'lembaga', 'organization_id' => $this->smp, 'mode' => 'PER_PERTEMUAN',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $this->smp, 'start_date' => '2026-07-14', 'entry_type' => 'BARU',
        'class_id' => prdClass('VII-A')->id,
    ])->assertSessionHasNoErrors();
    $enrollment = (string) DB::table('ac_enrollments')->value('id');
    $fill = fn (string $date): array => ['date' => $date, 'attendance' => [$enrollment => ['status' => 'H']]];

    $this->actingAs($this->admin)->get(route('academic.lesson-attendance.show', ['entry' => $this->regular->id]))
        ->assertInertia(fn (Assert $page) => $page->where('blocked', null)->where('date', '2027-02-01'));
    $this->actingAs($this->admin)->get(route('academic.lesson-attendance.show', ['entry' => $this->ramadan->id]))
        ->assertInertia(fn (Assert $page) => $page->where('date', '2027-02-15'));

    $this->actingAs($this->admin)->post(route('academic.lesson-attendance.store', ['entry' => $this->regular->id]), $fill('2027-02-15'))
        ->assertSessionHasErrors(['date' => ManageAttendance::NOT_EFFECTIVE]);
    $this->actingAs($this->admin)->post(route('academic.lesson-attendance.store', ['entry' => $this->ramadan->id]), $fill('2027-02-15'))
        ->assertRedirect()->assertSessionHasNoErrors();

    // Presensi yang sudah tersimpan tetap bisa dikoreksi walaupun periodenya kemudian diubah.
    $this->period->update(['start_date' => '2027-02-22']);
    $this->actingAs($this->admin)->post(route('academic.lesson-attendance.store', ['entry' => $this->ramadan->id]), $fill('2027-02-15'))
        ->assertRedirect()->assertSessionHasNoErrors();
});

test('catatan mengajar yang jadwalnya tidak berlaku lagi tetap tampil sebagai riwayat', function () {
    $this->period->update(['status' => SchedulePeriod::DRAFT]);
    $this->actingAs($this->admin)->post(route('academic.teaching.store', ['entry' => $this->regular->id]), ['date' => '2027-02-15', 'status' => 'MENGAJAR'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->period->update(['status' => SchedulePeriod::ACTIVE]);

    $lessons = app(Lessons::class)->forOrganization($this->tenant->id, $this->smp, '2027-02-15')['lessons'];

    expect(array_column($lessons, 'entry_id'))->toBe([null, $this->ramadan->id])
        ->and($lessons[0]['record']['status'] ?? null)->toBe('MENGAJAR');
});
