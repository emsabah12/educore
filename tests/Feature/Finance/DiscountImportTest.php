<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Discount\ManageDiscounts;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor potongan FN-12 (PRD-003 §27). "Hari ini" 5 Nov 2026; tahun ajaran 2026/2027 (Juli–Juni).
 * SMP Unit 3: Ahmad (NIS 2026001), Citra (NISN 0098765432, sudah punya potongan SPP 25%), Dedi (NIS 2026003),
 * Fajar (NIS 2026002, keluar). SPP bulanan Rp150.000; SRG Seragam sekali bayar Rp400.000.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    foreach ([
        ['name' => 'Ahmad Fauzi', 'student_number' => '2026001'],
        ['name' => 'Citra Lestari', 'nisn' => '0098765432', 'gender' => 'P'],
        ['name' => 'Dedi Kurnia', 'student_number' => '2026003'],
        ['name' => 'Fajar Nugraha', 'student_number' => '2026002'],
    ] as $student) {
        $this->post(route('academic.students.store'), array_merge([
            'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        ], $student))->assertSessionHasNoErrors();
    }

    $fajar = DB::table('ac_enrollments')->where('id', fdiEnrollment('Fajar Nugraha'))->first(['id', 'student_id']);
    $this->post(route('academic.enrollments.close', ['student' => $fajar->student_id, 'enrollment' => $fajar->id]), [
        'end_date' => '2026-08-31', 'end_reason' => 'PINDAH',
    ])->assertSessionHasNoErrors();

    $this->spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly)->id;
    $this->srg = app(ManageFeeTypes::class)->create($this->tenant->id, 'SRG', 'Seragam', FeeKind::Once)->id;
    app(ManageFeeRates::class)->set($this->tenant->id, $this->spp, $this->smp->id, $this->year->id, null, '150000', null);
    app(ManageFeeRates::class)->set($this->tenant->id, $this->srg, $this->smp->id, $this->year->id, null, '400000', null);
    app(ManageDiscounts::class)->set($this->tenant->id, $this->smp->id, fdiEnrollment('Citra Lestari'), $this->spp, $this->year->id, 'PERSEN', '25', 'Anak guru', null);
});

function fdiEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

/**
 * Unggah CSV (pemisah ";") dengan kolom template.
 *
 * @param  list<array<string, string>>  $rows
 */
