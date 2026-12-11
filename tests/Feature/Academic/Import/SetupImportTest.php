<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Import\Setup\ScheduleImport;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Employee\Employee;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor kelas, mata pelajaran (AC-13a), mapel kelas + pengampu (AC-13b) & jadwal (AC-13c), PRD-002 §26. SMP Unit 3, tahun ajaran berjalan.
 * Pegawai aktif SMP: Ani Rahma (nomor induk P-001), Budi Santoso, dan dua pegawai bernama "Siti".
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS')->id;
    $this->current = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    $this->ani = impEmployee($this->tenant, 'Ani Rahma', 'P-001');
    $this->budi = impEmployee($this->tenant, 'Budi Santoso', null);
    impEmployee($this->tenant, 'Siti', null);
    impEmployee($this->tenant, 'Siti', null);

    // Sudah ada: kelas VII-A dan mapel Fiqih (kode FQH); kelompok mapel "Muatan Lokal".
    $this->actingAs($this->admin)->post(route('academic.classes.store'), [
        'organization_id' => $this->smp, 'academic_year_id' => $this->current->id, 'grade' => 7, 'name' => 'VII-A',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Fiqih', 'code' => 'FQH'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.subject-groups.store'), ['organization_id' => $this->smp, 'name' => 'Muatan Lokal'])->assertSessionHasNoErrors();
});

function impEmployee(Tenant $tenant, string $name, ?string $number): Employee
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null,
        phone: null, address: null, employeeNumber: $number, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($tenant, 'U3-SMP')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
        confirmDuplicate: true,
    ));
}

/**
 * @param  list<string>  $lines  baris CSV (baris pertama = judul kolom)
 */
function impUpload(mixed $test, mixed $user, string $kind, string $organizationId, array $lines): void
{
    $test->actingAs($user)->post(route('academic.setup-import.upload', ['jenis' => $kind]), [
        'organization_id' => $organizationId,
        'file' => UploadedFile::fake()->createWithContent("{$kind}.csv", implode("\r\n", $lines)."\r\n"),
    ])->assertSessionHasNoErrors()->assertRedirect(route('academic.setup-import.show', ['jenis' => $kind]));
}

/**
 * @return array<string, mixed>|null
 */
function impPreview(mixed $test, mixed $user, string $kind): ?array
{
    $preview = null;

    $test->actingAs($user)
        ->get(route('academic.setup-import.show', ['jenis' => $kind]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$preview) {
            $page->component('academic/setup-import');
            $preview = $page->toArray()['props']['preview'];
        });

    return $preview;
}

test('impor kelas: pratinjau menandai salah, dilewati, dan siap; simpan hanya bila semua benar; wali kelas lewat nomor induk atau nama', function () {
    $this->actingAs($this->operator)
        ->get(route('academic.setup-import.template', ['jenis' => 'kelas', 'lembaga' => $this->smp]))
        ->assertOk()
        ->assertDownload('template-impor-kelas-u3-smp.xlsx');

    impUpload($this, $this->operator, 'kelas', $this->smp, [
        'tingkat,nama_kelas,wali_kelas',
        '7,VII-B,P-001',          // siap (nomor induk)
        '7,VII-A,',               // dilewati (sudah ada)
        '8,VIII-A,budi  santoso', // siap (nama, spasi & huruf diabaikan)
        '8,VIII-A,',              // salah: dobel dengan baris sebelumnya di file
        '13,X-Z,',                // salah tingkat
        '9,IX-A,Siti',            // salah: nama ganda
        '9,IX-B,Joko',            // salah: tidak ditemukan
    ]);

    $preview = impPreview($this, $this->operator, 'kelas');
    expect([$preview['ready'], $preview['skipped'], $preview['error'], $preview['canSave']])->toBe([2, 1, 4, false])
        ->and(collect($preview['rows'])->firstWhere('line', 3)['note'])->toBe('Kelas VII-A sudah ada di tahun ajaran ini.')
        ->and(collect($preview['rows'])->firstWhere('line', 5)['errors'][0]['message'])->toContain('baris sebelumnya di file ini')
        ->and(collect($preview['rows'])->firstWhere('line', 6)['errors'][0]['message'])->toBe('Isi angka 1 sampai 12.')
        ->and(collect($preview['rows'])->firstWhere('line', 7)['errors'][0]['message'])->toContain('lebih dari satu pegawai bernama "Siti"');

    // Pratinjau tidak menyimpan apa pun; simpan ditolak selama ada baris salah.
    expect(DB::table('ac_classes')->count())->toBe(1);
    $this->actingAs($this->operator)->post(route('academic.setup-import.save', ['jenis' => 'kelas']))->assertSessionHasErrors('save');
    expect(DB::table('ac_classes')->count())->toBe(1);

    impUpload($this, $this->operator, 'kelas', $this->smp, [
        'tingkat,nama_kelas,wali_kelas',
        '7,VII-B,P-001',
        '7,VII-A,',
        '8,VIII-A,Budi Santoso',
    ]);

    $this->actingAs($this->operator)
        ->post(route('academic.setup-import.save', ['jenis' => 'kelas']))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/kelas?lembaga='.$this->smp);

    $classes = DB::table('ac_classes')->where('academic_year_id', $this->current->id)->pluck('homeroom_employee_id', 'name');
    expect($classes->keys()->sort()->values()->all())->toBe(['VII-A', 'VII-B', 'VIII-A'])
        ->and($classes['VII-B'])->toBe($this->ani->id)
        ->and($classes['VIII-A'])->toBe($this->budi->id)
        ->and(DB::table('audit_logs')->where('action', 'academic.class_created')->count())->toBe(3);
});

