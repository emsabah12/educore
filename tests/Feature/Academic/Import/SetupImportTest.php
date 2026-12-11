<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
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
 * Impor kelas & mata pelajaran (AC-13a, PRD-002 §26). SMP Unit 3, tahun ajaran berjalan.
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
        '8,VIII-A,',              // dilewati (dobel di file)
        '13,X-Z,',                // salah tingkat
        '9,IX-A,Siti',            // salah: nama ganda
        '9,IX-B,Joko',            // salah: tidak ditemukan
    ]);

    $preview = impPreview($this, $this->operator, 'kelas');
    expect([$preview['ready'], $preview['skipped'], $preview['error'], $preview['canSave']])->toBe([2, 2, 3, false])
        ->and(collect($preview['rows'])->firstWhere('line', 3)['note'])->toBe('Kelas VII-A sudah ada di tahun ajaran ini.')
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
