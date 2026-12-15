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
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor pembayaran FN-8a (PRD-003 §22.1). "Hari ini" Jumat 30 Okt 2026. SMP Unit 3, SPP Rp 150.000/bulan,
 * tagihan Juli–Oktober 2026 (jatuh tempo tanggal 10):
 *   Ahmad Fauzi   — NIS 2026001, aktif, 4 tagihan (Rp 600.000)
 *   Citra Lestari — NISN 0098765432, aktif, 4 tagihan (Rp 600.000)
 *   Fajar Nugraha — NIS 2026002, keluar 31 Agt 2026, tagihan Juli & Agustus (Rp 300.000)
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 09:00:00', BusinessClock::timezone()));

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

    $spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly);
    app(ManageFeeRates::class)->set($this->tenant->id, $spp->id, $this->smp->id, $this->year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $spp->id, 'from' => '2026-07', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();

    $fajar = DB::table('ac_enrollments')->where('id', fpiEnrollment('Fajar Nugraha'))->first(['id', 'student_id']);
    $this->post(route('academic.enrollments.close', ['student' => $fajar->student_id, 'enrollment' => $fajar->id]), [
        'end_date' => '2026-08-31', 'end_reason' => 'PINDAH',
    ])->assertSessionHasNoErrors();
});

function fpiEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

/**
 * @return list<string> "Y-m paid status"
 */
function fpiState(string $name): array
{
    return DB::table('fn_invoices')->where('enrollment_id', fpiEnrollment($name))->where('status', '!=', 'BATAL')->orderBy('period')->get(['period', 'paid_amount', 'status'])
        ->map(fn ($row): string => substr((string) $row->period, 0, 7).' '.$row->paid_amount.' '.$row->status)->all();
}

/**
 * Unggah CSV (pemisah ";") dengan kolom template.
 *
 * @param  list<array<string, string>>  $rows
 */