test('impor mata pelajaran: kelompok harus sudah ada; kode dobel ditolak oleh aturan yang sama dengan tambah satu per satu', function () {
    impUpload($this, $this->operator, 'mapel', $this->smp, [
        'nama;kode_singkat;tingkat_min;tingkat_maks;kelompok',
        'Aqidah Akhlak;aa;7;9;muatan lokal',
        'Fiqih;;;;',
        'Bahasa Arab;FQH;;;',
        'SKI;;9;7;',
        'Tahfidz;;;;Ekstra',
    ]);

    $preview = impPreview($this, $this->operator, 'mapel');
    $rows = collect($preview['rows'])->keyBy('line');
    expect([$preview['ready'], $preview['skipped'], $preview['error']])->toBe([1, 1, 3])
        ->and($rows[2]['cells']['kode_singkat'])->toBe('AA')
        ->and($rows[4]['status'])->toBe('SALAH')
        ->and($rows[6]['errors'][0]['message'])->toContain('Kelompok "Ekstra" belum ada');

    impUpload($this, $this->operator, 'mapel', $this->smp, [
        'nama,kode_singkat,tingkat_min,tingkat_maks,kelompok',
        'Aqidah Akhlak,AA,7,9,Muatan Lokal',
        'Fiqih,,,,',
    ]);

    $this->actingAs($this->operator)->post(route('academic.setup-import.save', ['jenis' => 'mapel']))->assertSessionHasNoErrors();

    $subject = DB::table('ac_subjects')->where('name', 'Aqidah Akhlak')->sole();
    expect($subject->code)->toBe('AA')
        ->and((int) $subject->grade_min)->toBe(7)
        ->and($subject->group_id)->toBe(DB::table('ac_subject_groups')->where('name', 'Muatan Lokal')->value('id'));
});

