<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Classroom\MyClasses;
use Modules\Academic\Application\Teaching\AcademicTeachingLoad;
use Modules\Academic\Application\Teaching\Lessons;
use Modules\Academic\Application\Teaching\ManageTeachingRecords;
use Modules\Academic\Application\Teaching\SubstituteTasks;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ClassSubject;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Academic\Domain\Teaching\Exceptions\TeachingException;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Employee\Employee;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Jadwal gabungan (AC-12a, PRD-002 §25): satu pelajaran diikuti beberapa kelas sekaligus.
 *
 * Data uji (tahun berjalan, SMP Unit 3):
 *   IX-A, IX-B, IX-C: Aswaja — pengampu Ani di IX-A & IX-B, Budi di IX-C
 *   IX-D: tanpa Aswaja
 *   VII-A: Matematika (Ani)
 *   MTs Unit 1 — IX-MTs: Aswaja (Ani juga tidak ditempatkan di sana; pengampu kosong)
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS')->id;

    $this->ani = jgbEmployee($this->tenant, 'Ani Guru', 'U3-SMP');
    $this->budi = jgbEmployee($this->tenant, 'Budi Guru', 'U3-SMP');

    foreach ([['IX-A', 9, $this->smp], ['IX-B', 9, $this->smp], ['IX-C', 9, $this->smp], ['IX-D', 9, $this->smp], ['VII-A', 7, $this->smp], ['IX-MTs', 9, $this->mts]] as [$name, $grade, $organization]) {
        $this->actingAs($this->admin)->post(route('academic.classes.store'), [
            'organization_id' => $organization, 'academic_year_id' => $this->current->id, 'grade' => $grade, 'name' => $name,
        ])->assertSessionHasNoErrors();
    }

    foreach ([['IX-A', $this->smp, ['Aswaja']], ['IX-B', $this->smp, ['Aswaja']], ['IX-C', $this->smp, ['Aswaja']], ['IX-D', $this->smp, ['IPA']], ['VII-A', $this->smp, ['Matematika']], ['IX-MTs', $this->mts, ['Aswaja']]] as [$class, $organization, $names]) {
        $ids = [];

        foreach ($names as $name) {
            $existing = DB::table('ac_subjects')->where('organization_id', $organization)->where('name', $name)->value('id');

            if ($existing === null) {
                $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $organization, 'name' => $name])->assertSessionHasNoErrors();
                $existing = DB::table('ac_subjects')->where('organization_id', $organization)->where('name', $name)->value('id');
            }

            $ids[] = (string) $existing;
        }

        $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => jgbClass($class)->id]), ['subject_ids' => $ids])->assertSessionHasNoErrors();
    }

    foreach ([['IX-A', 'Aswaja', $this->ani], ['IX-B', 'Aswaja', $this->ani], ['IX-C', 'Aswaja', $this->budi], ['VII-A', 'Matematika', $this->ani]] as [$class, $subject, $teacher]) {
        $this->actingAs($this->admin)
            ->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject($class, $subject)->id]), ['teacher_employee_id' => $teacher->id])
            ->assertSessionHasNoErrors();
    }
});

function jgbEmployee(Tenant $tenant, string $name, string $organizationCode): Employee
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

function jgbClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

function jgbClassSubject(string $class, string $subject): ClassSubject
{
    $classId = jgbClass($class)->id;
    $subjectId = DB::table('ac_class_subjects as cs')->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')->where('cs.class_id', $classId)->where('s.name', $subject)->value('cs.subject_id');

    return ClassSubject::query()->withoutGlobalScope('tenant')->where('class_id', $classId)->where('subject_id', $subjectId)->sole();
}

function jgbEntry(string $class, int $day, string $start): ScheduleEntry
{
    return ScheduleEntry::query()->withoutGlobalScope('tenant')->where('class_id', jgbClass($class)->id)->where('day_of_week', $day)->where('start_time', $start)->sole();
}

function jgbSingle(TestCase $test, mixed $user, string $class, string $subject, int $day, string $start, string $end): TestResponse
{
    return jgbAdd($test, $user, $class, $subject, $day, $start, $end, []);
}