function fdiUpload(mixed $test, array $rows): mixed
{
    $columns = ['nis_atau_nisn', 'kode_jenis_biaya', 'jenis', 'besar', 'mulai_berlaku', 'alasan'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('finance.discount-import.upload'), [
        'organization_id' => $test->smp->id,
        'academic_year_id' => $test->year->id,
        'file' => UploadedFile::fake()->createWithContent('potongan.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function fdiRow(array $values = []): array
{
    return array_merge(['nis_atau_nisn' => '2026001', 'kode_jenis_biaya' => 'SPP', 'jenis' => 'PERSEN', 'besar' => '50', 'alasan' => 'Yatim'], $values);
}

function fdiPreview(mixed $test): mixed
{
    return $test->get(route('finance.discount-import.index', ['lembaga' => $test->smp->id]))->assertOk();
}

/**
 * @return array<string, string> bulan → "nominal dibayar status"
 */
function fdiState(string $enrollmentId): array
{
    $state = [];

    foreach (DB::table('fn_invoices')->where('enrollment_id', $enrollmentId)->whereNotNull('period')->where('status', '!=', 'BATAL')->orderBy('period')->get(['period', 'amount', 'paid_amount', 'status']) as $row) {
        $state[substr((string) $row->period, 0, 7)] = $row->amount.' '.$row->paid_amount.' '.$row->status;
    }

    return $state;
}

test('FN12-1/3/5: persen, nominal mulai bulan, sekali bayar; potongan lama → Peringatan lalu diganti; tanpa Terapkan tagihan tidak berubah', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->spp, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    fdiUpload($this, [
        fdiRow(),
        fdiRow(['nis_atau_nisn' => '0098765432', 'besar' => '50%', 'alasan' => 'Anak guru (naik)']),
        fdiRow(['nis_atau_nisn' => '2026003', 'jenis' => 'nominal', 'besar' => '100.000', 'mulai_berlaku' => '01/2027', 'alasan' => 'Beasiswa prestasi']),
        fdiRow(['kode_jenis_biaya' => 'srg', 'besar' => '100']),
    ])->assertSessionHasNoErrors()->assertRedirect(route('finance.discount-import.index', ['lembaga' => $this->smp->id]));

    fdiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->component('finance/discount-import')
        ->where('pending.year', $this->year->name)
        ->where('preview.ready', 4)
        ->where('preview.errors', 0)
        ->where('preview.warnings', 1)
        ->where('preview.created', 3)
        ->where('preview.replaced', 1)
        ->where('preview.rows.1.status', 'PERINGATAN')
        ->where('preview.rows.1.previous', '25%')
        ->where('preview.rows.2.value', 'Rp 100.000')
        ->where('preview.rows.2.starts', '2027-01')
        // Akibat bila diterapkan: Ahmad & Citra (25% → 50%) Jul–Nov; Dedi belum punya tagihan sejak Januari.
        ->where('preview.apply.changes', 10));

    // Peringatan wajib dikonfirmasi.
    $this->post(route('finance.discount-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_discount_imports')->count())->toBe(0);

    $this->post(route('finance.discount-import.save'), ['confirm_warnings' => '1'])->assertSessionHasNoErrors();

    $discounts = DB::table('fn_discounts')->get(['enrollment_id', 'fee_type_id', 'percent', 'amount', 'starts_on', 'reason'])
        ->keyBy(fn ($row) => $row->enrollment_id.'|'.$row->fee_type_id);
    $ahmad = fdiEnrollment('Ahmad Fauzi');

    expect($discounts)->toHaveCount(4)
        ->and((int) $discounts[fdiEnrollment('Citra Lestari').'|'.$this->spp]->percent)->toBe(50)
        ->and($discounts[fdiEnrollment('Citra Lestari').'|'.$this->spp]->reason)->toBe('Anak guru (naik)')
        ->and((int) $discounts[fdiEnrollment('Dedi Kurnia').'|'.$this->spp]->amount)->toBe(100000)
        ->and(substr((string) $discounts[fdiEnrollment('Dedi Kurnia').'|'.$this->spp]->starts_on, 0, 10))->toBe('2027-01-01')
        ->and((int) $discounts[$ahmad.'|'.$this->srg]->percent)->toBe(100)
        ->and($discounts[$ahmad.'|'.$this->srg]->starts_on)->toBeNull()
        // FN12-5: tanpa Terapkan, tagihan yang sudah terbit tidak berubah.
        ->and(fdiState($ahmad)['2026-10'])->toBe('150000 0 TERBUKA');

    $audit = DB::table('audit_logs')->where('action', FinanceAuditAction::DISCOUNTS_IMPORTED)->sole();
    expect(json_decode((string) $audit->changes, true))->toMatchArray(['baris' => 4, 'baru' => 3, 'diganti' => 1, 'terapkan' => false])
        ->and((string) $audit->changes)->not->toContain('Yatim')
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::DISCOUNT_SET)->count())->toBe(1);

    fdiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('pending', null)
        ->where('history.0.row_count', 4)
        ->where('history.0.replaced_count', 1)
        ->where('history.0.applied', false));

    // Tagihan bulanan berikutnya memakai potongan baru (Dedi hanya sejak Januari).
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->spp, 'from' => '2026-12', 'to' => '2027-01',
    ])->assertSessionHasNoErrors();
    $dedi = fdiState(fdiEnrollment('Dedi Kurnia'));
    expect($dedi['2026-12'])->toBe('150000 0 TERBUKA')
        ->and($dedi['2027-01'])->toBe('50000 0 TERBUKA');
});