test('impor mapel kelas: mapel lewat nama/kode, pengampu kosong diisi, pengampu lain tidak diganti, aturan tingkat & dobel', function () {
    $classId = (string) DB::table('ac_classes')->where('name', 'VII-A')->value('id');
    $subjectId = fn (string $name): string => (string) DB::table('ac_subjects')->where('name', $name)->value('id');

    foreach ([['Bahasa Arab', 'BA', null, null], ['Aqidah', null, null, null], ['Matematika', 'MTK', 10, 12]] as [$name, $code, $min, $max]) {
        $this->actingAs($this->admin)->post(route('academic.subjects.store'), [
            'organization_id' => $this->smp, 'name' => $name, 'code' => $code, 'grade_min' => $min, 'grade_max' => $max,
        ])->assertSessionHasNoErrors();
    }

    // Sudah ada di VII-A: Fiqih tanpa pengampu, Aqidah dengan pengampu Budi.
    $this->actingAs($this->admin)->post(route('academic.class-subjects.store', $classId), ['subject_ids' => [$subjectId('Fiqih'), $subjectId('Aqidah')]])->assertSessionHasNoErrors();
    $aqidah = (string) DB::table('ac_class_subjects')->where('subject_id', $subjectId('Aqidah'))->value('id');
    $this->actingAs($this->admin)->patch(route('academic.class-subjects.update', $aqidah), ['teacher_employee_id' => $this->budi->id])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)
        ->get(route('academic.setup-import.template', ['jenis' => 'mapel-kelas', 'lembaga' => $this->smp]))
        ->assertOk()
        ->assertDownload('template-impor-mapel-kelas-u3-smp.xlsx');

    impUpload($this, $this->operator, 'mapel-kelas', $this->smp, [
        'kelas,mapel,pengampu',
        'vii-a,Fiqih,P-001',            // siap: pengampu kosong diisi
        'VII-A,ba,Budi Santoso',        // siap: mapel lewat kode
        'VII-A,Bahasa Arab,',           // salah: dobel di file
        'VII-A,Aqidah,Ani Rahma',       // dilewati: pengampu lain tidak diganti
        'VII-A,Matematika,',            // salah: bukan untuk tingkat 7
        'VII-Z,Fiqih,',                 // salah: kelas tidak ada
        'VII-A,Sejarah,',               // salah: mapel tidak ada
    ]);

    $preview = impPreview($this, $this->operator, 'mapel-kelas');
    $rows = collect($preview['rows'])->keyBy('line');
    expect([$preview['ready'], $preview['skipped'], $preview['error']])->toBe([2, 1, 4])
        ->and($rows[2]['note'])->toContain('pengampu yang masih kosong akan diisi')
        ->and($rows[3]['cells']['mapel'])->toBe('Bahasa Arab')
        ->and($rows[4]['errors'][0]['message'])->toContain('baris sebelumnya di file ini')
        ->and($rows[5]['note'])->toContain('dengan pengampu lain')
        ->and($rows[6]['errors'][0]['message'])->toContain('bukan untuk tingkat 7')
        ->and($rows[7]['errors'][0]['message'])->toContain('Kelas "VII-Z" tidak ada')
        ->and(DB::table('ac_class_subjects')->count())->toBe(2);

    impUpload($this, $this->operator, 'mapel-kelas', $this->smp, [
        'kelas,mapel,pengampu',
        'VII-A,Fiqih,P-001',
        'VII-A,BA,Budi Santoso',
        'VII-A,Aqidah,Ani Rahma',
    ]);

    $this->actingAs($this->operator)
        ->post(route('academic.setup-import.save', ['jenis' => 'mapel-kelas']))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/kelas?lembaga='.$this->smp);

    $teachers = DB::table('ac_class_subjects')->where('class_id', $classId)->pluck('teacher_employee_id', 'subject_id');
    expect($teachers->count())->toBe(3)
        ->and($teachers[$subjectId('Fiqih')])->toBe($this->ani->id)
        ->and($teachers[$subjectId('Bahasa Arab')])->toBe($this->budi->id)
        ->and($teachers[$subjectId('Aqidah')])->toBe($this->budi->id);
});

