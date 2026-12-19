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
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor tunggakan awal FN-9b (PRD-003 §23). "Hari ini" Sabtu 5 Des 2026, pembukuan mulai 1 Nov 2026.
 * SMP Unit 3: Ahmad Fauzi (NIS 2026001, aktif), Citra Lestari (NISN 0098765432, aktif),
 * Fajar Nugraha (NIS 2026002, keluar 31 Agt 2026). Jenis biaya SPP (bulanan) & SRG Seragam (sekali bayar, nonaktif).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', BusinessClock::timezone()));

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
        ['name' => 'Fajar Nugraha', 'student_number' => '2026002'],
    ] as $student) {
        $this->post(route('academic.students.store'), array_merge([
            'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
        ], $student))->assertSessionHasNoErrors();
    }

    $fajar = DB::table('ac_enrollments')->where('id', ftaEnrollment('Fajar Nugraha'))->first(['id', 'student_id']);
    $this->post(route('academic.enrollments.close', ['student' => $fajar->student_id, 'enrollment' => $fajar->id]), [
        'end_date' => '2026-08-31', 'end_reason' => 'PINDAH',
    ])->assertSessionHasNoErrors();

    app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly);
    $uniform = app(ManageFeeTypes::class)->create($this->tenant->id, 'SRG', 'Seragam', FeeKind::Once);
    DB::table('fn_fee_types')->where('id', $uniform->id)->update(['is_active' => false]);

    $this->post(route('finance.ledger-period.set'), ['start_date' => '2026-11-01', 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $this->artisan('finance:ledger-process')->assertSuccessful();
});

function ftaEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

/**
 * Unggah CSV (pemisah ";") dengan kolom template.
 *
 * @param  list<array<string, string>>  $rows
 */
function ftaUpload(mixed $test, array $rows, ?string $organizationId = null): mixed
{
    $columns = ['nis_atau_nisn', 'kode_jenis_biaya', 'keterangan', 'nominal', 'tanggal_tagihan', 'jatuh_tempo'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('finance.opening-import.upload'), [
        'organization_id' => $organizationId ?? $test->smp->id,
        'file' => UploadedFile::fake()->createWithContent('tunggakan.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function ftaRow(array $values = []): array
{
    return array_merge(['nis_atau_nisn' => '2026001', 'kode_jenis_biaya' => 'SPP', 'keterangan' => 'SPP Jan–Jun 2026 (sebelum EduCore)', 'nominal' => '600000', 'tanggal_tagihan' => '2026-06-30'], $values);
}

function ftaPreview(mixed $test): mixed
{
    return $test->get(route('finance.opening-import.index', ['lembaga' => $test->smp->id]))->assertOk();
}

test('impor tunggakan awal: NIS & NISN, jenis nonaktif, siswa keluar (peringatan), tersimpan bertanda dengan riwayat & saldo awal', function () {
    ftaUpload($this, [
        ftaRow(['nominal' => '600.000']),
        ftaRow(['nis_atau_nisn' => '0098765432', 'kode_jenis_biaya' => 'srg', 'keterangan' => 'Seragam 2025', 'nominal' => 'Rp 350000', 'tanggal_tagihan' => '15/07/2025', 'jatuh_tempo' => '2025-08-31']),
        ftaRow(['nis_atau_nisn' => '2026002', 'keterangan' => 'SPP Jul–Agu 2026', 'nominal' => '300000', 'tanggal_tagihan' => '2026-11-03']),
    ])->assertSessionHasNoErrors()->assertRedirect(route('finance.opening-import.index', ['lembaga' => $this->smp->id]));

    ftaPreview($this)->assertInertia(fn (Assert $page) => $page
        ->component('finance/opening-import')
        ->where('pending.name', 'tunggakan.csv')
        ->where('preview.ready', 3)
        ->where('preview.errors', 0)
        ->where('preview.warnings', 1)
        ->where('preview.total', 1250000)
        ->where('preview.rows.0.status', 'SIAP')
        ->where('preview.rows.0.student', 'Ahmad Fauzi')
        ->where('preview.rows.0.due_date', '2026-06-30')
        ->where('preview.rows.1.fee_type', 'Seragam')
        ->where('preview.rows.1.billed_on', '2025-07-15')
        ->where('preview.rows.1.due_date', '2025-08-31')
        ->where('preview.rows.2.status', 'PERINGATAN')
        ->where('preview.rows.2.messages', ['Siswa sudah keluar dari lembaga ini.']));

    expect(DB::table('fn_invoices')->count())->toBe(0);

    // Peringatan wajib dikonfirmasi.
    $this->post(route('finance.opening-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_invoices')->count())->toBe(0);

    $this->post(route('finance.opening-import.save'), ['confirm_warnings' => '1'])->assertSessionHasNoErrors()->assertRedirect();

    $import = DB::table('fn_invoice_imports')->sole();
    $invoices = DB::table('fn_invoices')->orderBy('billed_on')->get(['enrollment_id', 'amount', 'billed_on', 'due_date', 'is_opening', 'import_id', 'status', 'academic_year_id', 'description']);

    expect($import->invoice_count)->toBe(3)
        ->and($import->total_amount)->toBe(1250000)
        ->and($import->file_name)->toBe('tunggakan.csv')
        ->and($invoices->pluck('billed_on')->all())->toBe(['2025-07-15', '2026-06-30', '2026-11-03'])
        ->and($invoices->pluck('enrollment_id')->all())->toBe([ftaEnrollment('Citra Lestari'), ftaEnrollment('Ahmad Fauzi'), ftaEnrollment('Fajar Nugraha')])
        ->and($invoices->pluck('is_opening')->unique()->all())->toBe([true])
        ->and($invoices->pluck('import_id')->unique()->all())->toBe([$import->id])
        ->and($invoices->pluck('status')->unique()->all())->toBe(['TERBUKA'])
        ->and($invoices->pluck('academic_year_id')->unique()->all())->toBe([$this->year->id])
        ->and($invoices[0]->due_date)->toBe('2025-08-31')
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::OPENING_INVOICES_IMPORTED)->count())->toBe(1);

    ftaPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('pending', null)
        ->where('preview', null)
        ->where('history.0.invoice_count', 3)
        ->where('history.0.total_amount', 1250000)
        ->where('history.0.voided', 0));

    // Pembukuan: sebelum 1 Nov → saldo awal piutang; 3 Nov → jurnal tagihan.
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $opening = DB::table('fn_journals')->where('source', 'SALDO_AWAL')->where('source_id', $this->smp->id)->value('id');
    $receivable = (int) DB::table('fn_journal_lines as l')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')
        ->where('l.journal_id', $opening)->where('a.code', '1-1400')->sum('l.debit');
    expect($receivable)->toBe(950000)
        ->and(DB::table('fn_journals')->where('source', 'TAGIHAN')->value('journal_date'))->toBe('2026-11-03');

    // File yang sama diunggah ulang → semua berperingatan "kemungkinan dobel".
    ftaUpload($this, [ftaRow()])->assertSessionHasNoErrors();
    ftaPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('preview.warnings', 1)
        ->where('preview.rows.0.messages', ['Siswa ini sudah punya tunggakan awal SPP dengan nominal yang sama (kemungkinan dobel).']));
});

