<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Classroom\ScheduleModeSetting;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Classroom\LessonSlotSet;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Metode jadwal & jam pelajaran (AC-14a, PRD-002 §27.3): mode per jenjang/lembaga, paket jam, slot per hari.
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS')->id;
    $this->mda = CoreFixtures::node($this->tenant, 'U3-MDA')->id;
});

function jplCreate(TestCase $test, string $organizationId, string $name, ?string $copyFrom = null): TestResponse
{
    return $test->actingAs($test->admin)->post(route('academic.lesson-slots.store'), ['organization_id' => $organizationId, 'name' => $name, 'copy_from' => $copyFrom]);
}

function jplSet(string $organizationId, string $name): LessonSlotSet
{
    return LessonSlotSet::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->where('name', $name)->sole();
}

/**
 * @param  list<int>  $days
 * @param  list<array{0: string, 1: string}>  $slots
 */
function jplSave(TestCase $test, LessonSlotSet $set, array $days, array $slots): TestResponse
{
    return $test->actingAs($test->admin)->put(route('academic.lesson-slots.slots', ['set' => $set->id]), [
        'days' => $days, 'slots' => array_map(fn (array $slot): array => ['start' => $slot[0], 'end' => $slot[1]], $slots),
    ]);
}

/** @return list<string> "hari:nomor mulai-selesai" */
function jplRows(LessonSlotSet $set): array
{
    return DB::table('ac_lesson_slots')->where('slot_set_id', $set->id)->orderBy('day_of_week')->orderBy('slot_no')->get()
        ->map(fn ($row): string => "{$row->day_of_week}:{$row->slot_no} ".substr((string) $row->start_time, 0, 5).'-'.substr((string) $row->end_time, 0, 5))->all();
}

test('metode jadwal per jenjang: MTs memakai slot, MDA tetap jam bebas; lembaga tertentu bisa berbeda', function () {
    $mode = app(ScheduleModeSetting::class);
    expect($mode->isSlot($this->tenant->id, $this->mts))->toBeFalse();

    $this->actingAs($this->admin)->post(route('academic.schedule-mode.assign'), ['target' => 'jenjang', 'jenjang' => 'MTS', 'mode' => 'SLOT'])->assertRedirect()->assertSessionHasNoErrors();
    expect($mode->isSlot($this->tenant->id, $this->mts))->toBeTrue()
        ->and($mode->isSlot($this->tenant->id, $this->mda))->toBeFalse()
        ->and($mode->isSlot($this->tenant->id, $this->smp))->toBeFalse();

    $this->actingAs($this->admin)->post(route('academic.schedule-mode.assign'), ['target' => 'lembaga', 'organization_id' => $this->mts, 'mode' => 'BEBAS'])->assertSessionHasNoErrors();
    expect($mode->isSlot($this->tenant->id, $this->mts))->toBeFalse();

    $this->actingAs($this->admin)->post(route('academic.schedule-mode.assign'), ['target' => 'lembaga', 'organization_id' => $this->mts, 'mode' => 'LAIN'])->assertSessionHasErrors('mode');
    $this->actingAs($this->admin)->get(route('academic.calendar.index'))
        ->assertInertia(fn (Assert $page) => $page->has('scheduleModes.rules', 2)->where('scheduleModes.modes.0.label', 'Jam bebas')->has('attendanceModes.modes', 2));
});

