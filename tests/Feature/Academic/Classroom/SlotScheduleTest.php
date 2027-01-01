<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Classroom\LessonSlots;
use Modules\Academic\Application\Classroom\ManageLessonSlots;
use Modules\Academic\Application\Classroom\ManageSchedulePeriods;
use Modules\Academic\Application\Import\Setup\ScheduleImport;
use Modules\Academic\Application\Import\Setup\SetupImportContext;
use Modules\Academic\Application\Import\Setup\SetupImportPlan;
use Modules\Academic\Application\Teaching\AcademicTeachingLoad;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Teaching\TeachingStatus;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Payroll\TeachingPaySetting;
use Modules\HR\Application\Payroll\VariablePay;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

require_once __DIR__.'/../../../Support/schedule_helpers.php';

/*
 * Mengisi jadwal lewat slot & JP tersimpan (AC-14b-1, PRD-002 §27.3). Hari ini Senin 15 Februari 2027.
 * SMP Unit 3 bermetode slot; paket Reguler Senin: 07.00 | 07.40 | (istirahat 08.20–08.35) | 08.35–09.15,
 * paket Ramadan Senin: 08.00 | 08.30 | 09.00. VII-A & VII-B: Matematika (Ani).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-15 09:00', 'Asia/Jakarta'));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->ani = prdEmployee($this->tenant, 'Ani Guru', 'U3-SMP');
    $this->actingAs($this->admin);

    $subject = DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Matematika')->value('id');

    if ($subject === null) {
        $this->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Matematika'])->assertSessionHasNoErrors();
        $subject = DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Matematika')->value('id');
    }

    foreach (['VII-A', 'VII-B'] as $name) {
        $this->post(route('academic.classes.store'), ['organization_id' => $this->smp, 'academic_year_id' => $this->year->id, 'grade' => 7, 'name' => $name])->assertSessionHasNoErrors();
        $this->post(route('academic.class-subjects.store', ['class' => prdClass($name)->id]), ['subject_ids' => [$subject]])->assertSessionHasNoErrors();
        $this->patch(route('academic.class-subjects.update', ['classSubject' => prdClassSubject($name, 'Matematika')->id]), ['teacher_employee_id' => $this->ani->id])->assertSessionHasNoErrors();
    }

    $slots = app(ManageLessonSlots::class);
    $this->regularSet = $slots->create($this->tenant->id, $this->smp, 'Reguler', null);
    $slots->saveDays($this->tenant->id, $this->regularSet->id, [1], [['start' => '07:00', 'end' => '07:40'], ['start' => '07:40', 'end' => '08:20'], ['start' => '08:35', 'end' => '09:15']]);
    $this->ramadanSet = $slots->create($this->tenant->id, $this->smp, 'Ramadan', null);
    $slots->saveDays($this->tenant->id, $this->ramadanSet->id, [1], [['start' => '08:00', 'end' => '08:30'], ['start' => '08:30', 'end' => '09:00'], ['start' => '09:00', 'end' => '09:30']]);
    slotMode($this, 'SLOT');
});

function slotMode(TestCase $test, string $mode): void
{
    $test->post(route('academic.schedule-mode.assign'), ['target' => 'lembaga', 'organization_id' => $test->smp, 'mode' => $mode])->assertSessionHasNoErrors();
}

/** @param array<string, mixed> $input */
function slotAdd(TestCase $test, array $input, string $class = 'VII-A'): TestResponse
{
    return $test->post(route('academic.schedule.store', ['class' => prdClass($class)->id]), $input + ['class_subject_id' => prdClassSubject($class, 'Matematika')->id, 'day_of_week' => 1]);
}

/** @return list<string> "hari mulai-selesai jp/jp asal" semua baris jadwal */
function slotRows(): array
{
    return ScheduleEntry::query()->withoutGlobalScope('tenant')->orderBy('start_time')->orderBy('id')->get()
        ->map(fn (ScheduleEntry $row): string => "{$row->day_of_week} ".substr($row->start_time, 0, 5).'-'.substr($row->end_time, 0, 5).' '.($row->jp_count ?? '-').'/'.($row->source_jp_count ?? '-'))->all();
}

