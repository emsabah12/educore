<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Cetak kartu identitas (PRD-012 KT-2): desain unggahan per lembaga, cetak (token QR), kode baru, cek keaslian publik.
 *
 * Data uji: SMP Unit 3, kelas VII-A tahun berjalan berisi Siti Aminah (S-001) & Umar Faruq (S-002).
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
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();

    foreach ([['Siti Aminah', 'P', 'S-001', '0012345678'], ['Umar Faruq', 'L', 'S-002', null]] as [$name, $gender, $number, $nisn]) {
        $this->actingAs($this->admin)->post(route('academic.students.store'), [
            'name' => $name, 'gender' => $gender, 'organization_id' => $this->smp, 'start_date' => '2025-07-14',
            'entry_type' => 'BARU', 'student_number' => $number, 'nisn' => $nisn,
        ])->assertSessionHasNoErrors();
    }

    $this->actingAs($this->admin)->post(route('academic.classes.store'), [
        'organization_id' => $this->smp, 'academic_year_id' => $this->year->id, 'grade' => 7, 'name' => 'VII-A',
    ])->assertSessionHasNoErrors();
    $this->classId = (string) DB::table('ac_classes')->where('name', 'VII-A')->value('id');

    $this->actingAs($this->admin)->post(route('academic.class-members.store', ['class' => $this->classId]), [
        'enrollment_ids' => DB::table('ac_enrollments')->where('organization_id', $this->smp)->pluck('id')->all(),
        'start_date' => BusinessClock::todayString(),
    ])->assertSessionHasNoErrors();

    $this->studentId = fn (string $name): string => (string) DB::table('ac_students as s')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', $name)->value('s.id');
});

/** Gambar PNG polos ukuran tertentu (desain kartu). */
function desainFile(int $width = 1011, int $height = 638, string $name = 'desain.png'): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 74, 90, 230));
    $path = (string) tempnam(sys_get_temp_dir(), 'desain');
    imagepng($image, $path);

    return new UploadedFile($path, $name, null, null, true);
}

/** Token QR kartu terkini milik seorang siswa. */
function tokenKartu(string $name): ?string
{
    $token = DB::table('id_cards as c')
        ->join('memberships as m', 'm.id', '=', 'c.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', $name)
        ->whereNull('c.replaced_at')
        ->value('c.verify_token');

    return is_string($token) ? $token : null;
}

