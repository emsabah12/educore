<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Foto siswa & pegawai (PRD-012 KT-1).
 *
 * Akun: admin.yayasan (kelola siswa & pegawai), operator.smp (kelola siswa SMP), kepala.unit1 (lihat data pribadi,
 * tidak mengubah), koordinator.mda (lihat siswa tanpa data pribadi).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user('operator.smp');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;

    $this->actingAs($this->admin)->post(route('academic.students.store'), [
        'name' => 'Siti Aminah', 'gender' => 'P', 'organization_id' => $this->smp, 'start_date' => '2025-07-14',
        'entry_type' => 'BARU', 'student_number' => 'S-001', 'nisn' => '0012345678',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.students.store'), [
        'name' => 'Umar Faruq', 'gender' => 'L', 'organization_id' => $this->smp, 'start_date' => '2025-07-14',
        'entry_type' => 'BARU', 'student_number' => 'S-002',
    ])->assertSessionHasNoErrors();
    $this->siti = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', 'Siti Aminah')->value('s.id');
});

/** Gambar JPEG sungguhan (opsional dengan segmen EXIF berisi penanda lokasi palsu). */
function fotoFile(int $width = 900, int $height = 1200, bool $withExif = false, string $name = 'foto.jpg'): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    if ($withExif) {
        $payload = "Exif\0\0GPS-LOKASI-RAHASIA";
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
        $jpeg = substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }

    $path = tempnam(sys_get_temp_dir(), 'foto');
    file_put_contents((string) $path, $jpeg);

    return new UploadedFile((string) $path, $name, null, null, true);
}

test('unggah foto siswa: disimpan ulang 3:4 tanpa EXIF, tampil di detail, bisa diganti & dihapus', function () {
    $this->actingAs($this->operator)
        ->post(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile(1200, 900, withExif: true)])
        ->assertSessionHasNoErrors();

    $path = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('s.id', $this->siti)->value('p.photo_path');
    $stored = (string) Storage::disk('local')->get($path);
    $size = getimagesizefromstring($stored);

    expect($path)->toStartWith("tenants/{$this->tenant->id}/core/person-photos/")
        ->and($size[0] ?? 0)->toBe(600)
        ->and($size[1] ?? 0)->toBe(800)
        ->and($stored)->not->toContain('GPS-LOKASI-RAHASIA')
        ->and(DB::table('audit_logs')->where('action', AuditAction::PERSON_PHOTO_UPDATED)->count())->toBe(1);

    // Detail siswa membawa alamat foto; foto bisa dibuka.
    $url = null;
    $this->actingAs($this->operator)
        ->get(route('academic.students.show', $this->siti))
        ->assertInertia(function (Assert $page) use (&$url) {
            $page->where('photo.canEdit', true)->where('photo.url', function ($value) use (&$url) {
                $url = $value;

                return is_string($value) && str_starts_with($value, "/siswa/{$this->siti}/foto?v=");
            });
        });
    $this->actingAs($this->operator)->get((string) $url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    // Ganti: berkas lama dihapus.
    $this->actingAs($this->operator)
        ->post(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile(400, 600)])
        ->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($path);

    // Hapus.
    $this->actingAs($this->operator)->delete(route('academic.students.photo.destroy', $this->siti))->assertSessionHasNoErrors();
    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(DB::table('audit_logs')->where('action', AuditAction::PERSON_PHOTO_REMOVED)->count())->toBe(1);
    $this->actingAs($this->operator)->get(route('academic.students.photo', $this->siti))->assertNotFound();
});

test('foto siswa: file bukan gambar/terlalu kecil ditolak; JSON untuk unggah massal', function () {
    $text = UploadedFile::fake()->createWithContent('foto.jpg', 'bukan gambar');
    $this->actingAs($this->operator)
        ->post(route('academic.students.photo.store', $this->siti), ['photo' => $text])
        ->assertSessionHasErrors(['photo' => 'Foto harus berupa gambar JPG, PNG, atau WEBP.']);

    $this->actingAs($this->operator)
        ->post(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile(100, 120)])
        ->assertSessionHasErrors('photo');

    $this->actingAs($this->operator)
        ->postJson(route('academic.students.photo.store', $this->siti), ['photo' => $text])
        ->assertStatus(422)
        ->assertJson(['message' => 'Foto harus berupa gambar JPG, PNG, atau WEBP.']);

    $this->actingAs($this->operator)
        ->postJson(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile()])
        ->assertOk()
        ->assertJsonPath('url', fn ($url) => str_starts_with((string) $url, "/siswa/{$this->siti}/foto?v="));
});

