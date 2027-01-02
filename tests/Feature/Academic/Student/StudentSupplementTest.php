<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Dormitory\Contracts\DormitoryResidents;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Data pelengkap siswa & sekolah asal (PRD-002 §29.1–§29.3, AC-16a-1).
 * Data uji: Ahmad di SMP Unit 3 + MDA Unit 3; Siti (adiknya) di MDA Unit 3.
 */

beforeEach(function () {
    $this->seed([FirstTenantSeeder::class, DevAccountsSeeder::class, AcademicDevSeeder::class]);
    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->operator = DevAccounts::user(AcademicDevSeeder::OPERATOR_USERNAME);
    $this->actingAs($this->admin);
    $this->ahmad = suplSiswa($this, 'Ahmad Fauzi', 'U3-SMP');
    $this->siti = suplSiswa($this, 'Siti Aminah', 'U3-MDA');
});

/** @param  array<string, mixed>  $extra */
function suplSiswa(TestCase $test, string $name, string $code, array $extra = []): string
{
    $test->post(route('academic.students.store'), $extra + [
        'name' => $name,
        'gender' => 'L',
        'organization_id' => CoreFixtures::node($test->tenant, $code)->id,
        'start_date' => '2025-07-14',
        'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();

    return (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.id');
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function suplIsian(array $overrides = []): array
{
    return $overrides + [
        'religion' => 'ISLAM', 'address_rt' => '001', 'address_rw' => '12', 'village' => ' Kedoya   Selatan ', 'district' => 'Kebon Jeruk',
        'regency' => 'Jakarta Barat', 'province' => 'DKI Jakarta', 'postal_code' => '11520', 'family_card' => '3173 0512 0101 0001',
        'birth_certificate' => '3173-LU-12042012-0099', 'child_order' => '2', 'sibling_count' => '0', 'residence_type' => 'ORANG_TUA',
        'aid_card' => '', 'uniform_size' => 'L',
    ];
}

/** @param  array<string, mixed>  $data */
function suplSimpan(TestCase $test, string $student, array $data): TestResponse
{
    return $test->patch(route('academic.students.supplement', ['student' => $student]), $data);
}

/** @return array<string, mixed> */
function suplProps(TestCase $test, string $student): array
{
    $props = [];
    $test->get(route('academic.students.show', ['student' => $student]))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props;
}

test('simpan, tampil tersamar, terenkripsi; audit hanya nama isian; simpan ulang tanpa perubahan', function () {
    suplSimpan($this, $this->ahmad, suplIsian())->assertSessionHasNoErrors();
    $props = suplProps($this, $this->ahmad);

    expect($props['supplement'])->toMatchArray([
        'religion' => 'Islam', 'address' => 'RT 001 RW 12, Kedoya Selatan, Kec. Kebon Jeruk, Jakarta Barat, DKI Jakarta 11520',
        'family_card' => '•••• 0001', 'birth_certificate' => '•••• 0099', 'aid_card' => null, 'child_order' => 2, 'sibling_count' => 0,
        'residence' => 'Bersama orang tua', 'residence_automatic' => false, 'uniform_size' => 'L',
    ])->and($props['manage']['supplement'])->toMatchArray(['family_card' => '3173051201010001', 'sibling_count' => '0', 'aid_card' => '']);

    $stored = (array) DB::table('ac_students')->where('id', $this->ahmad)->first();
    expect(json_encode($stored))->not->toContain('3173051201010001')->not->toContain('LU-12042012');

    $audit = DB::table('audit_logs')->where('action', 'academic.student_updated')->where('subject_id', $this->ahmad);
    expect($audit->count())->toBe(1)
        ->and((string) $audit->value('changes'))->toContain('family_card')->not->toContain('3173')->not->toContain('Kedoya')->not->toContain('ISLAM');

    suplSimpan($this, $this->ahmad, suplIsian())->assertSessionHasNoErrors();
    expect($audit->count())->toBe(1);

    // Dikosongkan = dihapus.
    suplSimpan($this, $this->ahmad, suplIsian(['family_card' => '', 'religion' => null]))->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['supplement'])->toMatchArray(['family_card' => null, 'religion' => null]);
});

test('kakak-adik memakai No. KK yang sama (DO-U1); No. KK yang sama dengan NIK siswa ditolak', function () {
    suplSimpan($this, $this->ahmad, suplIsian())->assertSessionHasNoErrors();
    suplSimpan($this, $this->siti, suplIsian())->assertSessionHasNoErrors();

    $nik = '3173051204120002';
    $hasan = suplSiswa($this, 'Hasan', 'U3-SMP', ['nik' => $nik]);
    suplSimpan($this, $hasan, suplIsian(['family_card' => $nik]))->assertSessionHasErrors('family_card');
});

test('isian yang keliru ditolak di isiannya', function (string $field, mixed $value) {
    suplSimpan($this, $this->ahmad, suplIsian([$field => $value]))->assertSessionHasErrors($field);
    expect(DB::table('ac_students')->where('id', $this->ahmad)->value('uniform_size'))->toBeNull();
})->with([
    ['religion', 'LAIN'], ['address_rt', '12A'], ['postal_code', '123'], ['family_card', '123'], ['child_order', '0'], ['child_order', '31'],
    ['sibling_count', '-1'], ['residence_type', 'HOTEL'], ['uniform_size', 'XXS'], ['aid_card', '<b>'], ['village', str_repeat('a', 101)],
]);

test('data belum lengkap: NISN & sekolah asal hanya untuk lembaga formal; RT/RW, akta, KIP, seragam tidak dihitung', function () {
    $missing = suplProps($this, $this->ahmad)['supplement']['missing'];
    expect($missing)->toContain('NISN')->toContain('No. KK')->toContain('Sekolah asal (SMP Unit 3)');
    expect(suplProps($this, $this->siti)['supplement']['missing'])->not->toContain('NISN')->toContain('NIK')
        ->and(implode(suplProps($this, $this->siti)['supplement']['missing']))->not->toContain('Sekolah asal');

    suplSimpan($this, $this->ahmad, suplIsian(['address_rt' => '', 'address_rw' => '', 'postal_code' => '', 'birth_certificate' => '', 'uniform_size' => '']))->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['supplement']['missing'])->toBe(['NISN', 'NIK', 'Tempat lahir', 'Tanggal lahir', 'Alamat (jalan/dusun)', 'Sekolah asal (SMP Unit 3)']);
});

test('yang tinggal di asrama otomatis bertempat tinggal Asrama; isian tersimpan tidak berubah', function () {
    suplSimpan($this, $this->ahmad, suplIsian(['residence_type' => 'KOS']))->assertSessionHasNoErrors();
    // Lewat penyedia yang didaftarkan modul Asrama; datanya dipalsukan.
    $this->mock(DormitoryResidents::class)->shouldReceive('placementsOn')->andReturnUsing(fn (string $tenantId, array $ids): array => array_fill_keys($ids, [[]]));

    expect(suplProps($this, $this->ahmad)['supplement'])->toMatchArray(['residence' => 'Asrama', 'residence_automatic' => true])
        ->and(suplProps($this, $this->ahmad)['manage']['supplement']['residence_type'])->toBe('KOS')
        ->and(suplProps($this, $this->siti)['supplement']['missing'])->not->toContain('Tempat tinggal');
});

test('sekolah asal per pendaftaran (DO-U7); form lama yang tidak mengirimnya tidak menghapus', function () {
    $url = fn (string $code): string => route('academic.enrollments.update', ['student' => $this->ahmad, 'enrollment' => DB::table('ac_enrollments')
        ->where('student_id', $this->ahmad)->where('organization_id', CoreFixtures::node($this->tenant, $code)->id)->value('id')]);
    $base = ['student_number' => 'SMP-1', 'start_date' => '2025-07-14', 'entry_type' => 'BARU'];
    $this->post(route('academic.enrollments.store', ['student' => $this->ahmad]), ['organization_id' => CoreFixtures::node($this->tenant, 'U3-SMK')->id, 'start_date' => '2025-07-15', 'entry_type' => 'BARU'])->assertSessionHasNoErrors();

    $this->patch($url('U3-SMP'), $base + ['previous_school' => 'SDN Kedoya 01', 'previous_school_npsn' => '2010 1234', 'previous_certificate_number' => 'DN-01 DI 0001'])->assertSessionHasNoErrors();
    $this->patch($url('U3-SMK'), ['student_number' => '', 'previous_school' => 'SMP Unit 3', 'previous_school_npsn' => '', 'previous_certificate_number' => ''] + $base)->assertSessionHasNoErrors();
    $this->patch($url('U3-SMP'), $base)->assertSessionHasNoErrors();

    $rows = collect(suplProps($this, $this->ahmad)['student']['enrollments']['current'])->keyBy('organization_code');
    expect($rows['U3-SMP'])->toMatchArray(['previous_school' => 'SDN Kedoya 01', 'previous_school_npsn' => '20101234', 'previous_certificate_number' => 'DN-01 DI 0001'])
        ->and($rows['U3-SMK'])->toMatchArray(['previous_school' => 'SMP Unit 3', 'previous_school_npsn' => null]);

    $this->patch($url('U3-SMP'), $base + ['previous_school' => 'X', 'previous_school_npsn' => '123'])->assertSessionHasErrors('previous_school_npsn');
});

test('hak akses: kepala melihat tanpa form, operator lembaga lain 404, tanpa izin data pribadi tidak dikirim', function () {
    suplSimpan($this, $this->ahmad, suplIsian())->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs($this->operator);
    suplSimpan($this, $this->ahmad, suplIsian(['uniform_size' => 'M']))->assertSessionHasNoErrors();
    suplSimpan($this, $this->siti, suplIsian())->assertNotFound();

    // Koordinator hanya punya izin lihat siswa.
    $user = User::factory()->create();
    $assignment = CoreFixtures::assign(CoreFixtures::member($user, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMP'));
    CoreFixtures::assignmentRole($assignment, CoreAccess::ROLE_KOORDINATOR);
    $this->flushSession();
    $this->actingAs($user);
    expect(suplProps($this, $this->ahmad))->toMatchArray(['supplement' => null, 'manage' => null]);
    suplSimpan($this, $this->ahmad, suplIsian())->assertForbidden();
});

test('kesehatan: tersimpan terenkripsi, audit nama isian saja (DO-U8), isian keliru ditolak', function () {
    $save = fn (array $data): TestResponse => $this->patch(route('academic.students.health', ['student' => $this->ahmad]), $data);
    $save(['blood_type' => 'O', 'allergies' => '  Udang dan kacang ', 'medical_history' => "Asma\nsejak kecil", 'special_needs' => ['Q', 'A']])->assertSessionHasNoErrors();

    expect(suplProps($this, $this->ahmad)['health'])->toBe([
        'needs' => ['Netra (A)', 'Autis (Q)'], 'blood_type' => 'O', 'allergies' => 'Udang dan kacang', 'medical_history' => "Asma\nsejak kecil", 'special_needs' => ['A', 'Q'],
    ])->and(json_encode(DB::table('ac_student_health')->sole()))->not->toContain('Udang')->not->toContain('Asma');

    $audit = DB::table('audit_logs')->where('action', 'academic.student_updated')->where('subject_id', $this->ahmad);
    expect(json_decode((string) $audit->value('changes'), true))->toBe(['field_diubah' => ['blood_type', 'allergies', 'medical_history', 'special_needs']]);

    // Urutan centang berbeda = tidak ada perubahan.
    $save(['blood_type' => 'O', 'allergies' => 'Udang dan kacang', 'medical_history' => "Asma\nsejak kecil", 'special_needs' => ['A', 'Q']])->assertSessionHasNoErrors();
    expect($audit->count())->toBe(1);

    $save(['special_needs' => ['TIDAK', 'A']])->assertSessionHasErrors('special_needs');
    $save(['special_needs' => ['Z']])->assertSessionHasErrors('special_needs.0');
    $save(['blood_type' => 'C'])->assertSessionHasErrors('blood_type');
    $save(['allergies' => str_repeat('a', 301)])->assertSessionHasErrors('allergies');

    $save(['special_needs' => ['TIDAK']])->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['health'])->toMatchArray(['blood_type' => null, 'allergies' => null, 'needs' => ['Tidak ada']]);
});

test('kesehatan: Kepala Lembaga tidak melihat dan tidak dikirim ke browser (DO-U3); operator lembaga lain 404', function () {
    $url = route('academic.students.health', ['student' => $this->ahmad]);
    $this->patch($url, ['allergies' => 'Udang'])->assertSessionHasNoErrors();

    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMP')), CoreAccess::ROLE_KEPALA_LEMBAGA);
    $this->flushSession();
    $this->actingAs($user);
    $props = suplProps($this, $this->ahmad);
    expect($props['health'])->toBeNull()->and($props['supplement'])->not->toBeNull()->and(json_encode($props))->not->toContain('Udang');
    $this->patch($url, ['allergies' => 'X'])->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->operator);
    $this->patch($url, ['allergies' => 'Kacang'])->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['health']['allergies'])->toBe('Kacang');
    $this->patch(route('academic.students.health', ['student' => $this->siti]), [])->assertNotFound();
});

test('email siswa & alamat sekolah asal', function () {
    suplSimpan($this, $this->ahmad, suplIsian(['contact_email' => 'bukan-email']))->assertSessionHasErrors('contact_email');
    suplSimpan($this, $this->ahmad, suplIsian(['contact_email' => 'ahmad@contoh.com']))->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['supplement']['email'])->toBe('ahmad@contoh.com');

    $enrollment = DB::table('ac_enrollments')->where('student_id', $this->ahmad)->value('id');
    $this->patch(route('academic.enrollments.update', ['student' => $this->ahmad, 'enrollment' => $enrollment]), [
        'student_number' => '', 'start_date' => '2025-07-14', 'entry_type' => 'BARU', 'previous_school' => 'SDN 1', 'previous_school_address' => 'Jl. Raya 1, Garut',
    ])->assertSessionHasNoErrors();
    expect(suplProps($this, $this->ahmad)['student']['enrollments']['current'][0]['previous_school_address'])->toBe('Jl. Raya 1, Garut');
});
