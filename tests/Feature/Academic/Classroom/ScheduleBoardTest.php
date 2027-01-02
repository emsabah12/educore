<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

require_once __DIR__.'/../../../Support/schedule_helpers.php';

/*
 * Menu Jadwal pelajaran (AC-15a, PRD-002 §28). Hari ini Senin 15 Februari 2027. SMP Unit 3: VII-A & VII-B
 * dengan Matematika (Ani).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-15 09:00', 'Asia/Jakarta'));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->ani = prdEmployee($this->tenant, 'Ani Guru', 'U3-SMP');
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Aljabar'])->assertSessionHasNoErrors();
    $subject = DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Aljabar')->value('id');

    foreach (['VII-A', 'VII-B'] as $name) {
        $this->post(route('academic.classes.store'), ['organization_id' => $this->smp, 'academic_year_id' => $this->year->id, 'grade' => 7, 'name' => $name])->assertSessionHasNoErrors();
        $this->post(route('academic.class-subjects.store', ['class' => prdClass($name)->id]), ['subject_ids' => [$subject]])->assertSessionHasNoErrors();
        $this->patch(route('academic.class-subjects.update', ['classSubject' => prdClassSubject($name, 'Aljabar')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();
    }
});

/**
 * @param  array<string, string>  $query
 * @return array<string, mixed>
 */
function boardProps(TestCase $test, array $query = []): array
{
    $props = [];
    $test->get(route('academic.schedule-board', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $page->component('academic/schedule-board');
        $props = $page->toArray()['props'];
    });

    return $props;
}

test('bawaan: tahun berjalan & kelas pertama; ?kelas= memilih lembaga & tahunnya; tambah dari sini kembali ke sini', function () {
    $b = prdClass('VII-B');
    $url = route('academic.schedule-board', ['kelas' => $b->id]);

    $this->from($url)->post(route('academic.schedule.store', ['class' => $b->id]), [
        'class_subject_id' => prdClassSubject('VII-B', 'Aljabar')->id, 'day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '08:20',
    ])->assertSessionHasNoErrors()->assertRedirect($url);

    $first = boardProps($this, ['lembaga' => $this->smp]);
    expect($first['filters'])->toBe(['lembaga' => $this->smp, 'tahun' => $this->year->id, 'jadwal' => null])
        ->and($first['selected'])->toBe(prdClass('VII-A')->id)
        ->and(array_column($first['classes'], 'label'))->toBe(['VII-A', 'VII-B'])
        ->and($first['schedule'])->toBe([])
        ->and($first['canManage'])->toBeTrue()
        ->and($first['lessonSlots'])->toBeNull();

    $linked = boardProps($this, ['kelas' => $b->id]);
    expect($linked['filters'])->toMatchArray(['lembaga' => $this->smp])
        ->and($linked['selected'])->toBe($b->id)
        ->and($linked['schedule'])->toHaveCount(1)
        ->and($linked['schedule'][0])->toMatchArray(['day' => 1, 'start' => '07:00', 'end' => '08:20', 'teacher' => 'Ani Guru']);

    // Kelas nonaktif atau ID asal-asalan: kembali ke pilihan bawaan.
    $b->update(['is_active' => false]);
    expect(boardProps($this, ['kelas' => $b->id])['selected'])->toBe(prdClass('VII-A')->id)
        ->and(boardProps($this, ['lembaga' => $this->smp, 'kelas' => 'x', 'tahun' => (string) Str::uuid(), 'jadwal' => (string) Str::uuid()])['filters'])
        ->toMatchArray(['tahun' => $this->year->id, 'jadwal' => null]);
});