test('foto siswa: hak lihat & ubah', function () {
    $this->actingAs($this->admin)->post(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile()])->assertSessionHasNoErrors();

    // Kepala unit 1: tidak melihat siswa SMP (unit 3) → 404.
    $kepala = DevAccounts::user('kepala.unit1');
    $this->actingAs($kepala)->get(route('academic.students.photo', $this->siti))->assertNotFound();

    // Lihat tanpa data pribadi → foto tidak tampil & tidak bisa dibuka; tidak bisa mengubah.
    $koordinator = DevAccounts::user('koordinator.mda');
    $mda = CoreFixtures::node($this->tenant, 'U3-MDA')->id;
    $this->actingAs($this->admin)->post(route('academic.students.store'), [
        'name' => 'Zaid MDA', 'gender' => 'L', 'organization_id' => $mda, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $zaid = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', 'Zaid MDA')->value('s.id');
    $this->actingAs($this->admin)->post(route('academic.students.photo.store', $zaid), ['photo' => fotoFile()])->assertSessionHasNoErrors();

    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);
    $this->actingAs($koordinator)->get(route('academic.students.photo', $zaid))->assertNotFound();
    $this->actingAs($koordinator)
        ->get(route('academic.students.show', $zaid))
        ->assertInertia(fn (Assert $page) => $page->where('photo.url', null)->where('photo.canEdit', false));
    $this->actingAs($koordinator)->post(route('academic.students.photo.store', $zaid), ['photo' => fotoFile()])->assertForbidden();

});

test('unggah foto siswa massal: daftar siswa lembaga dengan kunci nomor induk & NISN', function () {
    $this->actingAs($this->admin)->post(route('academic.students.photo.store', $this->siti), ['photo' => fotoFile()])->assertSessionHasNoErrors();

    $this->actingAs($this->operator)
        ->get(route('academic.students.photos.bulk', ['lembaga' => $this->smp]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('core/photo-bulk')
            ->where('organizationId', $this->smp)
            ->where('uploadUrl', '/siswa/{id}/foto')
            ->where('people', fn ($people) => collect($people)->firstWhere('name', 'Siti Aminah')['keys'] === ['S-001', '0012345678']
                && collect($people)->firstWhere('name', 'Siti Aminah')['hasPhoto'] === true
                && collect($people)->firstWhere('name', 'Umar Faruq')['hasPhoto'] === false));

    $this->actingAs(DevAccounts::user('kepala.unit1'))->get(route('academic.students.photos.bulk'))->assertForbidden();
});

test('foto pegawai: Admin Yayasan mengunggah, kepala melihat tanpa mengubah; unggah massal per lembaga', function () {
    $ma = CoreFixtures::node($this->tenant, 'U1-MA')->id;
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $guru = DevAccounts::user('guru');
    $membership = Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $guru->person_id)->sole();
    $employee = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membership->id, name: 'Guru MA', gender: Gender::Female,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: 'P-777', nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: $ma, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));

    $this->actingAs($this->admin)
        ->post(route('hr.employees.photo.store', $employee->id), ['photo' => fotoFile()])
        ->assertSessionHasNoErrors();

    $kepala = DevAccounts::user('kepala.unit1');
    $this->actingAs($kepala)
        ->get(route('hr.employees.show', $employee->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('photo.canEdit', false)
            ->where('photo.url', fn ($url) => is_string($url) && str_starts_with($url, "/pegawai/{$employee->id}/foto?v=")));
    $this->actingAs($kepala)->get(route('hr.employees.photo', $employee->id))->assertOk();
    $this->actingAs($kepala)->post(route('hr.employees.photo.store', $employee->id), ['photo' => fotoFile()])->assertForbidden();
    $this->actingAs($kepala)->delete(route('hr.employees.photo.destroy', $employee->id))->assertForbidden();
    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);
    $this->actingAs($koordinator)->get(route('hr.employees.photo', $employee->id))->assertNotFound();

    // Siswa & pegawai yang orangnya sama memakai satu foto: foto pegawai = foto orang "guru".
    $this->actingAs($this->admin)
        ->get(route('hr.employees.photos.bulk', ['lembaga' => $ma]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('core/photo-bulk')
            ->where('uploadUrl', '/pegawai/{id}/foto')
            ->where('people', fn ($people) => collect($people)->contains(fn ($p) => $p['keys'] === ['P-777'] && $p['hasPhoto'] === true)));
    $this->actingAs($kepala)->get(route('hr.employees.photos.bulk'))->assertForbidden();
});