/** @return array{jp: int, irregular: int, mode_label: string} */
function slotPay(TestCase $test, string $mode, string $period): array
{
    $test->post(route('hr.payroll.teaching-pay'), ['target' => 'lembaga', 'organization_id' => $test->smp, 'mode' => $mode, 'minutes' => 45, 'rate' => '10.000', 'period' => $period])->assertSessionHasNoErrors();
    $line = app(VariablePay::class)->teaching($test->tenant->id, [$test->ani->id], '2027-02')[$test->ani->id]['lines'][0];

    return ['jp' => $line['jp'], 'irregular' => $line['irregular'], 'mode_label' => $line['mode_label']];
}

test('isi lewat slot: satu baris dengan jam & JP; gabungan ikut; jam ketikan diabaikan', function () {
    slotAdd($this, ['slot_from' => 1, 'slot_to' => 2, 'start_time' => '05:00', 'end_time' => '06:00', 'join_class_ids' => [prdClass('VII-B')->id]])->assertSessionHasNoErrors();
    expect(slotRows())->toBe(['1 07:00-08:20 2/-', '1 07:00-08:20 2/-']);

    $entry = ScheduleEntry::query()->withoutGlobalScope('tenant')->where('class_id', prdClass('VII-A')->id)->sole();
    $this->patch(route('academic.schedule.update', ['entry' => $entry->id]), ['class_subject_id' => $entry->class_subject_id, 'day_of_week' => 1, 'slot_from' => 3, 'slot_to' => 3, 'join_class_ids' => [prdClass('VII-B')->id]])->assertSessionHasNoErrors();
    expect(slotRows())->toBe(['1 08:35-09:15 1/-', '1 08:35-09:15 1/-']);

    $this->get(route('academic.classes.show', ['class' => prdClass('VII-A')->id]))
        ->assertInertia(fn (Assert $page) => $page->where('lessonSlots.set', 'Reguler')->has('lessonSlots.days.1', 3)->where('schedule.0.jp', 1));
});

test('ditolak: melewati istirahat, terbalik, nomor tidak ada, hari tanpa slot, belum dipilih, bentrok', function () {
    slotAdd($this, ['slot_from' => 2, 'slot_to' => 3])->assertSessionHasErrors(['slot_to' => 'Ada istirahat antara jam ke-2 dan ke-3. Buat dua jadwal: sebelum dan sesudah istirahat.']);
    slotAdd($this, ['slot_from' => 2, 'slot_to' => 1])->assertSessionHasErrors('slot_to');
    slotAdd($this, ['slot_from' => 3, 'slot_to' => 4])->assertSessionHasErrors('slot_from');
    slotAdd($this, ['slot_from' => 1, 'slot_to' => 1, 'day_of_week' => 2])->assertSessionHasErrors('slot_from');
    slotAdd($this, ['start_time' => '07:00', 'end_time' => '08:20'])->assertSessionHasErrors(['slot_from', 'slot_to']);
    expect(slotRows())->toBe([]);

    slotAdd($this, ['slot_from' => 1, 'slot_to' => 2])->assertSessionHasNoErrors();
    slotAdd($this, ['slot_from' => 2, 'slot_to' => 2])->assertSessionHasErrors('start_time');
    slotAdd($this, ['slot_from' => 2, 'slot_to' => 2], 'VII-B')->assertSessionHasErrors('start_time');
});