test('jadwal khusus: isi periode & peringatan draf; periode selesai hanya dibaca', function () {
    prdRow('VII-A', 'Aljabar', 1, '07:00', '08:20');
    $draft = prdPeriod($this->tenant, $this->smp, $this->year->id, '2027-03-01', '2027-03-20', SchedulePeriod::DRAFT);
    $past = prdPeriod($this->tenant, $this->smp, $this->year->id, '2027-01-04', '2027-01-08');
    prdRow('VII-A', 'Aljabar', 2, '08:00', '09:00', $draft->id);
    prdRow('VII-B', 'Aljabar', 2, '08:30', '09:30', $draft->id);
    $class = prdClass('VII-A')->id;

    $props = boardProps($this, ['kelas' => $class, 'jadwal' => $draft->id]);
    expect(array_column($props['options']['periods'], 'label'))->toBe(['Ramadan (Draf)', 'Ramadan (Selesai)'])
        ->and($props['period'])->toBe(['id' => $draft->id, 'draft' => true])
        ->and(array_column($props['schedule'], 'day'))->toBe([2])
        ->and($props['warnings'])->toHaveCount(1)
        ->and($props['canManage'])->toBeTrue();

    expect(boardProps($this, ['kelas' => $class, 'jadwal' => $past->id])['canManage'])->toBeFalse()
        ->and(boardProps($this, ['kelas' => $class])['schedule'][0]['day'])->toBe(1);
});

test('hak akses: kepala lembaga hanya membaca & tidak melihat draf; lembaga di luar cakupan tidak terbuka; tanpa izin 403', function () {
    $draft = prdPeriod($this->tenant, $this->smp, $this->year->id, '2027-03-01', '2027-03-20', SchedulePeriod::DRAFT);
    $class = prdClass('VII-A')->id;

    $this->flushSession();
    $this->actingAs(DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME));
    $operator = boardProps($this, ['kelas' => $class]);
    expect($operator['canManage'])->toBeTrue()->and(array_column($operator['options']['organizations'], 'value'))->toBe([$this->smp]);

    $this->flushSession();
    $head = DevAccounts::user('kepala.unit1');
    $this->actingAs($head);
    $other = boardProps($this, ['kelas' => $class, 'lembaga' => $this->smp]);
    expect(array_column($other['options']['organizations'], 'value'))->not->toContain($this->smp)
        ->and($other['filters']['lembaga'])->not->toBe($this->smp)
        ->and($other['selected'])->not->toBe($class)
        ->and($other['canManage'])->toBeFalse();

    $this->flushSession();
    $this->actingAs(DevAccounts::user('pimpinan.ponpes'));
    $viewer = boardProps($this, ['kelas' => $class, 'jadwal' => $draft->id]);
    expect($viewer['filters'])->toMatchArray(['jadwal' => null])
        ->and($viewer['selected'])->toBe($class)
        ->and($viewer['options']['periods'])->toBe([])
        ->and($viewer['canManage'])->toBeFalse();

    $this->flushSession();
    $teacher = DevAccounts::user('guru');
    DevAccounts::chooseWorkspace($this, $teacher, 'U1-MA');
    $this->actingAs($teacher)->get(route('academic.schedule-board'))->assertForbidden();
});

/**
 * @param  array<string, string>  $query
 * @return array<string, mixed>
 */
function boardTeacher(TestCase $test, array $query): array
{
    $props = [];
    $test->get(route('academic.schedule-board.teacher', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $page->component('academic/schedule-board-teacher');
        $props = $page->toArray()['props'];
    });

    return $props;
}

/** Ani juga mengajar Nahwu kelas Ula 1 di MDA Unit 3. */
function boardMda(TestCase $test): string
{
    $mda = CoreFixtures::node($test->tenant, 'U3-MDA')->id;
    $test->post(route('academic.subjects.store'), ['organization_id' => $mda, 'name' => 'Nahwu'])->assertSessionHasNoErrors();
    $year = DB::table('ac_academic_years')->where('tenant_id', $test->tenant->id)->where('is_current', true)->value('id');
    $test->post(route('academic.classes.store'), ['organization_id' => $mda, 'academic_year_id' => $year, 'grade' => 1, 'name' => 'Ula 1'])->assertSessionHasNoErrors();
    $subject = DB::table('ac_subjects')->where('organization_id', $mda)->where('name', 'Nahwu')->value('id');
    $test->post(route('academic.class-subjects.store', ['class' => prdClass('Ula 1')->id]), ['subject_ids' => [$subject]])->assertSessionHasNoErrors();
    DB::table('ac_class_subjects')->where('id', prdClassSubject('Ula 1', 'Nahwu')->id)->update(['teacher_employee_id' => $test->ani->id]);

    return $mda;
}