test('impor jadwal: hari & jam fleksibel, gabungan lewat gabung_dengan, bentrok & aturan gabungan dari ManageSchedule', function () {
    foreach (['VII-B', 'VII-C'] as $name) {
        $this->actingAs($this->admin)->post(route('academic.classes.store'), [
            'organization_id' => $this->smp, 'academic_year_id' => $this->current->id, 'grade' => 7, 'name' => $name,
        ])->assertSessionHasNoErrors();
    }

    $this->actingAs($this->admin)->post(route('academic.subjects.store'), ['organization_id' => $this->smp, 'name' => 'Aqidah', 'code' => 'AQD'])->assertSessionHasNoErrors();

    // Mapel kelas lewat impor AC-13b.
    impUpload($this, $this->operator, 'mapel-kelas', $this->smp, [
        'kelas,mapel,pengampu',
        'VII-A,Fiqih,P-001',
        'VII-B,Fiqih,P-001',
        'VII-C,Fiqih,Budi Santoso',
        'VII-A,Aqidah,Budi Santoso',
    ]);
    $this->actingAs($this->operator)->post(route('academic.setup-import.save', ['jenis' => 'mapel-kelas']))->assertSessionHasNoErrors();

    $classId = fn (string $name): string => (string) DB::table('ac_classes')->where('name', $name)->value('id');
    $aqidahA = (string) DB::table('ac_class_subjects as cs')->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
        ->where('cs.class_id', $classId('VII-A'))->where('s.name', 'Aqidah')->value('cs.id');
    $this->actingAs($this->admin)->post(route('academic.schedule.store', $classId('VII-A')), [
        'class_subject_id' => $aqidahA, 'day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)
        ->get(route('academic.setup-import.template', ['jenis' => 'jadwal', 'lembaga' => $this->smp]))
        ->assertOk()
        ->assertDownload('template-impor-jadwal-u3-smp.xlsx');

    impUpload($this, $this->operator, 'jadwal', $this->smp, [
        'kelas,mapel,hari,jam_mulai,jam_selesai,gabung_dengan',
        'VII-A,Fiqih,Senin,07:00,08:20,VII-B',      // siap: gabungan
        'VII-B,FQH,senin,7.00,08.20,',              // salah: sudah dibuat lewat gabungan baris 2
        'VII-A,Aqidah,Selasa,07:00,08:00,',         // dilewati: sudah ada
        'VII-A,Aqidah,Senin,08:00,09:00,',          // salah: bentrok kelas dengan baris 2
        'VII-C,Fiqih,1,07:00,08:20,',               // siap: hari lewat angka
        'VII-A,Fiqih,Rabu,07:00,08:00,VII-C',       // salah: pengampu VII-C berbeda
        'VII-A,Fiqih,Minggu,10:00,09:00,',          // salah: jam selesai sebelum mulai
        'VII-B,Aqidah,Kamis,07:00,08:00,',          // salah: VII-B belum punya Aqidah
        'VII-A,Fiqih,Funday,25:00,,',               // salah: hari, jam mulai, jam selesai
    ]);

    $preview = impPreview($this, $this->operator, 'jadwal');
    $rows = collect($preview['rows'])->keyBy('line');
    $messages = fn (int $line): string => implode(' | ', array_column($rows[$line]['errors'], 'message'));

    expect([$preview['ready'], $preview['skipped'], $preview['error']])->toBe([2, 1, 6])
        ->and($rows[2]['note'])->toBe('Jadwal gabungan: VII-A, VII-B.')
        ->and($rows[3]['cells'])->toMatchArray(['mapel' => 'Fiqih', 'hari' => 'Senin', 'jam_mulai' => '07:00', 'jam_selesai' => '08:20'])
        ->and($messages(3))->toContain('baris sebelumnya di file ini')
        ->and($rows[4]['status'])->toBe('LEWATI')
        ->and($messages(5))->toContain('Bentrok dengan jadwal kelas ini')
        ->and($rows[6]['cells']['hari'])->toBe('Senin')
        ->and($messages(7))->toContain('Pengampu Fiqih di kelas VII-C berbeda')
        ->and($messages(8))->toContain('sesudah jam mulai')
        ->and($messages(9))->toContain('belum punya mata pelajaran Aqidah')
        ->and(count($rows[10]['errors']))->toBe(3)
        ->and(DB::table('ac_schedule_entries')->count())->toBe(1);

    impUpload($this, $this->operator, 'jadwal', $this->smp, [
        'kelas,mapel,hari,jam_mulai,jam_selesai,gabung_dengan',
        'VII-A,Fiqih,Senin,07:00,08:20,VII-B',
        'VII-A,Aqidah,Selasa,07:00,08:00,',
        'VII-C,Fiqih,Senin,07:00,08:20,',
    ]);

    $this->actingAs($this->operator)
        ->post(route('academic.setup-import.save', ['jenis' => 'jadwal']))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/kelas?lembaga='.$this->smp);

    $monday = DB::table('ac_schedule_entries')->where('day_of_week', 1)->get(['class_id', 'schedule_group_id'])->keyBy('class_id');
    expect(DB::table('ac_schedule_entries')->count())->toBe(4)
        ->and($monday[$classId('VII-A')]->schedule_group_id)->not->toBeNull()
        ->and($monday[$classId('VII-A')]->schedule_group_id)->toBe($monday[$classId('VII-B')]->schedule_group_id)
        ->and($monday[$classId('VII-C')]->schedule_group_id)->toBeNull();
});

test('impor jadwal: pembacaan hari & jam', function () {
    expect(ScheduleImport::parseDay("Jum'at"))->toBe(5)
        ->and(ScheduleImport::parseDay('minggu'))->toBe(7)
        ->and(ScheduleImport::parseDay('8'))->toBeNull()
        ->and(ScheduleImport::parseTime(0.3125))->toBe('07:30')
        ->and(ScheduleImport::parseTime(new DateTimeImmutable('1899-12-30 13:05:00')))->toBe('13:05')
        ->and(ScheduleImport::parseTime('7.5'))->toBeNull()
        ->and(ScheduleImport::parseTime('07.05'))->toBe('07:05')
        ->and(ScheduleImport::parseTime(1.5))->toBeNull();
});

test('hak akses: hanya pengelola kelas; lembaga di luar cakupan 404; batal menghapus file', function () {
    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);
    $this->actingAs($koordinator)->get(route('academic.setup-import.show', ['jenis' => 'kelas']))->assertForbidden();

    $this->actingAs($this->operator)->post(route('academic.setup-import.upload', ['jenis' => 'kelas']), [
        'organization_id' => $this->mts,
        'file' => UploadedFile::fake()->createWithContent('kelas.csv', "tingkat,nama_kelas\r\n7,VII-A\r\n"),
    ])->assertNotFound();

    impUpload($this, $this->operator, 'kelas', $this->smp, ['tingkat,nama_kelas', '7,VII-C']);
    $this->actingAs($this->operator)->post(route('academic.setup-import.cancel', ['jenis' => 'kelas']))->assertRedirect();
    expect(impPreview($this, $this->operator, 'kelas'))->toBeNull();
});
