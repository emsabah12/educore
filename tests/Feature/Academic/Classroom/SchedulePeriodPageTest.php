<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ClassSubject;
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
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Employee\Employee;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Halaman periode jadwal khusus (AC-14c-1b, PRD-002 §27.2): buat draf, salin dengan jam baru, aktifkan.
 *
 * Hari ini dikunci Jumat 1 Januari 2027.
 *   SMP Unit 3 — VII-A: Matematika (Ani) Senin 07.00–08.20, Fiqih Senin 08.20–09.00; VII-B: IPA Selasa 07.00–08.20
 *   MDA Unit 3 — Ula 1: Nahwu (Ani) Senin 14.00–15.00
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00', 'Asia/Jakarta'));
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

    $this->ani = prhEmployee($this->tenant, 'Ani Guru', 'U3-SMP');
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

        $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => prhClass($class)->id]), ['subject_ids' => $ids])->assertSessionHasNoErrors();
    }

    foreach ([['VII-A', 'Matematika'], ['Ula 1', 'Nahwu']] as [$class, $subject]) {
        $this->actingAs($this->admin)
            ->patch(route('academic.class-subjects.update', ['classSubject' => prhClassSubject($class, $subject)->id]), ['teacher_employee_id' => $this->ani->id])
            ->assertSessionHasNoErrors();
    }

    prhRow('VII-A', 'Matematika', 1, '07:00', '08:20');
    prhRow('VII-A', 'Fiqih', 1, '08:20', '09:00');
    prhRow('VII-B', 'IPA', 2, '07:00', '08:20');
    prhRow('Ula 1', 'Nahwu', 1, '14:00', '15:00');
});

function prhEmployee(Tenant $tenant, string $name, string $organizationCode): Employee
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

function prhClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

function prhClassSubject(string $class, string $subject): ClassSubject
{
    $classId = prhClass($class)->id;
    $subjectId = DB::table('ac_class_subjects as cs')->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')->where('cs.class_id', $classId)->where('s.name', $subject)->value('cs.subject_id');

    return ClassSubject::query()->withoutGlobalScope('tenant')->where('class_id', $classId)->where('subject_id', $subjectId)->sole();
}

function prhRow(string $class, string $subject, int $day, string $start, string $end, ?string $periodId = null): ScheduleEntry
{
    $target = prhClass($class);

    return ScheduleEntry::query()->create([
        'tenant_id' => $target->tenant_id, 'organization_id' => $target->organization_id, 'academic_year_id' => $target->academic_year_id,
        'class_id' => $target->id, 'class_subject_id' => prhClassSubject($class, $subject)->id, 'schedule_period_id' => $periodId,
        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
    ]);
}

function prhCreate(TestCase $test, mixed $user, string $organizationId, string $start = '2027-02-08', string $end = '2027-03-09', string $name = 'Ramadan 1448'): TestResponse
{
    return $test->actingAs($user)->post(route('academic.schedule-periods.store'), [
        'organization_id' => $organizationId, 'name' => $name, 'start_date' => $start, 'end_date' => $end,
    ]);
}

function prhPeriod(string $organizationId): SchedulePeriod
{
    return SchedulePeriod::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->sole();
}

/** @param array<string, array{0: string, 1: string}|null> $map */
function prhCopy(TestCase $test, mixed $user, string $organizationId, array $map): TestResponse
{
    $times = [];

    foreach ($map as $key => $new) {
        $times[] = $new === null ? ['key' => $key, 'skip' => '1'] : ['key' => $key, 'start' => $new[0], 'end' => $new[1]];
    }

    return $test->actingAs($user)->post(route('academic.schedule-periods.copy', ['period' => prhPeriod($organizationId)->id]), ['times' => $times]);
}

/** @param list<string> $ids */
function prhActivate(TestCase $test, mixed $user, array $ids): TestResponse
{
    return $test->actingAs($user)->post(route('academic.schedule-periods.activate'), ['period_ids' => $ids]);
}

/** @return list<array{0: int, 1: string, 2: string}> */
function prhRows(string $periodId): array
{
    return DB::table('ac_schedule_entries')->where('schedule_period_id', $periodId)->orderBy('day_of_week')->orderBy('start_time')->get()
        ->map(fn ($row): array => [(int) $row->day_of_week, substr((string) $row->start_time, 0, 5), substr((string) $row->end_time, 0, 5)])->all();
}