test('per guru: hanya pengampu, gabungan satu baris, pilihan kelas & mapel yang diampu; tambah dari sini', function () {
    $joined = (string) Str::uuid();
    prdRow('VII-A', 'Aljabar', 1, '07:00', '08:20')->update(['schedule_group_id' => $joined]);
    prdRow('VII-B', 'Aljabar', 1, '07:00', '08:20')->update(['schedule_group_id' => $joined]);
    prdEmployee($this->tenant, 'Budi Tanpa Mapel', 'U3-SMP');

    $props = boardTeacher($this, ['lembaga' => $this->smp]);
    expect($props['teachers'])->toBe([['value' => $this->ani->id, 'label' => 'Ani Guru']])
        ->and($props['selected'])->toBe($this->ani->id)
        ->and(array_map(fn (array $item): string => "{$item['class_name']} {$item['subject']}", $props['assignments']))->toBe(['VII-A Aljabar', 'VII-B Aljabar'])
        ->and($props['schedule'])->toHaveCount(1)
        ->and($props['schedule'][0])->toMatchArray(['class_name' => 'VII-A', 'subject' => 'Aljabar', 'day' => 1])
        ->and(array_column($props['schedule'][0]['group'], 'class_name'))->toBe(['VII-B'])
        ->and(array_keys((array) $props['joinOptions']))->toEqualCanonicalizing(array_column($props['assignments'], 'id'))
        ->and($props['busy'])->toBe([]);

    $url = route('academic.schedule-board.teacher', ['lembaga' => $this->smp, 'guru' => $this->ani->id]);
    $this->from($url)->post(route('academic.schedule.store', ['class' => $props['assignments'][1]['class_id']]), [
        'class_subject_id' => $props['assignments'][1]['id'], 'day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00',
    ])->assertSessionHasNoErrors()->assertRedirect($url);
    expect(array_column(boardTeacher($this, ['lembaga' => $this->smp])['schedule'], 'class_name'))->toBe(['VII-A', 'VII-B']);
});

test('per guru: jam di lembaga lain ditandai sibuk, hanya bila kedua jadwal pernah berlaku bersamaan', function () {
    boardMda($this);
    prdRow('VII-A', 'Aljabar', 1, '07:00', '08:20');
    prdRow('Ula 1', 'Nahwu', 1, '14:00', '15:00');
    $name = DB::table('organizations')->where('id', CoreFixtures::node($this->tenant, 'U3-MDA')->id)->value('name');
    $busy = [['day' => 1, 'start' => '14:00', 'end' => '15:00', 'organization' => $name]];

    $props = boardTeacher($this, ['lembaga' => $this->smp]);
    // Hanya jam & nama lembaga: kelas dan mapel di lembaga lain tidak dibuka.
    expect($props['busy'])->toBe($busy)->and($props['schedule'])->toHaveCount(1);

    // Ramadan SMP (draf) bertemu jadwal reguler MDA.
    $ramadan = prdPeriod($this->tenant, $this->smp, $this->year->id, '2027-03-01', '2027-03-20', SchedulePeriod::DRAFT);
    expect(boardTeacher($this, ['lembaga' => $this->smp, 'jadwal' => $ramadan->id]))->toMatchArray(['busy' => $busy, 'schedule' => []]);

    // MDA juga punya jadwal khusus yang menutup seluruh Ramadan SMP: jadwal reguler MDA tidak lagi bertemu.
    $mdaClass = prdClass('Ula 1');
    $mda = prdPeriod($this->tenant, $mdaClass->organization_id, $mdaClass->academic_year_id, '2027-02-25', '2027-03-25');
    prdRow('Ula 1', 'Nahwu', 3, '20:00', '21:00', $mda->id);
    expect(array_column(boardTeacher($this, ['lembaga' => $this->smp, 'jadwal' => $ramadan->id])['busy'], 'day'))->toBe([3])
        ->and(array_column(boardTeacher($this, ['lembaga' => $this->smp])['busy'], 'day'))->toBe([1, 3]);
});

test('per guru: hak akses sama dengan per kelas', function () {
    $this->flushSession();
    $this->actingAs(DevAccounts::user('pimpinan.ponpes'));
    expect(boardTeacher($this, ['lembaga' => $this->smp]))->toMatchArray(['selected' => $this->ani->id, 'canManage' => false, 'joinOptions' => []]);

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    expect(boardTeacher($this, ['lembaga' => $this->smp, 'guru' => $this->ani->id])['filters']['lembaga'])->not->toBe($this->smp);

    $this->flushSession();
    $teacher = DevAccounts::user('guru');
    DevAccounts::chooseWorkspace($this, $teacher, 'U1-MA');
    $this->actingAs($teacher)->get(route('academic.schedule-board.teacher'))->assertForbidden();
});