test('pindah metode tidak mengubah jadwal; di jam bebas JP bertahan sampai jamnya diubah', function () {
    slotAdd($this, ['slot_from' => 1, 'slot_to' => 2]);
    slotMode($this, 'BEBAS');
    expect(slotRows())->toBe(['1 07:00-08:20 2/-']);

    $this->get(route('academic.classes.show', ['class' => prdClass('VII-A')->id]))->assertInertia(fn (Assert $page) => $page->where('lessonSlots', null));
    $entry = ScheduleEntry::query()->withoutGlobalScope('tenant')->sole();
    $save = fn (string $end): TestResponse => $this->patch(route('academic.schedule.update', ['entry' => $entry->id]), ['class_subject_id' => $entry->class_subject_id, 'day_of_week' => 1, 'start_time' => '07:00', 'end_time' => $end]);

    $save('08:20')->assertSessionHasNoErrors();
    expect(slotRows())->toBe(['1 07:00-08:20 2/-']);
    $save('08:00')->assertSessionHasNoErrors();
    expect(slotRows())->toBe(['1 07:00-08:00 -/-']);
});

test('jam tepat satu blok slot dikenali; selain itu di luar slot', function () {
    $slots = [['no' => 1, 'start' => '07:00', 'end' => '07:40'], ['no' => 2, 'start' => '07:40', 'end' => '08:20'], ['no' => 3, 'start' => '08:35', 'end' => '09:15']];

    expect(LessonSlots::jpOf($slots, '07:00', '08:20'))->toBe(2)
        ->and(LessonSlots::jpOf($slots, '08:35', '09:15'))->toBe(1)
        ->and(LessonSlots::jpOf($slots, '07:00', '09:15'))->toBeNull()
        ->and(LessonSlots::jpOf($slots, '07:10', '08:20'))->toBeNull()
        ->and(LessonSlots::jpOf($slots, '07:00', '08:00'))->toBeNull()
        ->and(LessonSlots::jpOf([], '07:00', '08:00'))->toBeNull();
});

test('honor memakai JP tersimpan: 2 slot 40 menit = 2 JP walaupun menit per JP 45; jadwal jam bebas tetap dari durasi', function () {
    slotAdd($this, ['slot_from' => 1, 'slot_to' => 2]);
    expect(slotPay($this, TeachingPaySetting::MODE_FIXED, TeachingPaySetting::PERIOD_KEEP))->toBe(['jp' => 2, 'irregular' => 0, 'mode_label' => TeachingPaySetting::modeLabel(TeachingPaySetting::MODE_FIXED)]);

    DB::table('ac_schedule_entries')->update(['jp_count' => null]);
    expect(slotPay($this, TeachingPaySetting::MODE_FIXED, TeachingPaySetting::PERIOD_KEEP))->toMatchArray(['jp' => 1, 'irregular' => 1]);
});