const PRH_MAP = ['07:00-08:20' => ['08:00', '08:40'], '08:20-09:00' => ['08:40', '09:10']];

test('alur operator: buat draf, salin dengan jam baru, aktifkan; jadwal reguler tidak berubah; tercatat di audit', function () {
    $regular = DB::table('ac_schedule_entries')->orderBy('id')->get()->toJson();

    prhCreate($this, $this->operator, $this->smp)->assertSessionHasNoErrors()
        ->assertRedirect(route('academic.schedule-periods.show', ['period' => prhPeriod($this->smp)->id]));
    $period = prhPeriod($this->smp);
    expect($period->status)->toBe('DRAF')->and($period->academic_year_id)->toBe($this->current->id);

    $this->actingAs($this->operator)->get(route('academic.schedule-periods.show', ['period' => $period->id]))
        ->assertInertia(fn (Assert $page) => $page->component('academic/schedule-periods/show')
            ->has('times', 2)
            ->where('times.0.key', '07:00-08:20')->where('times.0.count', 2)->where('times.0.new_start', null)->where('times.0.skipped', false));

    prhCopy($this, $this->operator, $this->smp, PRH_MAP)->assertRedirect()->assertSessionHasNoErrors();
    expect(prhRows($period->id))->toBe([[1, '08:00', '08:40'], [1, '08:40', '09:10'], [2, '08:00', '08:40']]);

    // Jam baru terisi lagi saat menyalin ulang; menyalin ulang mengganti, bukan menambah.
    $this->actingAs($this->operator)->get(route('academic.schedule-periods.show', ['period' => $period->id]))
        ->assertInertia(fn (Assert $page) => $page->where('times.0.new_start', '08:00')->where('times.1.new_end', '09:10')->where('warnings', [])->has('classes', 2));
    prhCopy($this, $this->operator, $this->smp, ['07:00-08:20' => ['07:30', '08:10'], '08:20-09:00' => null])->assertSessionHasNoErrors();
    expect(prhRows($period->id))->toBe([[1, '07:30', '08:10'], [2, '07:30', '08:10']]);
    $this->actingAs($this->operator)->get(route('academic.schedule-periods.show', ['period' => $period->id]))
        ->assertInertia(fn (Assert $page) => $page->where('times.1.skipped', true));

    prhActivate($this, $this->operator, [$period->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($period->refresh()->status)->toBe('AKTIF')
        ->and(DB::table('ac_schedule_entries')->whereNull('schedule_period_id')->orderBy('id')->get()->toJson())->toBe($regular)
        ->and(DB::table('audit_logs')->where('action', 'like', 'academic.schedule_period_%')->pluck('action')->countBy()->all())
        ->toEqual(['academic.schedule_period_added' => 1, 'academic.schedule_period_filled' => 2, 'academic.schedule_period_activated' => 1]);

    $this->actingAs($this->operator)->get(route('academic.classes.show', ['class' => prhClass('VII-A')->id]))
        ->assertInertia(fn (Assert $page) => $page->where('schedulePeriod.name', 'Ramadan 1448')->where('schedulePeriod.running', false)->has('schedule', 2));
});

test('isian periode: tanggal di luar tahun ajaran, terbalik, lewat, atau tumpang tindih ditolak', function () {
    prhCreate($this, $this->admin, $this->smp, '2027-06-20', '2027-07-10')->assertSessionHasErrors('start_date');
    prhCreate($this, $this->admin, $this->smp, '2027-03-09', '2027-02-08')->assertSessionHasErrors('end_date');
    prhCreate($this, $this->admin, $this->smp, '2026-11-01', '2026-12-31')->assertSessionHasErrors('end_date');
    prhCreate($this, $this->admin, $this->smp, name: '   ')->assertSessionHasErrors('name');
    expect(DB::table('ac_schedule_periods')->count())->toBe(0);

    prhCreate($this, $this->admin, $this->smp)->assertSessionHasNoErrors();
    prhCreate($this, $this->admin, $this->smp, '2027-03-09', '2027-03-20')->assertSessionHasErrors(['start_date' => 'Tanggalnya tumpang tindih dengan periode Ramadan 1448 (8 Februari 2027 – 9 Maret 2027).']);
    prhCreate($this, $this->admin, $this->smp, '2027-03-10', '2027-03-20')->assertSessionHasNoErrors();
    prhCreate($this, $this->admin, $this->mda)->assertSessionHasNoErrors();
});

test('salin: jam kosong, terbalik, beririsan, kurang, atau semua dilewati ditolak tanpa mengubah isi lama', function () {
    prhCreate($this, $this->admin, $this->smp);
    prhCopy($this, $this->admin, $this->smp, PRH_MAP)->assertSessionHasNoErrors();
    $before = prhRows(prhPeriod($this->smp)->id);

    foreach ([
        ['07:00-08:20' => ['', ''], '08:20-09:00' => ['08:40', '09:10']],
        ['07:00-08:20' => ['08:40', '08:00'], '08:20-09:00' => ['08:40', '09:10']],
        ['07:00-08:20' => ['08:00', '08:50'], '08:20-09:00' => ['08:40', '09:10']],
        ['07:00-08:20' => ['08:00', '08:40']],
        ['07:00-08:20' => null, '08:20-09:00' => null],
    ] as $map) {
        prhCopy($this, $this->admin, $this->smp, $map)->assertSessionHasErrors('times');
    }

    expect(prhRows(prhPeriod($this->smp)->id))->toBe($before);
});

test('jadwal gabungan disalin sebagai gabungan baru', function () {
    $group = (string) Str::uuid();
    DB::table('ac_schedule_entries')->whereIn('class_id', [prhClass('VII-A')->id, prhClass('VII-B')->id])->where('start_time', '07:00')->update(['schedule_group_id' => $group]);
    prhCreate($this, $this->admin, $this->smp);
    prhCopy($this, $this->admin, $this->smp, PRH_MAP)->assertSessionHasNoErrors();

    $groups = DB::table('ac_schedule_entries')->where('schedule_period_id', prhPeriod($this->smp)->id)->whereNotNull('schedule_group_id')->pluck('schedule_group_id');
    expect($groups)->toHaveCount(2)->and($groups->unique())->toHaveCount(1)->and($groups->first())->not->toBe($group)
        ->and(DB::table('ac_schedule_entries')->where('schedule_group_id', $group)->count())->toBe(2);
});

test('bentrok guru lintas lembaga menahan aktivasi; dua lembaga diaktifkan bersamaan memakai jadwal khusus keduanya', function () {
    prhCreate($this, $this->admin, $this->smp);
    // Matematika (Ani) dipindah ke 14.00–14.40: bentrok dengan Nahwu reguler MDA 14.00–15.00.
    prhCopy($this, $this->admin, $this->smp, ['07:00-08:20' => ['14:00', '14:40'], '08:20-09:00' => ['14:40', '15:10']])->assertSessionHasNoErrors();
    $smp = prhPeriod($this->smp);

    $this->actingAs($this->admin)->get(route('academic.schedule-periods.show', ['period' => $smp->id]))
        ->assertInertia(fn (Assert $page) => $page->has('warnings', 1)->where('warnings.0', fn (string $text): bool => str_contains($text, 'Ani Guru, Senin') && str_contains($text, 'Nahwu Ula 1')));
    prhActivate($this, $this->admin, [$smp->id])->assertSessionHasErrors('period_ids');
    expect($smp->refresh()->status)->toBe('DRAF');

    prhCreate($this, $this->admin, $this->mda);
    prhCopy($this, $this->admin, $this->mda, ['14:00-15:00' => ['15:10', '15:50']])->assertSessionHasNoErrors();
    prhActivate($this, $this->admin, [$smp->id, prhPeriod($this->mda)->id])->assertRedirect()->assertSessionHasNoErrors();
    expect(SchedulePeriod::query()->withoutGlobalScope('tenant')->where('status', 'AKTIF')->count())->toBe(2);

    // Mengembalikan MDA ke draf membuat jadwal regulernya bentrok lagi dengan Ramadan SMP → ditolak.
    $this->actingAs($this->admin)->post(route('academic.schedule-periods.draft', ['period' => prhPeriod($this->mda)->id]))->assertSessionHasErrors('form');
});

test('aktivasi ditolak bila periode kosong atau sudah ada penunjukan pengganti dari jadwal lama', function () {
    prhCreate($this, $this->admin, $this->smp, '2027-01-04', '2027-01-31');
    $period = prhPeriod($this->smp);
    prhActivate($this, $this->admin, [$period->id])->assertSessionHasErrors('period_ids');

    prhCopy($this, $this->admin, $this->smp, PRH_MAP)->assertSessionHasNoErrors();
    $substitute = prhEmployee($this->tenant, 'Budi Guru', 'U3-SMP');
    $entry = (string) DB::table('ac_schedule_entries')->whereNull('schedule_period_id')->where('class_id', prhClass('VII-A')->id)->where('start_time', '07:00')->value('id');
    $this->actingAs($this->admin)->post(route('academic.teaching.store', ['entry' => $entry]), [
        'date' => '2027-01-04', 'status' => 'DIGANTIKAN', 'substitute_employee_id' => $substitute->id, 'absence_reason' => 'IZIN',
    ])->assertRedirect()->assertSessionHasNoErrors();

    prhActivate($this, $this->admin, [$period->id])->assertSessionHasErrors('form');
    $this->actingAs($this->admin)->post(route('academic.substitutes.clear', ['entry' => $entry]), ['date' => '2027-01-04'])->assertRedirect()->assertSessionHasNoErrors();
    prhActivate($this, $this->admin, [$period->id])->assertRedirect()->assertSessionHasNoErrors();
});

test('periode aktif: tanggal mulai terkunci, tanggal selesai bisa digeser, tidak bisa disalin/dihapus; draf lagi sebelum mulai', function () {
    prhCreate($this, $this->admin, $this->smp);
    prhCopy($this, $this->admin, $this->smp, PRH_MAP);
    $period = prhPeriod($this->smp);
    prhActivate($this, $this->admin, [$period->id])->assertSessionHasNoErrors();
    $update = fn (string $start, string $end): TestResponse => $this->actingAs($this->admin)->patch(route('academic.schedule-periods.update', ['period' => $period->id]), ['name' => 'Ramadan', 'start_date' => $start, 'end_date' => $end]);

    $update('2027-02-09', '2027-03-09')->assertSessionHasErrors('start_date');
    $update('2027-02-08', '2027-03-12')->assertRedirect()->assertSessionHasNoErrors();
    prhCopy($this, $this->admin, $this->smp, PRH_MAP)->assertSessionHasErrors('form');
    $this->actingAs($this->admin)->delete(route('academic.schedule-periods.destroy', ['period' => $period->id]))->assertSessionHasErrors('form');

    $this->travelTo(CarbonImmutable::parse('2027-02-20 09:00', 'Asia/Jakarta'));
    $this->actingAs($this->admin)->post(route('academic.schedule-periods.draft', ['period' => $period->id]))->assertSessionHasErrors('form');
    $update('2027-02-08', '2027-02-19')->assertSessionHasErrors('end_date');
    $update('2027-02-08', '2027-02-20')->assertRedirect()->assertSessionHasNoErrors();

    $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00', 'Asia/Jakarta'));
    $this->actingAs($this->admin)->post(route('academic.schedule-periods.draft', ['period' => $period->id]))->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->delete(route('academic.schedule-periods.destroy', ['period' => $period->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('ac_schedule_entries')->count())->toBe(4)->and(DB::table('ac_schedule_periods')->count())->toBe(0);
});

test('hak akses: operator hanya lembaganya; tanpa izin kelola kelas ditolak', function () {
    prhCreate($this, $this->admin, $this->mts)->assertSessionHasNoErrors();
    $foreign = prhPeriod($this->mts);

    $this->actingAs($this->operator)->get(route('academic.schedule-periods.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('academic/schedule-periods/index')->has('periods', 0)->where('organizations', fn ($items): bool => ! collect($items)->contains('value', $this->mts)));
    prhCreate($this, $this->operator, $this->mts, '2027-04-01', '2027-04-10')->assertNotFound();
    $this->actingAs($this->operator)->get(route('academic.schedule-periods.show', ['period' => $foreign->id]))->assertNotFound();
    prhActivate($this, $this->operator, [$foreign->id])->assertNotFound();

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, DevAccounts::user('guru'), 'U1-MA');
    $this->actingAs(DevAccounts::user('guru'))->get(route('academic.schedule-periods.index'))->assertForbidden();
});

test('tahun ajaran tidak bisa dipersempit sampai periodenya berada di luar', function () {
    prhCreate($this, $this->admin, $this->smp, '2027-06-01', '2027-06-20')->assertSessionHasNoErrors();
    $terms = DB::table('ac_terms')->where('academic_year_id', $this->current->id)->orderBy('sequence')->get();

    $this->actingAs($this->admin)->patch(route('academic.years.update', ['year' => $this->current->id]), [
        'name' => $this->current->name, 'start_date' => $this->current->start_date->toDateString(), 'end_date' => '2027-06-10',
        'terms' => [
            ['name' => $terms[0]->name, 'start_date' => $terms[0]->start_date, 'end_date' => $terms[0]->end_date],
            ['name' => $terms[1]->name, 'start_date' => $terms[1]->start_date, 'end_date' => '2027-06-10'],
        ],
    ])->assertSessionHasErrors('start_date');
});

function prhAdd(TestCase $test, mixed $user, string $class, string $subject, int $day, string $start, string $end, string $periodId, array $join = []): TestResponse
{
    return $test->actingAs($user)->post(route('academic.schedule.store', ['class' => prhClass($class)->id]), [
        'class_subject_id' => prhClassSubject($class, $subject)->id, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
        'schedule_period_id' => $periodId, 'join_class_ids' => $join,
    ]);
}

test('jadwal khusus dari kosong per kelas: jumlah jam & hari berbeda, lalu diaktifkan', function () {
    prhCreate($this, $this->operator, $this->smp);
    $period = prhPeriod($this->smp);

    $this->actingAs($this->operator)->get(route('academic.schedule-periods.class', ['period' => $period->id, 'class' => prhClass('VII-A')->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('academic/schedule-periods/class')->has('schedule', 0)->has('subjects')->has('classes', 2)->where('canManage', true));

    // Sabtu (tidak ada di jadwal reguler); jam yang sama dengan jadwal reguler kelas itu tidak dianggap bentrok.
    prhAdd($this, $this->operator, 'VII-A', 'Fiqih', 6, '08:00', '08:30', $period->id)->assertRedirect()->assertSessionHasNoErrors();
    prhAdd($this, $this->operator, 'VII-A', 'Fiqih', 1, '07:00', '07:30', $period->id)->assertSessionHasNoErrors();
    prhAdd($this, $this->operator, 'VII-A', 'Matematika', 1, '07:20', '08:00', $period->id)->assertSessionHasErrors('start_time');
    expect(prhRows($period->id))->toBe([[1, '07:00', '07:30'], [6, '08:00', '08:30']])
        ->and(DB::table('ac_schedule_entries')->whereNull('schedule_period_id')->count())->toBe(4)
        ->and(DB::table('audit_logs')->where('action', 'academic.schedule_entry_added')->where('changes', 'like', '%Ramadan 1448%')->count())->toBe(2);

    prhActivate($this, $this->operator, [$period->id])->assertRedirect()->assertSessionHasNoErrors();
});

test('bentrok guru: peringatan saat draf, ditolak saat periode aktif', function () {
    prhCreate($this, $this->admin, $this->smp);
    $period = prhPeriod($this->smp);

    // Ani mengajar Nahwu di MDA Senin 14.00–15.00.
    prhAdd($this, $this->admin, 'VII-A', 'Matematika', 1, '14:30', '15:10', $period->id)->assertSessionHasNoErrors();
    $url = fn (string $class): string => route('academic.schedule-periods.class', ['period' => $period->id, 'class' => prhClass($class)->id]);
    $this->actingAs($this->admin)->get($url('VII-A'))->assertInertia(fn (Assert $page) => $page->has('warnings', 1));
    $this->actingAs($this->admin)->get($url('VII-B'))->assertInertia(fn (Assert $page) => $page->has('warnings', 0));
    prhActivate($this, $this->admin, [$period->id])->assertSessionHasErrors('period_ids');

    $entry = (string) DB::table('ac_schedule_entries')->where('schedule_period_id', $period->id)->value('id');
    $move = fn (string $start, string $end): TestResponse => $this->actingAs($this->admin)->patch(route('academic.schedule.update', ['entry' => $entry]), [
        'class_subject_id' => prhClassSubject('VII-A', 'Matematika')->id, 'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end,
    ]);
    $move('13:00', '13:40')->assertSessionHasNoErrors();
    prhActivate($this, $this->admin, [$period->id])->assertSessionHasNoErrors();

    $move('14:30', '15:10')->assertSessionHasErrors('start_time');
    prhAdd($this, $this->admin, 'VII-A', 'Matematika', 1, '14:30', '15:10', $period->id)->assertSessionHasErrors('start_time');
    $move('13:10', '13:50')->assertSessionHasNoErrors();
});

test('ubah satu baris salinan: jam reguler asal tetap, kosong bila mapel diganti; isian salin ulang memakai jam terbanyak', function () {
    prhCreate($this, $this->admin, $this->smp);
    prhCopy($this, $this->admin, $this->smp, PRH_MAP);
    $period = prhPeriod($this->smp);
    $row = fn () => DB::table('ac_schedule_entries')->where('schedule_period_id', $period->id)->where('class_subject_id', prhClassSubject('VII-A', 'Matematika')->id)->first();
    $entry = $row()->id;
    $save = fn (string $subject, string $start, string $end): TestResponse => $this->actingAs($this->admin)->patch(route('academic.schedule.update', ['entry' => $entry]), [
        'class_subject_id' => prhClassSubject('VII-A', $subject)->id, 'day_of_week' => 4, 'start_time' => $start, 'end_time' => $end,
    ]);

    $save('Matematika', '09:30', '10:00')->assertSessionHasNoErrors();
    expect(substr((string) $row()->source_start_time, 0, 5))->toBe('07:00')->and((int) $row()->day_of_week)->toBe(4);
    $save('Fiqih', '09:30', '10:00')->assertSessionHasNoErrors();
    expect(DB::table('ac_schedule_entries')->where('id', $entry)->value('source_start_time'))->toBeNull();

    $this->actingAs($this->admin)->delete(route('academic.schedule.destroy', ['entry' => $entry]))->assertSessionHasNoErrors();
    expect(prhRows($period->id))->toBe([[1, '08:40', '09:10'], [2, '08:00', '08:40']]);
});

test('periode yang salah ditolak: lembaga lain, sudah selesai, di luar cakupan operator', function () {
    prhCreate($this, $this->admin, $this->smp);
    prhCreate($this, $this->admin, $this->mda);
    $smp = prhPeriod($this->smp);
    $mda = prhPeriod($this->mda);

    prhAdd($this, $this->admin, 'VII-A', 'Fiqih', 2, '10:00', '10:30', $mda->id)->assertSessionHasErrors('form');
    $this->actingAs($this->admin)->get(route('academic.schedule-periods.class', ['period' => $smp->id, 'class' => prhClass('Ula 1')->id]))->assertNotFound();

    prhAdd($this, $this->admin, 'VII-A', 'Fiqih', 2, '10:00', '10:30', $smp->id)->assertSessionHasNoErrors();
    $entry = (string) DB::table('ac_schedule_entries')->where('schedule_period_id', $smp->id)->value('id');
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Asia/Jakarta'));
    prhAdd($this, $this->admin, 'VII-A', 'Fiqih', 3, '10:00', '10:30', $smp->id)->assertSessionHasErrors('form');
    $this->actingAs($this->admin)->delete(route('academic.schedule.destroy', ['entry' => $entry]))->assertSessionHasErrors('form');

    prhCreate($this, $this->admin, $this->mts, '2027-04-01', '2027-04-10');
    $mts = prhPeriod($this->mts);
    $this->actingAs($this->operator)->get(route('academic.schedule-periods.class', ['period' => $mts->id, 'class' => prhClass('VII-A')->id]))->assertNotFound();
});