/**
 * @param  array<string, string|null>  $query
 * @return array<string, mixed>
 */
function boardRecap(TestCase $test, array $query): array
{
    $recap = [];
    $test->get(route('academic.schedule-board.recap', $query))->assertOk()->assertInertia(function (Assert $page) use (&$recap): void {
        $page->component('academic/schedule-board-recap');
        $recap = $page->toArray()['props']['recap'];
    });

    return $recap;
}

/** @return list<list<list<mixed>>> isi tiap lembar .xlsx */
function boardSheets(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }

        $sheets[] = $rows;
    }

    $reader->close();

    return $sheets;
}

test('rekap jam: gabungan sekali, JP slot & durasi, pengampu tanpa jadwal, tanpa pengampu, JP lembaga lain; unduhan sama', function () {
    boardMda($this);
    $joined = (string) Str::uuid();
    // Gabungan 80 menit; 50 menit; JP tersimpan 3; Nahwu MDA 60 menit. Bawaan honor: lihat minutes_per_jp.
    prdRow('VII-A', 'Aljabar', 1, '07:00', '08:20')->update(['schedule_group_id' => $joined]);
    prdRow('VII-B', 'Aljabar', 1, '07:00', '08:20')->update(['schedule_group_id' => $joined]);
    prdRow('VII-A', 'Aljabar', 1, '09:00', '09:50');
    prdRow('VII-A', 'Aljabar', 2, '07:00', '08:00')->update(['jp_count' => 3]);
    prdRow('Ula 1', 'Nahwu', 1, '14:00', '15:00');
    $this->post(route('hr.payroll.teaching-pay'), ['target' => 'lembaga', 'organization_id' => $this->smp, 'mode' => 'JAM_MATI', 'minutes' => 40, 'rate' => '10.000'])->assertSessionHasNoErrors();
    $this->post(route('hr.payroll.teaching-pay'), ['target' => 'lembaga', 'organization_id' => CoreFixtures::node($this->tenant, 'U3-MDA')->id, 'mode' => 'JAM_MATI', 'minutes' => 30, 'rate' => '10.000'])->assertSessionHasNoErrors();

    // Mapel kedua: diampu Budi (=nama aneh) tanpa jadwal di VII-A, tanpa pengampu tetapi terjadwal di VII-B.
    $budi = prdEmployee($this->tenant, '=Budi', 'U3-SMP');
    $this->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Biologi Dasar'])->assertSessionHasNoErrors();
    $subject = DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Biologi Dasar')->value('id');

    foreach (['VII-A', 'VII-B'] as $name) {
        $this->post(route('academic.class-subjects.store', ['class' => prdClass($name)->id]), ['subject_ids' => [$subject]])->assertSessionHasNoErrors();
    }

    DB::table('ac_class_subjects')->where('id', prdClassSubject('VII-A', 'Biologi Dasar')->id)->update(['teacher_employee_id' => $budi->id]);
    prdRow('VII-B', 'Biologi Dasar', 4, '07:00', '07:40');

    $recap = boardRecap($this, ['lembaga' => $this->smp]);
    $rows = collect($recap['rows'])->keyBy('name');
    expect($recap['minutes_per_jp'])->toBe(40)
        ->and(array_column($recap['rows'], 'name'))->toBe(['=Budi', 'Ani Guru', 'Belum ada pengampu'])
        ->and($rows['Ani Guru'])->toMatchArray(['subjects' => 1, 'classes' => 2, 'days' => 2, 'meetings' => 3, 'jp' => 6, 'elsewhere_jp' => 2])
        ->and($rows['Ani Guru']['details'])->toBe([
            ['classes' => 'VII-A', 'subject' => 'Aljabar', 'meetings' => 2, 'jp' => 4],
            ['classes' => 'VII-A + VII-B', 'subject' => 'Aljabar', 'meetings' => 1, 'jp' => 2],
        ])
        ->and($rows['=Budi'])->toMatchArray(['meetings' => 0, 'jp' => 0, 'details' => []])
        ->and($rows['Belum ada pengampu'])->toMatchArray(['employee_id' => null, 'meetings' => 1, 'jp' => 1])
        ->and($recap['totals'])->toBe(['subjects' => 2, 'classes' => 2, 'days' => 3, 'meetings' => 4, 'jp' => 7]);

    $response = $this->get(route('academic.schedule-board.recap-export', ['lembaga' => $this->smp]))->assertOk();
    $sheets = boardSheets($response->baseResponse->getFile()->getPathname());
    expect($sheets[0])->toContain(['=Budi', 0, 0, 0, 0, 0, 0])->toContain(['Ani Guru', 1, 2, 2, 3, 6, 2])->toContain(['Jumlah', 2, 2, 3, 4, 7, ''])
        ->and($sheets[1])->toContain(['Ani Guru', 'VII-A + VII-B', 'Aljabar', 1, 2]);
});

