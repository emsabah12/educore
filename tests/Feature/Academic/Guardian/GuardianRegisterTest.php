<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\TestCase;

/*
 * Master data orang tua/wali (PRD-002 §29.2–§29.3, AC-16a-2).
 * Data uji: Ahmad (SMP Unit 3), Siti (MDA Unit 3), Budi (MTs Unit 1); belum punya orang tua/wali.
 */

beforeEach(function () {
    $this->seed([FirstTenantSeeder::class, DevAccountsSeeder::class, AcademicDevSeeder::class]);
    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->actingAs(DevAccounts::user('admin.yayasan'));
    [$this->ahmad, $this->siti, $this->budi] = [waliSiswa($this, 'Ahmad Fauzi', 'U3-SMP'), waliSiswa($this, 'Siti Aminah', 'U3-MDA'), waliSiswa($this, 'Budi Santoso', 'U1-MTS')];
});

function waliSiswa(TestCase $test, string $name, string $code): string
{
    $test->post(route('academic.students.store'), [
        'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($test->tenant, $code)->id,
        'start_date' => '2025-07-14', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();

    return (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.id');
}

/**
 * @param  list<array<string, mixed>>  $students
 * @param  array<string, mixed>  $extra
 */
function waliTambah(TestCase $test, array $students, array $extra = []): TestResponse
{
    return $test->post(route('academic.guardians.register'), $extra + [
        'name' => 'Hasan Basri', 'gender' => 'L', 'phone' => '0813-1111-2222', 'nik' => '', 'birth_place' => 'Garut', 'birth_date' => '1980-05-01',
        'life_status' => 'HIDUP', 'last_education' => 'SMA', 'occupation' => 'PETANI', 'income_range' => '1_2_JUTA', 'students' => $students,
    ]);
}

/** @return array<string, mixed> */
function waliAnak(string $student, string $relation = 'AYAH', bool $primary = false): array
{
    return ['id' => $student, 'relation' => $relation, 'primary' => $primary ? '1' : null];
}

function waliId(string $name = 'Hasan Basri'): string
{
    return (string) DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('m.id');
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function waliProps(TestCase $test, string $route, array $query = []): array
{
    $props = [];
    $test->get(route($route, $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props;
}

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function waliNama(TestCase $test, array $query = []): array
{
    return array_column(waliProps($test, 'academic.guardians.index', $query)['guardians']['data'], 'name');
}

/** @param  array<string, mixed>  $changes */
function waliUbah(TestCase $test, string $id, array $changes): TestResponse
{
    return $test->patch(route('academic.guardians.save', ['guardian' => $id]), $changes + [
        'name' => 'Hasan Basri', 'gender' => 'L', 'phone' => '081311112222', 'birth_place' => 'Garut', 'birth_date' => '1980-05-01',
        'life_status' => 'HIDUP', 'last_education' => 'SMA', 'occupation' => 'PETANI', 'income_range' => '1_2_JUTA',
    ]);
}

/** Masuk sebagai orang dengan satu penugasan. */
function waliMasuk(TestCase $test, string $code, string $role): void
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), CoreFixtures::node($test->tenant, $code)), $role);
    $test->flushSession();
    $test->actingAs($user);
}

test('tambah untuk kakak-adik sekaligus: satu orang, dua tautan, data lengkap; audit tanpa nilai', function () {
    waliTambah($this, [waliAnak($this->ahmad), waliAnak($this->siti)], ['nik' => '3205010105800001'])->assertSessionHasNoErrors()->assertRedirect(route('academic.guardians.show', ['guardian' => waliId()]));

    $data = waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian'];
    expect($data)->toMatchArray([
        'name' => 'Hasan Basri', 'phone' => '081311112222', 'birth_place' => 'Garut', 'birth_date' => '1980-05-01', 'life_status' => 'Masih hidup', 'alive' => true,
        'last_education' => 'SMA sederajat', 'occupation' => 'Petani', 'sees_income' => true, 'income' => 'Rp1.000.000 – Rp1.999.999', 'missing' => [], 'other_children' => 0,
    ])->and(array_column($data['children'], 'name'))->toBe(['Ahmad Fauzi', 'Siti Aminah'])
        ->and(array_column($data['children'], 'primary'))->toBe([true, true])
        ->and($data['nik'])->not->toBe('3205010105800001')->and($data['edit']['values'])->not->toHaveKey('nik');

    waliUbah($this, waliId(), ['occupation' => 'BURUH', 'income_range' => ''])->assertSessionHasNoErrors();
    $changes = (string) DB::table('audit_logs')->where('action', 'academic.guardian_updated')->where('subject_id', waliId())->sole()->changes;
    expect(json_decode($changes, true)['field_diubah'])->toBe(['occupation', 'income_range'])
        ->and(waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian']['missing'])->toBe(['Penghasilan']);
});

test('wajib memilih siswa; isian keliru ditolak; gagal satu siswa = tidak ada yang tersimpan', function () {
    waliTambah($this, [])->assertSessionHasErrors('students');
    waliTambah($this, [waliAnak((string) Str::uuid())])->assertSessionHasErrors('students');
    waliTambah($this, [waliAnak($this->ahmad, '')])->assertSessionHasErrors('students.0.relation');
    waliTambah($this, [waliAnak($this->ahmad), waliAnak($this->ahmad, 'WALI')])->assertSessionHasErrors('students.0.id');

    foreach (['name' => '', 'nik' => '123', 'phone' => 'abc', 'occupation' => 'RAJA', 'last_education' => 'TK', 'income_range' => '9', 'life_status' => 'X', 'birth_date' => '2999-01-01'] as $field => $value) {
        waliTambah($this, [waliAnak($this->ahmad)], [$field => $value])->assertSessionHasErrors($field);
    }

    // Siti sudah punya 4 orang tua/wali → seluruh penyimpanan batal, juga untuk Ahmad.
    foreach (range(1, 4) as $i) {
        waliTambah($this, [waliAnak($this->siti, 'WALI')], ['name' => "Wali {$i}", 'phone' => ''])->assertSessionHasNoErrors();
    }

    waliTambah($this, [waliAnak($this->ahmad), waliAnak($this->siti)])->assertSessionHasErrors('form');
    expect(waliId())->toBe('');
});

test('orang yang sudah tercatat hanya ditautkan; HP milik orang lain ditolak; tautkan adiknya belakangan', function () {
    waliTambah($this, [waliAnak($this->ahmad)])->assertSessionHasNoErrors();
    waliTambah($this, [waliAnak($this->siti)], ['occupation' => 'NELAYAN', 'birth_place' => 'Bogor'])->assertSessionHasNoErrors();
    $data = waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian'];
    expect($data)->toMatchArray(['occupation' => 'Petani', 'birth_place' => 'Garut'])->and($data['children'])->toHaveCount(2);

    waliTambah($this, [waliAnak($this->budi)], ['name' => 'Orang Lain'])->assertSessionHasErrors('phone');

    $attach = fn (string $student): TestResponse => $this->post(route('academic.guardians.attach', ['guardian' => waliId()]), ['student_id' => $student, 'relation' => 'WALI']);
    $attach($this->budi)->assertSessionHasNoErrors();
    $attach($this->budi)->assertSessionHasErrors('form');
    expect(DB::table('ac_student_guardians')->where('guardian_membership_id', waliId())->count())->toBe(3);
});

test('yang meninggal tidak bisa menjadi kontak utama atau diberi akun (DO-U4)', function () {
    waliTambah($this, [waliAnak($this->ahmad), waliAnak($this->siti)])->assertSessionHasNoErrors();
    waliTambah($this, [waliAnak($this->ahmad, 'IBU')], ['name' => 'Aminah', 'phone' => '081399998888'])->assertSessionHasNoErrors();
    $link = fn (string $student, string $name): string => (string) DB::table('ac_student_guardians')->where('student_id', $student)->where('guardian_membership_id', waliId($name))->value('id');
    $primary = fn (string $student): mixed => DB::table('ac_student_guardians')->where('student_id', $student)->where('is_primary_contact', true)->value('guardian_membership_id');

    // Ahmad masih punya ibu: penggantinya dipilih dulu.
    waliUbah($this, waliId(), ['life_status' => 'MENINGGAL'])->assertSessionHasErrors('life_status');
    $this->post(route('academic.guardians.primary', ['student' => $this->ahmad, 'guardian' => $link($this->ahmad, 'Aminah')]))->assertSessionHasNoErrors();
    waliUbah($this, waliId(), ['life_status' => 'MENINGGAL', 'occupation' => '', 'last_education' => '', 'income_range' => ''])->assertSessionHasNoErrors();

    // Siti tidak punya orang tua/wali lain: menjadi tanpa kontak utama.
    expect($primary($this->siti))->toBeNull()->and($primary($this->ahmad))->toBe(waliId('Aminah'))
        ->and(waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian']['missing'])->toBe([]);

    $this->post(route('academic.guardians.primary', ['student' => $this->ahmad, 'guardian' => $link($this->ahmad, 'Hasan Basri')]))->assertSessionHasErrors('form');
    $this->post(route('academic.guardian-accounts.store', ['student' => $this->ahmad, 'guardian' => $link($this->ahmad, 'Hasan Basri')]))->assertSessionHasErrors('account');
    $this->post(route('academic.guardians.attach', ['guardian' => waliId()]), ['student_id' => $this->budi, 'relation' => 'AYAH', 'make_primary' => '1'])->assertSessionHasErrors('make_primary');
    $this->post(route('academic.guardians.attach', ['guardian' => waliId()]), ['student_id' => $this->budi, 'relation' => 'AYAH'])->assertSessionHasNoErrors();
    expect($primary($this->budi))->toBeNull();

    // Ibu dilepas: yang tersisa hanya almarhum, jadi tidak perlu (dan tidak bisa) memilih pengganti.
    $this->delete(route('academic.guardians.destroy', ['student' => $this->ahmad, 'guardian' => $link($this->ahmad, 'Aminah')]))->assertSessionHasNoErrors();
    expect($primary($this->ahmad))->toBeNull();

    // Tambah baru yang sudah meninggal dan dicentang kontak utama.
    waliTambah($this, [waliAnak($this->ahmad, 'IBU', true)], ['name' => 'Almarhumah', 'phone' => '', 'life_status' => 'TIDAK_DIKETAHUI'])->assertSessionHasErrors('make_primary');
});

test('daftar: cari nama, HP, nama anak; saringan lembaga & kelengkapan', function () {
    waliTambah($this, [waliAnak($this->ahmad)], ['nik' => '3205010105800001'])->assertSessionHasNoErrors();
    waliTambah($this, [waliAnak($this->budi, 'IBU')], ['name' => 'Aminah 100%', 'phone' => '081399998888', 'occupation' => ''])->assertSessionHasNoErrors();

    expect(waliNama($this))->toBe(['Aminah 100%', 'Hasan Basri'])
        ->and(waliNama($this, ['q' => 'hasan']))->toBe(['Hasan Basri'])
        ->and(waliNama($this, ['q' => '9999-8888']))->toBe(['Aminah 100%'])
        ->and(waliNama($this, ['q' => 'budi san']))->toBe(['Aminah 100%'])
        ->and(waliNama($this, ['q' => '100%']))->toBe(['Aminah 100%'])
        ->and(waliNama($this, ['q' => '%%%']))->toBe([])
        ->and(waliNama($this, ['lembaga' => CoreFixtures::node($this->tenant, 'PONPES-U3')->id]))->toBe(['Hasan Basri'])
        ->and(waliNama($this, ['data' => 'belum']))->toBe(['Aminah 100%']);
    expect(waliProps($this, 'academic.guardians.index', ['data' => 'belum'])['guardians']['data'][0]['missing'])->toBe(['NIK', 'Pekerjaan']);
});

test('cari siswa: hanya yang dikelola; menandai yang sudah tertaut', function () {
    waliTambah($this, [waliAnak($this->ahmad)])->assertSessionHasNoErrors();
    $this->getJson(route('academic.guardians.students', ['q' => 'ah']))->assertUnprocessable();
    $this->getJson(route('academic.guardians.students', ['q' => 'ahmad', 'wali' => waliId()]))->assertOk()
        ->assertJsonPath('results.0.linked', true)->assertJsonPath('results.0.guardians', 1)->assertJsonPath('results.0.place', 'SMP Unit 3');

    waliMasuk($this, 'U3-MDA', 'operator-akademik');
    $this->getJson(route('academic.guardians.students', ['q' => 'ahmad']))->assertOk()->assertJsonPath('results', []);
});

test('hak akses: cakupan anak, jumlah anak lain tanpa nama, penghasilan, dan izin ubah', function () {
    waliTambah($this, [waliAnak($this->ahmad), waliAnak($this->siti)])->assertSessionHasNoErrors();
    waliTambah($this, [waliAnak($this->budi)], ['name' => 'Ayah Budi', 'phone' => ''])->assertSessionHasNoErrors();
    [$hasan, $ayahBudi] = [waliId(), waliId('Ayah Budi')];

    waliMasuk($this, 'U3-MDA', 'operator-akademik');
    expect(waliNama($this))->toBe(['Hasan Basri']);
    $data = waliProps($this, 'academic.guardians.show', ['guardian' => $hasan])['guardian'];
    expect(array_column($data['children'], 'name'))->toBe(['Siti Aminah'])->and($data['other_children'])->toBe(1)->and($data['sees_income'])->toBeTrue();
    $this->get(route('academic.guardians.show', ['guardian' => $ayahBudi]))->assertNotFound();
    waliUbah($this, $ayahBudi, [])->assertNotFound();
    $this->post(route('academic.guardians.attach', ['guardian' => $hasan]), ['student_id' => $this->budi, 'relation' => 'AYAH'])->assertSessionHasErrors('student_id');
    waliTambah($this, [waliAnak($this->budi)], ['name' => 'Baru', 'phone' => ''])->assertSessionHasErrors('students');

    // Kepala Lembaga: lihat tanpa penghasilan, tidak bisa mengubah (DO-U3).
    waliMasuk($this, 'U3-SMP', CoreAccess::ROLE_KEPALA_LEMBAGA);
    $props = waliProps($this, 'academic.guardians.show', ['guardian' => $hasan]);
    expect($props['form'])->toBeNull()->and($props['guardian'])->toMatchArray(['sees_income' => false, 'income' => null, 'edit' => null, 'missing' => ['NIK']])
        ->and(json_encode($props))->not->toContain('1_2_JUTA');
    waliUbah($this, $hasan, [])->assertForbidden();
    waliTambah($this, [waliAnak($this->ahmad)])->assertForbidden();
    $this->getJson(route('academic.guardians.students', ['q' => 'ahmad']))->assertForbidden();

    waliMasuk($this, 'U3-SMP', CoreAccess::ROLE_KOORDINATOR);
    $this->get(route('academic.guardians.index'))->assertForbidden();
    $this->get(route('academic.guardians.show', ['guardian' => $hasan]))->assertForbidden();
});

test('yang juga pegawai: data diri tidak berubah, data tambahan tetap bisa diisi', function () {
    waliTambah($this, [waliAnak($this->ahmad)])->assertSessionHasNoErrors();
    DB::table('hr_employees')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'membership_id' => waliId(), 'created_at' => now(), 'updated_at' => now()]);

    expect(waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian']['edit']['locked'])->toBeTrue();
    $this->patch(route('academic.guardians.save', ['guardian' => waliId()]), ['life_status' => 'HIDUP', 'occupation' => 'WIRASWASTA'])->assertSessionHasNoErrors();
    expect(waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian'])->toMatchArray(['name' => 'Hasan Basri', 'birth_place' => 'Garut', 'phone' => '081311112222', 'occupation' => 'Wiraswasta', 'last_education' => null]);
});

test('keterangan hubungan hanya untuk wali/lainnya; form tanpa isian itu tidak menghapusnya; email kontak', function () {
    waliTambah($this, [waliAnak($this->ahmad, 'WALI') + ['relation_note' => 'Paman'], waliAnak($this->siti) + ['relation_note' => 'Diabaikan']], ['contact_email' => 'hasan@contoh.com'])->assertSessionHasNoErrors();
    $data = fn (): array => waliProps($this, 'academic.guardians.show', ['guardian' => waliId()])['guardian'];
    expect(array_column($data()['children'], 'relation'))->toBe(['Wali (Paman)', 'Ayah'])->and($data()['email'])->toBe('hasan@contoh.com');

    waliUbah($this, waliId(), ['contact_email' => 'salah'])->assertSessionHasErrors('contact_email');

    $update = fn (array $changes): TestResponse => $this->patch(route('academic.guardians.update', [
        'student' => $this->ahmad, 'guardian' => DB::table('ac_student_guardians')->where('student_id', $this->ahmad)->value('id'),
    ]), $changes + ['relation' => 'WALI', 'name' => 'Hasan Basri', 'gender' => 'L', 'phone' => '081311112222']);
    $note = fn (): mixed => DB::table('ac_student_guardians')->where('student_id', $this->ahmad)->value('relation_note');

    $update([])->assertSessionHasNoErrors();
    expect($note())->toBe('Paman')->and($data()['email'])->toBe('hasan@contoh.com');
    $update(['relation_note' => 'Kakek'])->assertSessionHasNoErrors();
    expect($note())->toBe('Kakek');
    $update(['relation' => 'AYAH', 'relation_note' => 'Kakek'])->assertSessionHasNoErrors();
    expect($note())->toBeNull();

    $this->post(route('academic.guardians.attach', ['guardian' => waliId()]), ['student_id' => $this->budi, 'relation' => 'LAINNYA', 'relation_note' => 'Kakak'])->assertSessionHasNoErrors();
    expect(array_column($data()['children'], 'relation'))->toContain('Lainnya (Kakak)');
});