test('FN12-2: baris salah menahan simpan', function () {
    fdiUpload($this, [
        fdiRow(['nis_atau_nisn' => '9999999']),
        fdiRow(['kode_jenis_biaya' => 'SRG', 'mulai_berlaku' => '2027-01']),
        fdiRow(['besar' => '120']),
        fdiRow(['nis_atau_nisn' => '2026003']),
        fdiRow(['nis_atau_nisn' => '2026003', 'jenis' => 'NOMINAL', 'besar' => '10000']),
        fdiRow(['nis_atau_nisn' => '2026002']),
        fdiRow(['jenis' => 'DISKON']),
        fdiRow(['kode_jenis_biaya' => 'SRG', 'alasan' => '']),
        fdiRow(['nis_atau_nisn' => '0098765432', 'mulai_berlaku' => '2027-08']),
    ])->assertSessionHasNoErrors();

    fdiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('preview.errors', 8)
        ->where('preview.ready', 1)
        ->where('preview.rows.0.messages.0', 'Siswa dengan NIS/NISN 9999999 tidak ditemukan di lembaga ini.')
        ->where('preview.rows.1.messages.0', 'Mulai berlaku hanya untuk jenis biaya bulanan; kosongkan untuk Seragam.')
        ->where('preview.rows.2.messages.0', 'Persen potongan harus angka bulat 1–100.')
        ->where('preview.rows.3.status', 'SIAP')
        ->where('preview.rows.4.messages.0', 'Siswa & jenis biaya sama dengan baris 5. Satu siswa hanya punya satu potongan per jenis biaya.')
        ->where('preview.rows.5.messages.0', 'Siswa sudah keluar dari lembaga ini; potongan hanya untuk siswa aktif.')
        ->where('preview.rows.6.messages.0', 'Jenis harus PERSEN atau NOMINAL.')
        ->where('preview.rows.7.messages.0', 'Alasan wajib diisi.')
        ->where('preview.rows.8.messages.0', "Mulai berlaku harus di dalam tahun ajaran {$this->year->name}."));

    $this->post(route('finance.discount-import.save'), ['confirm_warnings' => '1'])->assertSessionHasErrors('save');
    expect(DB::table('fn_discounts')->count())->toBe(1);

    $this->post(route('finance.discount-import.cancel'))->assertRedirect();
    fdiPreview($this)->assertInertia(fn (Assert $page) => $page->where('pending', null));
});

test('FN12-4: Terapkan ke tagihan terbit — sejak bulan mulai, yang sudah dibayar lebih dari nominal baru dilewati', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->spp, 'from' => '2026-07', 'to' => '2027-06',
    ])->assertSessionHasNoErrors();
    $ahmad = fdiEnrollment('Ahmad Fauzi');
    // Juli lunas Rp150.000 → potongan 50% (Rp75.000) lebih kecil dari yang dibayar → dilewati.
    $this->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => $ahmad, 'amount' => '150000', 'paid_on' => '2026-11-05', 'method' => 'TUNAI',
    ])->assertSessionHasNoErrors();

    fdiUpload($this, [
        fdiRow(),
        fdiRow(['nis_atau_nisn' => '2026003', 'jenis' => 'NOMINAL', 'besar' => '100000', 'mulai_berlaku' => '2027-01']),
    ])->assertSessionHasNoErrors();

    fdiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('preview.apply.changes', 11 + 6)
        ->where('preview.apply.skipped', 1)
        ->where('preview.apply.skipped_rows.0.student', 'Ahmad Fauzi')
        ->where('preview.apply.difference', -(11 * 75000 + 6 * 100000)));

    $this->post(route('finance.discount-import.save'), ['apply' => '1'])->assertSessionHasNoErrors();

    expect(fdiState($ahmad)['2026-07'])->toBe('150000 150000 LUNAS')
        ->and(fdiState($ahmad)['2026-08'])->toBe('75000 0 TERBUKA')
        ->and(fdiState(fdiEnrollment('Dedi Kurnia'))['2026-12'])->toBe('150000 0 TERBUKA')
        ->and(fdiState(fdiEnrollment('Dedi Kurnia'))['2027-01'])->toBe('50000 0 TERBUKA')
        ->and(DB::table('fn_discount_imports')->sole())->toMatchObject(['applied' => true, 'invoices_changed' => 17, 'invoices_skipped' => 1]);
});

test('FN12-6: lembaga lain 404, kepala (izin lihat) 403; template berisi lembar Potongan', function () {
    $template = $this->get(route('finance.discount-import.template', ['lembaga' => $this->smp->id, 'tahun' => $this->year->id]))->assertOk();
    expect($template->headers->get('content-disposition'))->toContain('template-impor-potongan-u3-smp-');

    $this->get(route('finance.discounts.index', ['lembaga' => $this->smp->id]))->assertOk();
    $this->get(route('finance.discount-import.template', ['lembaga' => $this->smp->id, 'tahun' => 'bukan']))->assertNotFound();

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $bendaharaLain = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaLain, $this->tenant), CoreFixtures::node($this->tenant, 'U3-SMK')), 'bendahara');

    $this->flushSession();
    $this->actingAs($kepala)->get(route('finance.discount-import.index', ['lembaga' => $this->smp->id]))->assertForbidden();
    $this->flushSession();
    $this->actingAs($bendaharaLain);
    $this->get(route('finance.discount-import.template', ['lembaga' => $this->smp->id, 'tahun' => $this->year->id]))->assertNotFound();
    fdiUpload($this, [fdiRow()])->assertNotFound();
});