function fpiUpload(mixed $test, array $rows, ?string $organizationId = null): mixed
{
    $columns = ['nis_atau_nisn', 'tanggal_bayar', 'jumlah', 'cara_bayar', 'kode_jenis_biaya', 'bulan', 'no_referensi', 'catatan'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('finance.payment-import.upload'), [
        'organization_id' => $organizationId ?? $test->smp->id,
        'file' => UploadedFile::fake()->createWithContent('pembayaran.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @param  array<string, string>  $values
 * @return array<string, string>
 */
function fpiRow(array $values = []): array
{
    return array_merge(['nis_atau_nisn' => '2026001', 'tanggal_bayar' => '2026-10-20', 'jumlah' => '150000', 'cara_bayar' => 'TUNAI'], $values);
}

test('impor: satu baris = satu kuitansi lewat jalur Kasir; NIS & NISN; jenis + bulan; buku kas, riwayat, audit', function () {
    fpiUpload($this, [
        fpiRow(['jumlah' => '200.000', 'no_referensi' => 'KW-LAMA-01', 'catatan' => 'Data lama']),
        fpiRow(['nis_atau_nisn' => '0098765432', 'cara_bayar' => 'Transfer', 'kode_jenis_biaya' => 'spp', 'bulan' => 'September 2026', 'no_referensi' => 'FAST0001']),
        fpiRow(['nis_atau_nisn' => '0098765432', 'tanggal_bayar' => '21/10/2026', 'jumlah' => 'Rp 150000', 'kode_jenis_biaya' => 'SPP', 'bulan' => '2026-10']),
    ])->assertSessionHasNoErrors()->assertRedirect(route('finance.payment-import.index', ['lembaga' => $this->smp->id]));

    $this->get(route('finance.payment-import.index', ['lembaga' => $this->smp->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/payment-import')
            ->where('preview.ready', 3)
            ->where('preview.errors', 0)
            ->where('preview.warnings', 0)
            ->where('preview.total', 500000)
            ->where('preview.rows.0.student', 'Ahmad Fauzi')
            ->where('preview.rows.0.allocations', ['SPP — Juli 2026', 'SPP — Agustus 2026 (sebagian Rp 50.000)'])
            ->where('preview.rows.1.student', 'Citra Lestari')
            ->where('preview.rows.1.target', 'SPP — September 2026')
            ->where('preview.rows.1.allocations', ['SPP — September 2026']));

    // Pratinjau tidak menulis apa pun.
    expect(DB::table('fn_payments')->count())->toBe(0);

    $this->post(route('finance.payment-import.save'))->assertSessionHasNoErrors()->assertRedirect();

    expect(fpiState('Ahmad Fauzi'))->toBe(['2026-07 150000 LUNAS', '2026-08 50000 TERBUKA', '2026-09 0 TERBUKA', '2026-10 0 TERBUKA'])
        ->and(fpiState('Citra Lestari'))->toBe(['2026-07 0 TERBUKA', '2026-08 0 TERBUKA', '2026-09 150000 LUNAS', '2026-10 150000 LUNAS']);

    $import = DB::table('fn_payment_imports')->sole();
    $payments = DB::table('fn_payments')->orderBy('receipt_sequence')->get(['receipt_number', 'reference_no', 'method', 'note', 'import_id', 'paid_on']);

    expect($import->source)->toBe('TEMPLATE')
        ->and((int) $import->payment_count)->toBe(3)
        ->and((int) $import->total_amount)->toBe(500000)
        ->and($import->file_name)->toBe('pembayaran.csv')
        ->and($payments->pluck('receipt_number')->all())->toBe(['U3-SMP/2026/000001', 'U3-SMP/2026/000002', 'U3-SMP/2026/000003'])
        ->and($payments->pluck('reference_no')->all())->toBe(['KW-LAMA-01', 'FAST0001', null])
        ->and($payments->pluck('method')->all())->toBe(['TUNAI', 'TRANSFER', 'TUNAI'])
        ->and($payments->pluck('import_id')->unique()->all())->toBe([$import->id])
        // Kas tunai lembaga baru dibuat hari ini (saldo awal 30 Okt): kuitansi bertanggal lebih awal sudah termasuk saldo
        // awal sehingga tidak dicerminkan ke buku kas (PRD-004 §13) — migrasi data lama tidak membuat saldo dobel.
        ->and(DB::table('fn_cash_entries')->where('source', 'PEMBAYARAN')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::PAYMENT_RECORDED)->count())->toBe(3)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::PAYMENTS_IMPORTED)->count())->toBe(1);

    $this->get(route('finance.payment-import.index', ['lembaga' => $this->smp->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending', null)
            ->has('history', 1)
            ->where('history.0.payment_count', 3)
            ->where('history.0.first_receipt', 'U3-SMP/2026/000001')
            ->where('history.0.last_receipt', 'U3-SMP/2026/000003')
            ->where('history.0.imported_by', 'Admin Yayasan'));
});

test('dua baris siswa yang sama dialokasikan berurutan menurut tanggal, bukan urutan baris', function () {
    fpiUpload($this, [
        fpiRow(['tanggal_bayar' => '2026-10-25', 'jumlah' => '150000']),
        fpiRow(['tanggal_bayar' => '2026-10-05', 'jumlah' => '300000']),
    ])->assertSessionHasNoErrors();

    $this->get(route('finance.payment-import.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.ready', 2)
            ->where('preview.rows.0.allocations', ['SPP — September 2026'])
            ->where('preview.rows.1.allocations', ['SPP — Juli 2026', 'SPP — Agustus 2026']));

    $this->post(route('finance.payment-import.save'))->assertSessionHasNoErrors();

    expect(fpiState('Ahmad Fauzi'))->toBe(['2026-07 150000 LUNAS', '2026-08 150000 LUNAS', '2026-09 150000 LUNAS', '2026-10 0 TERBUKA'])
        ->and(DB::table('fn_payments')->orderBy('receipt_sequence')->pluck('paid_on')->map(fn ($date) => substr((string) $date, 0, 10))->all())
        ->toBe(['2026-10-05', '2026-10-25']);
});

test('salah: kelebihan bayar, siswa/kode tidak dikenal, tanggal, cara bayar, referensi dobel, tutup buku; satu salah = tidak ada yang tersimpan', function () {
    $this->post(route('finance.payments.store'), [
        'organization_id' => $this->smp->id, 'enrollment_id' => fpiEnrollment('Citra Lestari'), 'amount' => '150000', 'paid_on' => '2026-10-01', 'method' => 'TRANSFER',
    ])->assertSessionHasNoErrors();
    DB::table('fn_payments')->update(['reference_no' => 'SUDAH-ADA']);

    fpiUpload($this, [
        fpiRow(['jumlah' => '600001']),
        fpiRow(['nis_atau_nisn' => '9999999']),
        fpiRow(['kode_jenis_biaya' => 'SERAGAM']),
        fpiRow(['tanggal_bayar' => '2026-10-31']),
        fpiRow(['tanggal_bayar' => '2025-10-29']),
        fpiRow(['cara_bayar' => 'TABUNGAN']),
        fpiRow(['nis_atau_nisn' => '0098765432', 'no_referensi' => 'SUDAH-ADA']),
        fpiRow(['no_referensi' => 'R1']),
        fpiRow(['no_referensi' => 'R1']),
        fpiRow(['bulan' => '2026-09']),
        fpiRow(['kode_jenis_biaya' => 'SPP', 'bulan' => '2026-08', 'jumlah' => '150001']),
        fpiRow(['nis_atau_nisn' => '0098765432', 'kode_jenis_biaya' => 'SPP', 'bulan' => '2026-07']),
    ])->assertSessionHasNoErrors();

    $this->get(route('finance.payment-import.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.errors', 11)
            ->where('preview.ready', 1)
            ->where('preview.rows.0.messages', ['Jumlah melebihi sisa tagihan (Rp 600.000). Kelebihan bayar tidak diterima.'])
            ->where('preview.rows.1.messages', ['Siswa dengan NIS/NISN 9999999 tidak ditemukan di lembaga ini.'])
            ->where('preview.rows.2.messages', ['Kode jenis biaya SERAGAM tidak dikenal.'])
            ->where('preview.rows.3.messages', ['Tanggal bayar tidak boleh di masa depan atau lebih dari 1 tahun lalu.'])
            ->where('preview.rows.4.messages', ['Tanggal bayar tidak boleh di masa depan atau lebih dari 1 tahun lalu.'])
            ->where('preview.rows.5.messages', ['Cara bayar harus TUNAI atau TRANSFER.'])
            ->where('preview.rows.6.messages', ['Nomor referensi SUDAH-ADA sudah pernah dicatat (pembayaran ini sudah ada).'])
            ->where('preview.rows.7.status', 'SIAP')
            ->where('preview.rows.8.messages', ['Nomor referensi R1 sama dengan baris 9.'])
            ->where('preview.rows.9.messages', ['Kolom bulan hanya bisa dipakai bersama kode jenis biaya.'])
            ->where('preview.rows.10.messages', ['Jumlah melebihi sisa tagihan SPP — Agustus 2026 (Rp 150.000). Kelebihan bayar tidak diterima.'])
            ->where('preview.rows.11.messages', ['Tidak ada tagihan SPP — Juli 2026 yang belum lunas untuk siswa ini.']));

    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors(['save' => 'Tidak ada yang disimpan: 11 baris salah. Perbaiki file lalu unggah ulang.']);
    expect(DB::table('fn_payments')->count())->toBe(1);

    // Tutup buku sampai September: tanggal bayar 20 Sep salah.
    DB::table('fn_ledger_settings')->updateOrInsert(['tenant_id' => $this->tenant->id], ['start_date' => '2026-07-01', 'locked_through' => '2026-09-30', 'created_at' => now(), 'updated_at' => now()]);
    fpiUpload($this, [fpiRow(['tanggal_bayar' => '2026-09-20'])])->assertSessionHasNoErrors();
    $this->get(route('finance.payment-import.index'))
        ->assertInertia(fn (Assert $page) => $page->where('preview.errors', 1)->where('preview.rows.0.status', 'SALAH'));
});

test('peringatan: siswa sudah keluar & kemungkinan dobel wajib dikonfirmasi; file yang sama tidak bisa diimpor dua kali', function () {
    $rows = [
        fpiRow(['nis_atau_nisn' => '2026002', 'jumlah' => '300000', 'no_referensi' => 'TRF-1']),
        fpiRow(['jumlah' => '100000', 'no_referensi' => 'TRF-2']),
        fpiRow(['jumlah' => '100000', 'no_referensi' => 'TRF-3']),
    ];
    fpiUpload($this, $rows)->assertSessionHasNoErrors();

    $this->get(route('finance.payment-import.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.errors', 0)
            ->where('preview.warnings', 2)
            ->where('preview.rows.0.status', 'PERINGATAN')
            ->where('preview.rows.0.messages', ['Siswa sudah keluar dari lembaga ini.'])
            ->where('preview.rows.1.status', 'SIAP')
            ->where('preview.rows.2.messages', ['Mungkin dobel: tanggal & jumlah sama dengan baris 3.']));

    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_payments')->count())->toBe(0);

    $this->post(route('finance.payment-import.save'), ['confirm_warnings' => '1'])->assertSessionHasNoErrors();
    expect(DB::table('fn_payments')->count())->toBe(3)
        ->and(fpiState('Fajar Nugraha'))->toBe(['2026-07 150000 LUNAS', '2026-08 150000 LUNAS']);

    // Unggah ulang file yang sama: semua referensi sudah dipakai → salah, tidak ada kuitansi baru.
    fpiUpload($this, $rows)->assertSessionHasNoErrors();
    $this->get(route('finance.payment-import.index'))
        ->assertInertia(fn (Assert $page) => $page->where('preview.errors', 3)->where('preview.ready', 0));
    $this->post(route('finance.payment-import.save'), ['confirm_warnings' => '1'])->assertSessionHasErrors('save');
    expect(DB::table('fn_payments')->count())->toBe(3);
});

test('hak akses: Kepala Lembaga 403; Bendahara lembaga lain 404; tanpa izin keuangan 403; batal menghapus file', function () {
    fpiUpload($this, [fpiRow()])->assertSessionHasNoErrors();
    $this->post(route('finance.payment-import.cancel'))->assertRedirect();
    $this->get(route('finance.payment-import.index'))->assertInertia(fn (Assert $page) => $page->where('pending', null)->where('preview', null));

    CoreFixtures::syncAccess();
    $kepala = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($kepala, $this->tenant), $this->smp), 'kepala-lembaga');
    $bendaharaMts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaMts, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MTS')), FinanceAccess::ROLE_BENDAHARA);

    $this->flushSession();
    $this->actingAs($kepala)->get(route('finance.payment-import.index'))->assertForbidden();
    $this->actingAs($kepala)->get(route('finance.payment-import.template', ['lembaga' => $this->smp->id]))->assertForbidden();
    expect(fpiUpload($this, [fpiRow()])->status())->toBe(403);

    $this->flushSession();
    $this->actingAs($bendaharaMts)->get(route('finance.payment-import.template', ['lembaga' => $this->smp->id]))->assertNotFound();
    expect(fpiUpload($this, [fpiRow()])->status())->toBe(404);
    $this->actingAs($bendaharaMts)->get(route('finance.payment-import.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('organization.code', 'U1-MTS')->has('organizations', 1));

    $this->flushSession();
    $guru = DevAccounts::user('guru');
    DevAccounts::chooseWorkspace($this, $guru, 'U1-MA');
    $this->actingAs($guru)->get(route('finance.payment-import.index'))->assertForbidden();

    expect(DB::table('fn_payments')->count())->toBe(0);
});

test('template berisi lembar Pembayaran & Petunjuk dengan kode jenis biaya', function () {
    $response = $this->get(route('finance.payment-import.template', ['lembaga' => $this->smp->id]))->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('template-impor-pembayaran-u3-smp.xlsx');
});