test('periode khusus: paket jam sendiri, JP salinan & asalnya, honor Tetap/Ikut, catatan mengajar menyimpan JP', function () {
    slotAdd($this, ['slot_from' => 1, 'slot_to' => 2]);
    $period = prdPeriod($this->tenant, $this->smp, $this->year->id, status: SchedulePeriod::DRAFT);
    $choose = fn (?string $set): TestResponse => $this->put(route('academic.schedule-periods.slot-set', ['period' => $period->id]), ['slot_set_id' => $set]);

    $choose((string) Str::uuid())->assertSessionHasErrors('slot_set_id');
    $choose($this->ramadanSet->id)->assertSessionHasNoErrors();
    $this->get(route('academic.schedule-periods.show', ['period' => $period->id]))->assertInertia(fn (Assert $page) => $page->where('slotSets.selected', $this->ramadanSet->id)->has('slotSets.options', 1));
    $this->delete(route('academic.lesson-slots.destroy', ['set' => $this->ramadanSet->id]))->assertSessionHasErrors('form');

    // Dipendekkan menjadi satu slot Ramadan: 1 JP, asalnya 2 JP.
    app(ManageSchedulePeriods::class)->copyRegular($this->tenant->id, $period->id, ['07:00-08:20' => ['start' => '08:00', 'end' => '08:30']]);
    expect(slotRows())->toBe(['1 07:00-08:20 2/-', '1 08:00-08:30 1/2']);

    // Form di periode memakai nomor slot paket Ramadan; asal salinan tetap menempel.
    $copied = ScheduleEntry::query()->withoutGlobalScope('tenant')->where('schedule_period_id', $period->id)->sole();
    $this->patch(route('academic.schedule.update', ['entry' => $copied->id]), ['class_subject_id' => $copied->class_subject_id, 'day_of_week' => 1, 'slot_from' => 1, 'slot_to' => 3])->assertSessionHasNoErrors();
    expect(slotRows())->toBe(['1 07:00-08:20 2/-', '1 08:00-09:30 3/2']);
    $period->update(['status' => SchedulePeriod::ACTIVE]);

    expect(slotPay($this, TeachingPaySetting::MODE_FIXED, TeachingPaySetting::PERIOD_KEEP)['jp'])->toBe(2)
        ->and(slotPay($this, TeachingPaySetting::MODE_FIXED, TeachingPaySetting::PERIOD_FOLLOW))->toMatchArray(['jp' => 3, 'mode_label' => TeachingPaySetting::modeLabel(TeachingPaySetting::MODE_FIXED).' (jadwal khusus)']);

    $this->post(route('academic.teaching.store', ['entry' => $copied->id]), ['date' => '2027-02-15', 'status' => TeachingStatus::Taught->value])->assertSessionHasNoErrors();
    expect((array) DB::table('ac_teaching_records')->first(['jp_count', 'source_jp_count']))->toBe(['jp_count' => 3, 'source_jp_count' => 2]);

    // Jadwal berubah sesudahnya: catatan lama tetap.
    DB::table('ac_schedule_entries')->where('id', $copied->id)->update(['jp_count' => null, 'source_jp_count' => null]);
    $jp = fn (bool $follow): array => array_column(app(AcademicTeachingLoad::class)->taught($this->tenant->id, [$this->ani->id], '2027-02-15', '2027-02-15', $follow)[$this->ani->id][$this->smp], 'jp');
    expect($jp(false))->toBe([2])->and($jp(true))->toBe([3]);

    $choose(null)->assertSessionHasNoErrors();
    expect($period->refresh()->slot_set_id)->toBeNull();
});

test('jadwal di luar slot: mapel boleh diganti tanpa mengubah jam; pindah hari wajib memakai slot', function () {
    $entry = prdRow('VII-A', 'Matematika', 1, '07:10', '08:10');
    $this->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Kajian Kitab'])->assertSessionHasNoErrors();
    $subject = DB::table('ac_subjects')->where('organization_id', $this->smp)->where('name', 'Kajian Kitab')->value('id');
    $this->post(route('academic.class-subjects.store', ['class' => prdClass('VII-A')->id]), ['subject_ids' => [$subject]])->assertSessionHasNoErrors();
    $other = prdClassSubject('VII-A', 'Kajian Kitab')->id;
    $save = fn (int $day): TestResponse => $this->patch(route('academic.schedule.update', ['entry' => $entry->id]), ['class_subject_id' => $other, 'day_of_week' => $day, 'slot_from' => '']);

    $save(1)->assertSessionHasNoErrors();
    expect($entry->refresh()->class_subject_id)->toBe($other)->and(slotRows())->toBe(['1 07:10-08:10 -/-']);
    $save(3)->assertSessionHasErrors('slot_from');
});

test('impor jadwal di lembaga slot hanya menerima jam yang tepat satu blok slot', function () {
    $context = new SetupImportContext($this->tenant->id, Organization::query()->withoutGlobalScope('tenant')->findOrFail($this->smp), $this->year);
    $plan = fn (string $start, string $end): SetupImportPlan => app(ScheduleImport::class)->prepare(['kelas' => 'VII-A', 'mapel' => 'Matematika', 'hari' => 'Senin', 'jam_mulai' => $start, 'jam_selesai' => $end], $context);

    expect($plan('07:00', '08:20')->errors)->toBe([])
        ->and($plan('07:00', '09:15')->errors[0]['message'])->toContain('tidak cocok dengan jam pelajaran hari Senin')
        ->and($plan('07:10', '08:20')->errors)->toHaveCount(1);
});
