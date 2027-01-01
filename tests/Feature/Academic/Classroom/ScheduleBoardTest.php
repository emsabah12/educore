<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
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
    expect($first['filters'])->toBe(['lembaga' => $this->smp, 'tahun' => $this->year->id, 'kelas' => prdClass('VII-A')->id, 'jadwal' => null])
        ->and(array_column($first['options']['classes'], 'label'))->toBe(['VII-A', 'VII-B'])
        ->and($first['schedule'])->toBe([])
        ->and($first['canManage'])->toBeTrue()
        ->and($first['lessonSlots'])->toBeNull();

    $linked = boardProps($this, ['kelas' => $b->id]);
    expect($linked['filters'])->toMatchArray(['lembaga' => $this->smp, 'kelas' => $b->id])
        ->and($linked['schedule'])->toHaveCount(1)
        ->and($linked['schedule'][0])->toMatchArray(['day' => 1, 'start' => '07:00', 'end' => '08:20', 'teacher' => 'Ani Guru']);

    // Kelas nonaktif atau ID asal-asalan: kembali ke pilihan bawaan.
    $b->update(['is_active' => false]);
    expect(boardProps($this, ['kelas' => $b->id])['filters']['kelas'])->toBe(prdClass('VII-A')->id)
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
        ->and($other['filters']['kelas'])->not->toBe($class)
        ->and($other['canManage'])->toBeFalse();

    $this->flushSession();
    $this->actingAs(DevAccounts::user('pimpinan.ponpes'));
    $viewer = boardProps($this, ['kelas' => $class, 'jadwal' => $draft->id]);
    expect($viewer['filters'])->toMatchArray(['kelas' => $class, 'jadwal' => null])
        ->and($viewer['options']['periods'])->toBe([])
        ->and($viewer['canManage'])->toBeFalse();

    $this->flushSession();
    $teacher = DevAccounts::user('guru');
    DevAccounts::chooseWorkspace($this, $teacher, 'U1-MA');
    $this->actingAs($teacher)->get(route('academic.schedule-board'))->assertForbidden();
});