/**
 * @param  list<string>  $join  nama kelas yang digabung
 */
function jgbAdd(TestCase $test, mixed $user, string $class, string $subject, int $day, string $start, string $end, array $join): TestResponse
{
    return $test->actingAs($user)->post(route('academic.schedule.store', ['class' => jgbClass($class)->id]), [
        'class_subject_id' => jgbClassSubject($class, $subject)->id, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
        'join_class_ids' => array_map(fn (string $name): string => jgbClass($name)->id, $join),
    ]);
}

/**
 * @param  list<string>  $join
 */
function jgbUpdate(TestCase $test, mixed $user, ScheduleEntry $entry, int $day, string $start, string $end, array $join): TestResponse
{
    return $test->actingAs($user)->patch(route('academic.schedule.update', ['entry' => $entry->id]), [
        'class_subject_id' => $entry->class_subject_id, 'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
        'join_class_ids' => array_map(fn (string $name): string => jgbClass($name)->id, $join),
    ]);
}

/**
 * Baris jadwal Aswaja per kelas: nama kelas => [hari, jam mulai, penanda gabungan].
 *
 * @return array<string, array{0: int, 1: string, 2: string|null}>
 */
function jgbRows(): array
{
    $rows = [];

    foreach (DB::table('ac_schedule_entries as e')->join('ac_classes as c', 'c.id', '=', 'e.class_id')->orderBy('c.name')->get(['c.name', 'e.day_of_week', 'e.start_time', 'e.schedule_group_id']) as $row) {
        $rows[(string) $row->name] = [(int) $row->day_of_week, substr((string) $row->start_time, 0, 5), $row->schedule_group_id === null ? null : (string) $row->schedule_group_id];
    }

    return $rows;
}