test('rekap jam periode khusus: isi periode itu; lembaga lain memakai jadwal yang berlaku saat itu', function () {
    boardMda($this);
    prdRow('VII-A', 'Aljabar', 1, '07:00', '09:15');
    prdRow('Ula 1', 'Nahwu', 1, '14:00', '15:30');
    $ramadan = prdPeriod($this->tenant, $this->smp, $this->year->id, '2027-03-01', '2027-03-20', SchedulePeriod::DRAFT);
    prdRow('VII-A', 'Aljabar', 2, '08:00', '08:45', $ramadan->id);
    $ani = fn (?string $period): array => collect(boardRecap($this, ['lembaga' => $this->smp, 'jadwal' => $period])['rows'])->firstWhere('name', 'Ani Guru');

    expect($ani(null))->toMatchArray(['jp' => 3, 'elsewhere_jp' => 2])
        ->and($ani($ramadan->id))->toMatchArray(['jp' => 1, 'meetings' => 1, 'elsewhere_jp' => 2]);

    // MDA juga berjadwal khusus saat itu: reguler MDA tidak dihitung lagi, tetapi rekap reguler tetap.
    $class = prdClass('Ula 1');
    $mda = prdPeriod($this->tenant, $class->organization_id, $class->academic_year_id, '2027-02-25', '2027-03-25');
    prdRow('Ula 1', 'Nahwu', 3, '20:00', '20:45', $mda->id);
    expect($ani($ramadan->id)['elsewhere_jp'])->toBe(1)->and($ani(null)['elsewhere_jp'])->toBe(2);
});

test('cetak: per kelas & per guru; pilihan yang tidak dikenal 404; hak akses sama', function () {
    prdRow('VII-A', 'Aljabar', 1, '07:00', '08:20');
    $class = prdClass('VII-A')->id;
    $print = fn (array $query): TestResponse => $this->get(route('academic.schedule-board.print', $query));

    $print(['kelas' => $class])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('print/schedule')->where('title', 'Kelas VII-A')->has('schedule', 1)->where('busy', [])
        ->where('subtitle', 'Tahun ajaran '.$this->year->name.', jadwal reguler')
        ->where('backUrl', fn (string $url): bool => str_contains($url, 'kelas='.$class)));
    $print(['lembaga' => $this->smp, 'guru' => $this->ani->id])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('title', 'Ani Guru')->where('schedule.0.class_name', 'VII-A'));

    $print(['lembaga' => $this->smp])->assertNotFound();
    $print(['lembaga' => $this->smp, 'guru' => (string) Str::uuid()])->assertNotFound();
    prdClass('VII-A')->update(['is_active' => false]);
    $print(['kelas' => $class])->assertNotFound();
    prdClass('VII-A')->update(['is_active' => true]);

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $print(['kelas' => $class])->assertNotFound();
    expect(array_column(boardRecap($this, ['lembaga' => $this->smp])['rows'], 'name'))->not->toContain('Ani Guru');

    $this->flushSession();
    $teacher = DevAccounts::user('guru');
    DevAccounts::chooseWorkspace($this, $teacher, 'U1-MA');
    $this->actingAs($teacher);

    foreach (['recap', 'recap-export', 'print'] as $name) {
        $this->get(route('academic.schedule-board.'.$name))->assertForbidden();
    }
});