test('paket pertama menjadi reguler; slot bernomor menurut jam dan bisa disimpan ke beberapa hari', function () {
    jplCreate($this, $this->smp, ' Reguler ')->assertRedirect()->assertSessionHasNoErrors();
    $set = jplSet($this->smp, 'Reguler');
    expect($set->is_regular)->toBeTrue();

    // Diisi tidak urut; ada istirahat 08.20–08.35.
    jplSave($this, $set, [1, 2], [['08:35', '09:15'], ['07:00', '07:40'], ['7:40', '08:20']])->assertRedirect()->assertSessionHasNoErrors();
    expect(jplRows($set))->toBe(['1:1 07:00-07:40', '1:2 07:40-08:20', '1:3 08:35-09:15', '2:1 07:00-07:40', '2:2 07:40-08:20', '2:3 08:35-09:15']);

    // Jumat lebih pendek; menyimpan ulang satu hari tidak mengubah hari lain; kosong = tanpa pelajaran.
    jplSave($this, $set, [5], [['07:00', '07:35']])->assertSessionHasNoErrors();
    jplSave($this, $set, [2], [])->assertSessionHasNoErrors();
    expect(jplRows($set))->toBe(['1:1 07:00-07:40', '1:2 07:40-08:20', '1:3 08:35-09:15', '5:1 07:00-07:35']);

    $this->actingAs($this->admin)->get(route('academic.lesson-slots.index', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page->component('academic/lesson-slots')->where('usesSlots', false)->has('sets', 1)->where('sets.0.days.5.0.end', '07:35'));
    expect(DB::table('audit_logs')->whereIn('action', ['academic.slot_set_added', 'academic.slots_saved'])->count())->toBe(4);
});

test('slot beririsan, terbalik, tidak lengkap, atau tanpa hari ditolak dan isi lama tetap', function () {
    jplCreate($this, $this->smp, 'Reguler');
    $set = jplSet($this->smp, 'Reguler');
    jplSave($this, $set, [1], [['07:00', '07:40']]);

    jplSave($this, $set, [1], [['07:00', '07:40'], ['07:30', '08:10']])->assertSessionHasErrors(['slots' => '07.00–07.40 dan 07.30–08.10 beririsan.']);
    jplSave($this, $set, [1], [['08:00', '07:40']])->assertSessionHasErrors('slots');
    jplSave($this, $set, [1], [['07:00', '']])->assertSessionHasErrors('slots');
    jplSave($this, $set, [], [['07:00', '07:40']])->assertSessionHasErrors('days');
    jplSave($this, $set, [8], [['07:00', '07:40']])->assertSessionHasErrors('days.0');
    jplSave($this, $set, [1], array_map(fn (int $i): array => [sprintf('%02d:00', $i), sprintf('%02d:30', $i)], range(1, 21)))->assertSessionHasErrors('slots');
    expect(jplRows($set))->toBe(['1:1 07:00-07:40']);
});

test('paket kedua: salin dari reguler, pindah tanda reguler, hapus, nama unik', function () {
    jplCreate($this, $this->smp, 'Reguler');
    $regular = jplSet($this->smp, 'Reguler');
    jplSave($this, $regular, [1], [['07:00', '07:40']]);

    jplCreate($this, $this->smp, 'reguler')->assertSessionHasErrors('name');
    jplCreate($this, $this->smp, 'Ramadan', $regular->id)->assertSessionHasNoErrors();
    $ramadan = jplSet($this->smp, 'Ramadan');
    expect($ramadan->is_regular)->toBeFalse()->and(jplRows($ramadan))->toBe(['1:1 07:00-07:40']);

    jplCreate($this, $this->mda, 'Reguler')->assertSessionHasNoErrors();
    jplCreate($this, $this->mda, 'Salah', $regular->id)->assertSessionHasErrors('copy_from');

    $delete = fn (LessonSlotSet $set): TestResponse => $this->actingAs($this->admin)->delete(route('academic.lesson-slots.destroy', ['set' => $set->id]));
    $delete($regular)->assertSessionHasErrors('form');
    $this->actingAs($this->admin)->patch(route('academic.lesson-slots.update', ['set' => $ramadan->id]), ['name' => 'Ramadan 1448', 'is_regular' => '1'])->assertSessionHasNoErrors();
    expect($ramadan->refresh()->is_regular)->toBeTrue()->and($regular->refresh()->is_regular)->toBeFalse();
    $delete($regular)->assertSessionHasNoErrors();
    $delete($ramadan)->assertSessionHasNoErrors();
    expect(DB::table('ac_lesson_slots')->count())->toBe(0);
});

test('hak akses: operator hanya lembaganya dan tidak bisa mengatur metode; tanpa izin kelola kelas ditolak', function () {
    $operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    jplCreate($this, $this->mts, 'Reguler');
    $foreign = jplSet($this->mts, 'Reguler');

    $this->flushSession();
    $this->actingAs($operator)->get(route('academic.lesson-slots.index'))->assertOk();
    $this->actingAs($operator)->get(route('academic.lesson-slots.index', ['lembaga' => $this->mts]))->assertNotFound();
    $this->actingAs($operator)->put(route('academic.lesson-slots.slots', ['set' => $foreign->id]), ['days' => [1]])->assertNotFound();
    $this->actingAs($operator)->post(route('academic.lesson-slots.store'), ['organization_id' => $this->mts, 'name' => 'X'])->assertNotFound();
    $this->actingAs($operator)->post(route('academic.schedule-mode.assign'), ['target' => 'lembaga', 'organization_id' => $this->smp, 'mode' => 'SLOT'])->assertForbidden();

    $this->flushSession();
    DevAccounts::chooseWorkspace($this, DevAccounts::user('guru'), 'U1-MA');
    $this->actingAs(DevAccounts::user('guru'))->get(route('academic.lesson-slots.index'))->assertForbidden();
});