test('tambah jadwal gabungan: baris dibuat di semua kelas dengan penanda sama, tanpa bentrok guru; tampil di detail kelas & audit', function () {
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B'])->assertSessionHasNoErrors();

    $rows = jgbRows();
    expect(array_keys($rows))->toBe(['IX-A', 'IX-B'])
        ->and($rows['IX-A'][2])->not->toBeNull()
        ->and($rows['IX-A'][2])->toBe($rows['IX-B'][2])
        ->and($rows['IX-B'][0])->toBe(1)
        ->and($rows['IX-B'][1])->toBe('07:00');

    $this->actingAs($this->operator)
        ->get(route('academic.classes.show', ['class' => jgbClass('IX-B')->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('schedule.0.group', [['class_id' => jgbClass('IX-A')->id, 'class_name' => 'IX-A']])
            // Pilihan gabung: IX-A & IX-C punya Aswaja; IX-C pengampunya berbeda.
            ->where('scheduleJoinOptions.'.jgbClassSubject('IX-B', 'Aswaja')->id.'.0.label', 'IX-A')
            ->where('scheduleJoinOptions.'.jgbClassSubject('IX-B', 'Aswaja')->id.'.0.disabled', false)
            ->where('scheduleJoinOptions.'.jgbClassSubject('IX-B', 'Aswaja')->id.'.1.label', 'IX-C')
            ->where('scheduleJoinOptions.'.jgbClassSubject('IX-B', 'Aswaja')->id.'.1.disabled', true),
        );

    $audit = DB::table('audit_logs')->where('action', 'academic.schedule_entry_added')->orderBy('created_at')->get();
    expect($audit)->toHaveCount(2)
        ->and(json_decode((string) $audit[0]->changes, true)['gabungan'] ?? null)->toBe('IX-A, IX-B');
});

test('gabungan ditolak bila kelas belum punya mapel, pengampu berbeda, lain lembaga, atau guru bentrok di jadwal lain', function () {
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-D'])
        ->assertSessionHasErrors(['join_class_ids' => 'Kelas IX-D belum punya mata pelajaran Aswaja. Tambahkan dulu di kelas itu.']);

    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-C'])
        ->assertSessionHasErrors(['join_class_ids' => 'Pengampu Aswaja di kelas IX-C berbeda. Samakan pengampunya dulu.']);

    jgbAdd($this, $this->admin, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-MTs'])
        ->assertSessionHasErrors(['join_class_ids' => 'Kelas gabungan harus kelas di lembaga dan tahun ajaran yang sama.']);

    // Ani sudah mengajar Matematika VII-A Senin 08:00–09:00.
    jgbSingle($this, $this->operator, 'VII-A', 'Matematika', 1, '08:00', '09:00')->assertSessionHasNoErrors();
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B'])
        ->assertSessionHasErrors('start_time');

    expect(DB::table('ac_schedule_entries')->count())->toBe(1);
});

test('bentrok kelas diperiksa di tiap kelas anggota', function () {
    jgbSingle($this, $this->operator, 'IX-B', 'Aswaja', 2, '07:00', '08:00')->assertSessionHasNoErrors();

    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 2, '07:30', '09:00', ['IX-B'])
        ->assertSessionHasErrors(['start_time' => 'Kelas IX-B: bentrok dengan jadwal kelas ini: Selasa 07.00–08.00 Aswaja.']);
});

test('ubah gabungan: hari/jam berlaku untuk semua; kelas yang dilepas kehilangan barisnya; tinggal satu kelas = jadwal biasa', function () {
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('IX-C', 'Aswaja')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B', 'IX-C'])->assertSessionHasNoErrors();

    // Dari IX-B: pindah ke Kamis 10:00 dan IX-C dilepas.
    jgbUpdate($this, $this->operator, jgbEntry('IX-B', 1, '07:00:00'), 4, '10:00', '11:30', ['IX-A'])->assertSessionHasNoErrors();

    $rows = jgbRows();
    expect(array_keys($rows))->toBe(['IX-A', 'IX-B'])
        ->and($rows['IX-A'][0])->toBe(4)
        ->and($rows['IX-A'][1])->toBe('10:00')
        ->and($rows['IX-A'][2])->toBe($rows['IX-B'][2]);

    // Tanpa kelas gabungan lagi → jadwal biasa; IX-A kehilangan barisnya.
    jgbUpdate($this, $this->operator, jgbEntry('IX-B', 4, '10:00:00'), 4, '10:00', '11:30', [])->assertSessionHasNoErrors();

    $rows = jgbRows();
    expect(array_keys($rows))->toBe(['IX-B'])
        ->and($rows['IX-B'][2])->toBeNull();

    // Mapel baris gabungan tidak bisa diganti.
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 5, '07:00', '08:00', ['IX-C'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Fiqih'])->assertSessionHasNoErrors();
    $fiqih = (string) DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Fiqih')->value('id');
    $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => jgbClass('IX-A')->id]), ['subject_ids' => [$fiqih]])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)->patch(route('academic.schedule.update', ['entry' => jgbEntry('IX-A', 5, '07:00:00')->id]), [
        'class_subject_id' => jgbClassSubject('IX-A', 'Fiqih')->id, 'day_of_week' => 5, 'start_time' => '07:00', 'end_time' => '08:00',
    ])->assertSessionHasErrors(['class_subject_id' => 'Mapel jadwal gabungan tidak bisa diganti. Hapus jadwalnya lalu buat yang baru.']);
});

test('hapus dari satu kelas: kelas lain tetap; tinggal satu kelas jadi jadwal biasa', function () {
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('IX-C', 'Aswaja')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B', 'IX-C'])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)->delete(route('academic.schedule.destroy', ['entry' => jgbEntry('IX-C', 1, '07:00:00')->id]))->assertSessionHasNoErrors();
    $rows = jgbRows();
    expect(array_keys($rows))->toBe(['IX-A', 'IX-B'])->and($rows['IX-A'][2])->not->toBeNull();

    $this->actingAs($this->operator)->delete(route('academic.schedule.destroy', ['entry' => jgbEntry('IX-B', 1, '07:00:00')->id]))->assertSessionHasNoErrors();
    $rows = jgbRows();
    expect(array_keys($rows))->toBe(['IX-A'])->and($rows['IX-A'][2])->toBeNull();
});

