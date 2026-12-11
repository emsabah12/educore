<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Menu "pilih kelas" (UX-10/UX-12, PRD-000 §16, §18): Presensi kelas, Rekap presensi, Kartu RFID siswa, Leger
 * nilai, Rapor. Data uji: SMP Unit 3, tahun berjalan — VII-A (2 siswa, 1 mapel), VII-B (kosong).
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    foreach (['VII-A', 'VII-B'] as $name) {
        $this->actingAs($this->admin)->post(route('academic.classes.store'), [
            'organization_id' => $this->smp, 'academic_year_id' => $this->current->id, 'grade' => 7, 'name' => $name,
        ])->assertSessionHasNoErrors();
    }

    foreach (['Ahmad', 'Bunga'] as $name) {
        $this->actingAs($this->admin)->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp, 'start_date' => $this->current->start_date->toDateString(),
            'entry_type' => 'BARU', 'class_id' => hubClass('VII-A')->id,
        ])->assertSessionHasNoErrors();
    }

    $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Fiqih'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => hubClass('VII-A')->id]), [
        'subject_ids' => [(string) DB::table('ac_subjects')->where('name', 'Fiqih')->value('id')],
    ])->assertSessionHasNoErrors();
});

function hubClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

/**
 * @return array<string, array<string, mixed>> nama kelas => baris
 */
function hubRows(mixed $test, mixed $user, string $route): array
{
    $rows = [];

    $test->actingAs($user)
        ->get(route($route, ['lembaga' => $test->smp]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$rows) {
            $page->component('academic/class-hub');
            $rows = collect($page->toArray()['props']['classes'])->keyBy('name')->all();
        });

    return $rows;
}

test('presensi kelas: daftar kelas dengan status hari ini; menuju lembar presensi kelas', function () {
    $rows = hubRows($this, $this->operator, 'academic.hub.attendance');

    expect(array_keys($rows))->toBe(['VII-A', 'VII-B'])
        ->and($rows['VII-A']['href'])->toBe('/kelas/'.hubClass('VII-A')->id.'/presensi')
        ->and($rows['VII-A']['status'])->toBe('Hari ini belum diisi')
        ->and($rows['VII-A']['members'])->toBe(2)
        ->and($rows['VII-A']['subjects'])->toBe(1);

    // Isi presensi hari ini → status berubah.
    $ids = [];
    $this->actingAs($this->operator)
        ->get(route('academic.attendance.show', ['class' => hubClass('VII-A')->id, 'tanggal' => now('Asia/Jakarta')->toDateString()]))
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = array_column($page->toArray()['props']['sheet']['students'], 'enrollment_id');
        });
    $this->actingAs($this->operator)->post(route('academic.attendance.store', ['class' => hubClass('VII-A')->id]), [
        'date' => now('Asia/Jakarta')->toDateString(),
        'attendance' => array_fill_keys($ids, ['status' => 'H']),
    ])->assertSessionHasNoErrors();

    expect(hubRows($this, $this->operator, 'academic.hub.attendance')['VII-A']['status'])->toBe('Hari ini sudah diisi');

    // Lembaga per pertemuan: diarahkan ke jadwal kelas.
    $this->actingAs($this->admin)->post(route('academic.attendance-mode.assign'), [
        'target' => 'lembaga', 'organization_id' => $this->smp, 'mode' => 'PER_PERTEMUAN',
    ])->assertSessionHasNoErrors();
    $row = hubRows($this, $this->operator, 'academic.hub.attendance')['VII-A'];
    expect($row['href'])->toBe('/kelas/'.hubClass('VII-A')->id.'?tab=jadwal')->and($row['status'])->toBe('Per pertemuan');
});

test('rekap, kartu, leger, rapor: tujuan per kelas; leger & rapor butuh mapel (dan siswa untuk rapor)', function () {
    $a = hubClass('VII-A')->id;

    expect(hubRows($this, $this->operator, 'academic.hub.recap')['VII-A']['href'])->toBe("/kelas/{$a}/rekap-presensi")
        ->and(hubRows($this, $this->operator, 'academic.hub.cards')['VII-B']['href'])->toBe('/kelas/'.hubClass('VII-B')->id.'/kartu');

    $ledger = hubRows($this, $this->operator, 'academic.hub.ledger');
    expect($ledger['VII-A']['href'])->toBe("/kelas/{$a}/leger")
        ->and($ledger['VII-B']['href'])->toBeNull()
        ->and($ledger['VII-B']['note'])->toBe('Belum ada mata pelajaran.');

    $reports = hubRows($this, $this->operator, 'academic.hub.reports');
    expect($reports['VII-A']['href'])->toBe("/kelas/{$a}/rapor")->and($reports['VII-B']['href'])->toBeNull();

    // Proses akhir tahun (UX-12): hanya kelas yang masih punya siswa.
    $yearEnd = hubRows($this, $this->operator, 'academic.hub.year-end');
    expect($yearEnd['VII-A']['href'])->toBe("/kelas/{$a}/akhir-tahun")
        ->and($yearEnd['VII-B']['href'])->toBeNull()
        ->and($yearEnd['VII-B']['note'])->toContain('Tidak ada siswa');
});

test('halaman per kelas kembali ke menu pilih kelasnya, bukan ke detail kelas (UX-12)', function () {
    $class = hubClass('VII-A');
    $query = http_build_query(['lembaga' => $class->organization_id, 'tahun' => $class->academic_year_id]);

    foreach ([
        ["/kelas/{$class->id}/presensi", "/akademik/presensi-kelas?{$query}", 'Presensi kelas'],
        ["/kelas/{$class->id}/rekap-presensi", "/akademik/rekap-presensi?{$query}", 'Rekap presensi'],
        ["/kelas/{$class->id}/kartu", "/akademik/kartu-siswa?{$query}", 'Kartu RFID siswa'],
        ["/kelas/{$class->id}/leger", "/akademik/leger?{$query}", 'Leger nilai'],
        ["/kelas/{$class->id}/rapor", "/akademik/rapor?{$query}", 'Rapor'],
        ["/kelas/{$class->id}/akhir-tahun", "/akademik/akhir-tahun?{$query}", 'Proses akhir tahun'],
    ] as [$url, $back, $label]) {
        $this->actingAs($this->operator)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('backUrl', $back)->where('backLabel', $label));
    }
});

test('hak akses: presensi & kartu untuk pengelola kelas; lihat saja cukup untuk rekap, leger, rapor', function () {
    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);

    $this->actingAs($koordinator)->get(route('academic.hub.attendance'))->assertForbidden();
    $this->actingAs($koordinator)->get(route('academic.hub.cards'))->assertForbidden();
    $this->actingAs($koordinator)->get(route('academic.hub.year-end'))->assertForbidden();
    $this->actingAs($koordinator)->get(route('academic.hub.recap'))->assertOk();
    $this->actingAs($koordinator)->get(route('academic.hub.ledger'))->assertOk();

    // Lembaga di luar cakupan diabaikan (kembali ke lembaga pertama yang terlihat).
    $this->actingAs($koordinator)
        ->get(route('academic.hub.recap', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page->whereNot('filters.lembaga', $this->smp));
});