test('baris salah menahan simpan; dobel di file berperingatan; periode terkunci ditolak', function () {
    ftaUpload($this, [
        ftaRow(['nis_atau_nisn' => '9999']),
        ftaRow(['kode_jenis_biaya' => 'XYZ']),
        ftaRow(['keterangan' => '']),
        ftaRow(['nominal' => '0']),
        ftaRow(['nominal' => '150000,50']),
        ftaRow(['tanggal_tagihan' => '2026-12-06']),
        ftaRow(['tanggal_tagihan' => '2016-01-01']),
        ftaRow(['tanggal_tagihan' => 'kemarin']),
        ftaRow(['jatuh_tempo' => '2026-06-01']),
        ftaRow(['keterangan' => str_repeat('a', 151)]),
        ftaRow(['kode_jenis_biaya' => '']),
        ftaRow(),
        ftaRow(['keterangan' => 'catatan lain']),
    ])->assertSessionHasNoErrors();

    ftaPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('preview.errors', 11)
        ->where('preview.ready', 2)
        ->where('preview.warnings', 1)
        ->where('preview.rows.0.messages', ['Siswa dengan NIS/NISN 9999 tidak ditemukan di lembaga ini.'])
        ->where('preview.rows.1.messages', ['Kode jenis biaya XYZ tidak dikenal.'])
        ->where('preview.rows.2.messages', ['Keterangan wajib diisi.'])
        ->where('preview.rows.5.messages', ['Tanggal tagihan tidak boleh di masa depan.'])
        ->where('preview.rows.6.messages', ['Tanggal tagihan paling lama 10 tahun ke belakang.'])
        ->where('preview.rows.8.messages', ['Jatuh tempo tidak boleh sebelum tanggal tagihan.'])
        ->where('preview.rows.10.messages', ['Kode jenis biaya wajib diisi.'])
        ->where('preview.rows.12.messages', ['Siswa, jenis biaya, dan nominal sama dengan baris 13 (kemungkinan dobel).']));

    $this->post(route('finance.opening-import.save'), ['confirm_warnings' => '1'])->assertSessionHasErrors('save');
    expect(DB::table('fn_invoices')->count())->toBe(0);

    // Tutup buku sampai November: tanggal sebelum tanggal mulai & di bulan terkunci jadi salah.
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2026-11-30'])->assertSessionHasNoErrors();
    ftaUpload($this, [ftaRow(), ftaRow(['tanggal_tagihan' => '2026-12-01', 'nominal' => '50000'])])->assertSessionHasNoErrors();
    ftaPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('preview.errors', 1)
        ->where('preview.ready', 1)
        ->where('preview.rows.0.status', 'SALAH'));
});

test('hak akses: Kepala Lembaga 403; Bendahara lembaga lain 404; batal menghapus file; template', function () {
    ftaUpload($this, [ftaRow()])->assertSessionHasNoErrors();
    $this->post(route('finance.opening-import.cancel'))->assertRedirect();
    $this->get(route('finance.opening-import.index'))->assertInertia(fn (Assert $page) => $page->where('pending', null)->where('preview', null));

    $response = $this->get(route('finance.opening-import.template', ['lembaga' => $this->smp->id]))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('template-impor-tunggakan-awal-u3-smp.xlsx');

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $bendaharaMts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaMts, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MTS')), FinanceAccess::ROLE_BENDAHARA);

    $this->flushSession();
    $this->actingAs($kepala)->get(route('finance.opening-import.index'))->assertForbidden();
    $this->actingAs($kepala)->get(route('finance.opening-import.template', ['lembaga' => $this->smp->id]))->assertForbidden();
    expect(ftaUpload($this, [ftaRow()])->status())->toBe(403);

    $this->flushSession();
    $this->actingAs($bendaharaMts)->get(route('finance.opening-import.template', ['lembaga' => $this->smp->id]))->assertNotFound();
    expect(ftaUpload($this, [ftaRow()])->status())->toBe(404);
    $this->actingAs($bendaharaMts)->get(route('finance.opening-import.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('organization.code', 'U1-MTS')->has('organizations', 1));

    expect(DB::table('fn_invoices')->count())->toBe(0);
});