test('ganti pengampu mapel gabungan ikut mengganti pengampu di kelas gabungan; lepas mapel membubarkan gabungan dua kelas', function () {
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B'])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)
        ->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('IX-A', 'Aswaja')->id]), ['teacher_employee_id' => $this->budi->id])
        ->assertSessionHasNoErrors();

    expect(jgbClassSubject('IX-B', 'Aswaja')->teacher_employee_id)->toBe($this->budi->id);

    // Budi tidak bentrok dengan dirinya sendiri di gabungan; tetapi bentrok dengan jadwal lain tetap dicek.
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('VII-A', 'Matematika')->id]), ['teacher_employee_id' => $this->budi->id])->assertSessionHasNoErrors();
    jgbSingle($this, $this->operator, 'VII-A', 'Matematika', 2, '07:00', '08:00')->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('VII-A', 'Matematika')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)->delete(route('academic.class-subjects.destroy', ['classSubject' => jgbClassSubject('IX-B', 'Aswaja')->id]))->assertSessionHasNoErrors();

    $rows = jgbRows();
    expect($rows['IX-A'][2])->toBeNull();
});

test('honor JP: jadwal gabungan dihitung sekali (jam mati & jam hidup)', function () {
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('IX-C', 'Aswaja')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();
    jgbAdd($this, $this->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B', 'IX-C'])->assertSessionHasNoErrors();
    jgbSingle($this, $this->operator, 'VII-A', 'Matematika', 2, '07:00', '07:45')->assertSessionHasNoErrors();

    $load = app(AcademicTeachingLoad::class);
    $today = $this->current->start_date->addDays(10)->toDateString();

    // Jam mati: Aswaja gabungan 90 menit sekali + Matematika 45 menit.
    expect(array_column($load->weekly($this->tenant->id, [$this->ani->id], $today)[$this->ani->id][$this->smp], 'minutes'))->toEqualCanonicalizing([90, 45]);

    // Jam hidup: tiga catatan Mengajar (satu per kelas) pada satu tanggal = satu pertemuan.
    $monday = $this->current->start_date->startOfWeek()->addWeek()->toDateString();

    foreach (['IX-A', 'IX-B', 'IX-C'] as $class) {
        $entry = jgbEntry($class, 1, '07:00:00');
        DB::table('ac_teaching_records')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'organization_id' => $this->smp, 'academic_year_id' => $this->current->id,
            'class_id' => $entry->class_id, 'class_subject_id' => $entry->class_subject_id, 'schedule_entry_id' => $entry->id, 'date' => $monday,
            'start_time' => '07:00', 'end_time' => '08:30', 'teacher_employee_id' => $this->ani->id, 'status' => 'MENGAJAR', 'source' => 'PETUGAS',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    expect(array_column($load->taught($this->tenant->id, [$this->ani->id], $monday, $monday)[$this->ani->id][$this->smp], 'minutes'))->toBe([90]);
});

// ── AC-12b: sisi guru ────────────────────────────────────────────────────────

/**
 * Gabungan Aswaja IX-A, IX-B, IX-C (Ani) Senin 07:00–08:30; hari ini Senin pekan kedua tahun ajaran, 10:00.
 */
function jgbTeachingSetup(mixed $test): string
{
    $test->actingAs($test->admin)->patch(route('academic.class-subjects.update', ['classSubject' => jgbClassSubject('IX-C', 'Aswaja')->id]), ['teacher_employee_id' => $test->ani->id])->assertSessionHasNoErrors();
    jgbAdd($test, $test->operator, 'IX-A', 'Aswaja', 1, '07:00', '08:30', ['IX-B', 'IX-C'])->assertSessionHasNoErrors();

    $monday = $test->current->start_date->startOfWeek()->addWeeks(2);
    $test->travelTo(new DateTimeImmutable($monday->toDateString().' 10:00:00', new DateTimeZone('Asia/Jakarta')));

    return $monday->toDateString();
}

test('presensi mengajar: gabungan tampil satu pertemuan; dicatat sekali untuk semua kelas; rekap menghitung sekali', function () {
    $date = jgbTeachingSetup($this);

    $this->actingAs($this->operator)
        ->get(route('academic.teaching.index', ['lembaga' => $this->smp, 'tanggal' => $date]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('lessons', 1)
            ->where('lessons.0.class_name', 'IX-A, IX-B, IX-C')
            ->where('lessons.0.grouped', true)
            ->has('lessons.0.entry_ids', 3)
            ->where('lessons.0.teacher.name', 'Ani Guru'));

    $this->actingAs($this->operator)
        ->post(route('academic.teaching.store', ['entry' => jgbEntry('IX-A', 1, '07:00:00')->id]), ['date' => $date, 'status' => 'MENGAJAR'])
        ->assertSessionHasNoErrors();

    $records = DB::table('ac_teaching_records')->where('date', $date)->get();
    expect($records)->toHaveCount(3)
        ->and($records->pluck('status')->unique()->all())->toBe(['MENGAJAR'])
        ->and($records->pluck('schedule_group_id')->unique()->all())->toBe([jgbEntry('IX-A', 1, '07:00:00')->schedule_group_id]);

    $this->actingAs($this->operator)
        ->get(route('academic.teaching.recap', ['lembaga' => $this->smp, 'bulan' => substr($date, 0, 7)]))
        ->assertInertia(function (Assert $page) {
            $ani = collect($page->toArray()['props']['rows'])->firstWhere('name', 'Ani Guru');
            // Dua Senin di bulan itu sampai hari ini (tanpa penggabungan: 6); satu tercatat Mengajar.
            expect($ani['scheduled'])->toBe(2)->and($ani['taught'])->toBe(1)->and($ani['unrecorded'])->toBe(1);
        });
});

test('guru pengganti: satu penunjukan untuk semua kelas gabungan; pengganti tidak bentrok dengan gabungan itu sendiri; batal menghapus semuanya', function () {
    $date = jgbTeachingSetup($this);
    $entryId = jgbEntry('IX-B', 1, '07:00:00')->id;

    // Calon pengganti pertemuan gabungan: Budi tersedia.
    $this->actingAs($this->operator)
        ->get(route('academic.teaching.index', ['lembaga' => $this->smp, 'tanggal' => $date]))
        ->assertInertia(function (Assert $page) {
            $props = $page->toArray()['props'];
            $budi = collect($props['candidates'][$props['lessons'][0]['key']])->firstWhere('label', 'Budi Guru');
            expect($budi['available'])->toBeTrue();
        });

    $this->actingAs($this->operator)
        ->post(route('academic.teaching.store', ['entry' => $entryId]), ['date' => $date, 'status' => 'DIGANTIKAN', 'substitute_employee_id' => $this->budi->id, 'absence_reason' => 'SAKIT'])
        ->assertSessionHasNoErrors();

    expect(DB::table('ac_teaching_records')->where('status', 'DIGANTIKAN')->where('substitute_employee_id', $this->budi->id)->count())->toBe(3);

    // Ganti status lagi (pengganti yang sama) tidak dianggap bentrok dengan pertemuan gabungannya sendiri.
    $this->actingAs($this->operator)
        ->post(route('academic.teaching.store', ['entry' => jgbEntry('IX-C', 1, '07:00:00')->id]), ['date' => $date, 'status' => 'DIGANTIKAN', 'substitute_employee_id' => $this->budi->id, 'absence_reason' => 'IZIN'])
        ->assertSessionHasNoErrors();
    expect(DB::table('ac_teaching_records')->where('absence_reason', 'IZIN')->count())->toBe(3);

    // Tugas menggantikan di Kelas saya: satu tugas.
    $tasks = app(SubstituteTasks::class)->list($this->tenant->id, $this->budi->id);
    expect($tasks)->toHaveCount(1)->and($tasks[0]['class_name'])->toBe('IX-A, IX-B, IX-C');

    $this->actingAs($this->operator)
        ->post(route('academic.substitutes.clear', ['entry' => $entryId]), ['date' => $date])
        ->assertSessionHasNoErrors();
    expect(DB::table('ac_teaching_records')->count())->toBe(0);
});

test('Sudah mengajar & jadwal Kelas saya: gabungan satu baris, dicatat untuk semua kelas', function () {
    $date = jgbTeachingSetup($this);
    $membershipId = (string) DB::table('memberships')->where('tenant_id', $this->tenant->id)->value('id');

    app(ManageTeachingRecords::class)->markTaught($this->tenant->id, jgbEntry('IX-C', 1, '07:00:00')->id, $date, $this->ani->id, $membershipId);
    expect(DB::table('ac_teaching_records')->where('status', 'MENGAJAR')->where('source', 'GURU')->count())->toBe(3);

    // Kedua kali: sudah tercatat.
    expect(fn () => app(ManageTeachingRecords::class)->markTaught($this->tenant->id, jgbEntry('IX-A', 1, '07:00:00')->id, $date, $this->ani->id, $membershipId))
        ->toThrow(TeachingException::class, 'Pertemuan ini sudah tercatat Mengajar.');

    $classIds = [jgbClass('IX-A')->id, jgbClass('IX-B')->id, jgbClass('IX-C')->id];
    $schedule = app(MyClasses::class)->schedule($this->ani->id, $classIds);
    expect($schedule)->toHaveCount(1)->and($schedule[0]['class_name'])->toBe('IX-A, IX-B, IX-C');

    $lessons = app(Lessons::class)->forTeacher($this->tenant->id, $this->ani->id, $date, $date);
    expect($lessons)->toHaveCount(1)->and($lessons[0]['record']['status'] ?? null)->toBe('MENGAJAR');
});

// ── AC-12c: presensi siswa gabungan ──────────────────────────────────────────

test('presensi siswa gabungan: satu lembar berisi semua kelas; tersimpan per kelas sekaligus (semua atau tidak sama sekali)', function () {
    $date = jgbTeachingSetup($this);

    $this->actingAs($this->admin)->post(route('academic.attendance-mode.assign'), [
        'target' => 'lembaga', 'organization_id' => $this->smp, 'mode' => 'PER_PERTEMUAN',
    ])->assertSessionHasNoErrors();

    foreach ([['Ahmad', 'IX-A'], ['Bunga', 'IX-B'], ['Citra', 'IX-C']] as [$name, $class]) {
        $this->actingAs($this->admin)->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp, 'start_date' => $this->current->start_date->toDateString(),
            'entry_type' => 'BARU', 'class_id' => jgbClass($class)->id,
        ])->assertSessionHasNoErrors();
    }

    $ids = [];
    $this->actingAs($this->operator)
        ->get(route('academic.lesson-attendance.show', ['entry' => jgbEntry('IX-B', 1, '07:00:00')->id, 'tanggal' => $date]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $group = $page->toArray()['props']['group'];
            expect(array_map(fn (array $member): string => $member['class']['name'], $group))->toBe(['IX-A', 'IX-B', 'IX-C']);

            foreach ($group as $member) {
                $ids[$member['class']['name']] = $member['sheet']['students'][0]['enrollment_id'];
            }
        });

    // Satu siswa terlewat → ditolak, tidak ada yang tersimpan.
    $this->actingAs($this->operator)
        ->post(route('academic.lesson-attendance.store', ['entry' => jgbEntry('IX-B', 1, '07:00:00')->id]), [
            'date' => $date, 'attendance' => [$ids['IX-A'] => ['status' => 'H'], $ids['IX-B'] => ['status' => 'H']],
        ])
        ->assertSessionHasErrors();
    expect(collect(session('errors')->all())->first())->toBe('Kelas IX-C: pilih status kehadiran untuk: Citra.')
        ->and(DB::table('ac_attendance_sessions')->count())->toBe(0);

    $this->actingAs($this->operator)
        ->post(route('academic.lesson-attendance.store', ['entry' => jgbEntry('IX-B', 1, '07:00:00')->id]), [
            'date' => $date, 'attendance' => [$ids['IX-A'] => ['status' => 'H'], $ids['IX-B'] => ['status' => 'S', 'note' => 'Demam'], $ids['IX-C'] => ['status' => 'H']],
        ])
        ->assertSessionHasNoErrors();

    $sessions = DB::table('ac_attendance_sessions')->get();
    expect($sessions)->toHaveCount(3)
        ->and($sessions->pluck('schedule_group_id')->unique()->all())->toBe([jgbEntry('IX-A', 1, '07:00:00')->schedule_group_id])
        ->and(DB::table('ac_attendance_records')->where('status', 'S')->value('enrollment_id'))->toBe($ids['IX-B']);
});