test('desain kartu: unggah depan/belakang, rasio & jenis diperiksa, bisa dihapus', function () {
    $save = route('academic.id-cards.design');

    $this->actingAs($this->operator)
        ->post($save, ['organization_id' => $this->smp, 'text_color' => 'GELAP', 'front' => desainFile(800, 800)])
        ->assertSessionHasErrors('front');
    $this->actingAs($this->operator)
        ->post($save, ['organization_id' => $this->smp, 'text_color' => 'GELAP', 'front' => UploadedFile::fake()->create('desain.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('front');
    $this->actingAs($this->operator)
        ->post($save, ['organization_id' => $this->smp, 'text_color' => 'MERAH', 'front' => desainFile()])
        ->assertSessionHasErrors('text_color');

    $this->actingAs($this->operator)
        ->post($save, ['organization_id' => $this->smp, 'text_color' => 'PUTIH', 'front' => desainFile(), 'back' => desainFile()])
        ->assertSessionHasNoErrors();

    $row = DB::table('id_card_designs')->where('organization_id', $this->smp)->sole();
    expect($row->kind)->toBe('SISWA')
        ->and($row->text_color)->toBe('PUTIH')
        ->and(Storage::disk('local')->exists($row->front_path))->toBeTrue()
        ->and(Storage::disk('local')->exists($row->back_path))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', AuditAction::ID_CARD_DESIGN_SAVED)->count())->toBe(1);

    $this->actingAs($this->operator)
        ->get(route('academic.id-cards.index', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page->component('id-cards/index')
            ->where('design.textColor', 'PUTIH')
            ->where('design.front', fn ($url) => str_starts_with((string) $url, "/kartu/siswa/desain/{$this->smp}/depan?v=")));
    $this->actingAs($this->operator)->get("/kartu/siswa/desain/{$this->smp}/depan")->assertOk();

    // Hapus belakang: file lama ikut dihapus, depan tetap.
    $this->actingAs($this->operator)
        ->post($save, ['organization_id' => $this->smp, 'text_color' => 'PUTIH', 'remove_back' => '1'])
        ->assertSessionHasNoErrors();
    expect(DB::table('id_card_designs')->where('id', $row->id)->value('back_path'))->toBeNull()
        ->and(Storage::disk('local')->exists($row->back_path))->toBeFalse()
        ->and(Storage::disk('local')->exists($row->front_path))->toBeTrue();
    $this->actingAs($this->operator)->get("/kartu/siswa/desain/{$this->smp}/belakang")->assertNotFound();
});

test('cetak kartu siswa: token QR dibuat sekali, cetak ulang memakai token yang sama', function () {
    $this->actingAs($this->operator)
        ->get(route('academic.id-cards.index', ['lembaga' => $this->smp, 'kelas' => $this->classId]))
        ->assertInertia(fn (Assert $page) => $page->component('id-cards/index')
            ->where('classId', $this->classId)
            ->where('validUntil', substr((string) $this->year->end_date, 0, 10))
            ->has('people', 2)
            ->where('people.0.name', 'Siti Aminah')
            ->where('people.0.extra', 'NISN 0012345678')
            ->where('people.0.printedAt', null));

    $this->actingAs($this->operator)
        ->post(route('academic.id-cards.print'), ['kelas' => $this->classId, 'siswa' => [($this->studentId)('Siti Aminah')]])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('print/id-cards')
            ->has('cards', 1)
            ->where('cards.0.name', 'Siti Aminah')
            ->where('cards.0.rows.0', ['label' => 'No. induk', 'value' => 'S-001'])
            ->where('cards.0.rows.2', ['label' => 'Kelas', 'value' => 'VII-A'])
            ->where('cards.0.qr', '/kartu/qr/'.tokenKartu('Siti Aminah'))
            ->where('design.title', 'KARTU PELAJAR')
            ->has('notes', 1));

    $token = tokenKartu('Siti Aminah');
    expect($token)->toMatch('/^[0-9a-f]{32}$/')->and(tokenKartu('Umar Faruq'))->toBeNull();

    // Cetak semua (tanpa pilihan) → Umar dapat token baru, Siti tetap.
    $this->actingAs($this->operator)->post(route('academic.id-cards.print'), ['kelas' => $this->classId])
        ->assertInertia(fn (Assert $page) => $page->has('cards', 2));
    expect(tokenKartu('Siti Aminah'))->toBe($token)
        ->and(tokenKartu('Umar Faruq'))->not->toBeNull()
        ->and(DB::table('id_cards')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', AuditAction::ID_CARD_PRINTED)->count())->toBe(2);

    // QR berupa gambar SVG, hanya untuk yang login.
    $this->actingAs($this->operator)->get("/kartu/qr/{$token}")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
});

test('cek keaslian: ASLI, kartu diganti, masa berlaku habis, pemegang keluar, kode tak dikenal', function () {
    $this->actingAs($this->operator)->post(route('academic.id-cards.print'), ['kelas' => $this->classId])->assertOk();
    $siti = (string) tokenKartu('Siti Aminah');
    $umar = (string) tokenKartu('Umar Faruq');
    auth()->logout();

    $this->get("/cek-kartu/{$siti}")
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('public/verify-card')
            ->where('card.valid', true)
            ->where('card.kind', 'Kartu siswa/santri')
            ->where('card.detail', 'VII-A')
            ->where('card.holder', fn ($name) => $name !== 'Siti Aminah' && str_starts_with((string) $name, 'S')));

    // Kode baru (kartu hilang): kartu lama TIDAK BERLAKU; cetak ulang memberi token lain.
    $this->actingAs($this->operator)
        ->post(route('academic.id-cards.replace', ($this->studentId)('Siti Aminah')), ['organization_id' => $this->smp])
        ->assertSessionHasNoErrors();
    $this->get("/cek-kartu/{$siti}")->assertInertia(fn (Assert $page) => $page->where('card.valid', false)
        ->where('card.reason', 'Kartu ini sudah diganti dengan kartu baru.'));
    $this->actingAs($this->operator)->post(route('academic.id-cards.print'), ['kelas' => $this->classId])->assertOk();
    expect(tokenKartu('Siti Aminah'))->not->toBe($siti)
        ->and(DB::table('audit_logs')->where('action', AuditAction::ID_CARD_REPLACED)->count())->toBe(1);

    // Masa berlaku habis.
    DB::table('id_cards')->where('verify_token', $umar)->update(['valid_until' => '2020-01-01']);
    $this->get("/cek-kartu/{$umar}")->assertInertia(fn (Assert $page) => $page->where('card.valid', false)
        ->where('card.reason', 'Masa berlaku kartu sudah habis.'));

    // Pemegang tidak lagi terdaftar.
    $fresh = (string) tokenKartu('Siti Aminah');
    DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->where('s.id', ($this->studentId)('Siti Aminah'))->update(['end_date' => '2025-12-01', 'end_reason' => 'PINDAH']);
    $this->get("/cek-kartu/{$fresh}")->assertInertia(fn (Assert $page) => $page->where('card.valid', false)
        ->where('card.reason', 'Pemegang kartu tidak lagi terdaftar aktif di lembaga ini.'));

    $this->get('/cek-kartu/'.str_repeat('a', 32))->assertNotFound();
    auth()->logout();
    $this->get("/kartu/qr/{$umar}")->assertRedirect();
});

test('kartu pegawai: masa berlaku diisi saat cetak, jabatan tampil di kartu', function () {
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
        ->get(route('hr.id-cards.index', ['lembaga' => $ma]))
        ->assertInertia(fn (Assert $page) => $page->component('id-cards/index')
            ->where('kind', 'pegawai')
            ->where('tabs.siswa', true)
            ->has('people', 1)
            ->where('people.0.number', 'P-777'));

    $print = route('hr.id-cards.print');
    $this->actingAs($this->admin)->post($print, ['lembaga' => $ma])->assertStatus(422);
    $this->actingAs($this->admin)->post($print, ['lembaga' => $ma, 'berlaku' => '2020-01-01'])->assertStatus(422);

    $this->actingAs($this->admin)
        ->post($print, ['lembaga' => $ma, 'berlaku' => '2099-12-31', 'pegawai' => [$employee->id]])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('print/id-cards')
            ->where('design.title', 'KARTU PEGAWAI')
            ->where('cards.0.rows.0', ['label' => 'No. induk', 'value' => 'P-777'])
            ->where('cards.0.validUntil', '31 Desember 2099'));

    $token = (string) DB::table('id_cards')->where('kind', 'PEGAWAI')->value('verify_token');
    auth()->logout();
    $this->get("/cek-kartu/{$token}")->assertInertia(fn (Assert $page) => $page->where('card.valid', true)
        ->where('card.kind', 'Kartu pegawai')
        ->where('card.valid_until', '2099-12-31'));
});

test('izin: kepala & koordinator tidak bisa mencetak; operator SMP tidak menyentuh lembaga lain', function () {
    $kepala = DevAccounts::user('kepala.unit1');
    $this->actingAs($kepala)->get(route('academic.id-cards.index'))->assertForbidden();
    $this->actingAs($kepala)->get(route('hr.id-cards.index'))->assertForbidden();
    $this->actingAs($kepala)->post(route('academic.id-cards.print'), ['kelas' => $this->classId])->assertForbidden();

    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);
    $this->actingAs($koordinator)->get(route('academic.id-cards.index'))->assertForbidden();

    $mts = CoreFixtures::node($this->tenant, 'U1-MTS')->id;
    $this->actingAs($this->operator)
        ->post(route('academic.id-cards.design'), ['organization_id' => $mts, 'text_color' => 'GELAP', 'front' => desainFile()])
        ->assertNotFound();
    $this->actingAs($this->operator)->get(route('hr.id-cards.index'))->assertForbidden();
    $this->actingAs($this->operator)
        ->get(route('academic.id-cards.index'))
        ->assertInertia(fn (Assert $page) => $page->where('tabs.pegawai', false)
            ->where('organizations', fn ($options) => collect($options)->pluck('value')->doesntContain($mts)));
});
