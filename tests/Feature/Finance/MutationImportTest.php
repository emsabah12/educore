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
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor mutasi FN-8b-1 (PRD-003 §22.2). "Hari ini" Jumat 30 Okt 2026. SMP Unit 3, SPP Rp 150.000/bulan, tagihan
 * Juli–Oktober 2026: Ahmad Fauzi & Citra Lestari (aktif, masing-masing Rp 600.000).
 *
 * File mutasi di sini SINTETIS (tata letak meniru unduhan BJB "Account Activity" dan "Laporan Buku Besar" Sitrendi);
 * nama & nomor rekaan.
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
});

function fmiEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('e.id');
}

/**
 * @return list<string> "Y-m paid status"
 */
function fmiState(string $name): array
{
    return DB::table('fn_invoices')->where('enrollment_id', fmiEnrollment($name))->where('status', '!=', 'BATAL')->orderBy('period')->get(['period', 'paid_amount', 'status'])
        ->map(fn ($row): string => substr((string) $row->period, 0, 7).' '.$row->paid_amount.' '.$row->status)->all();
}

/**
 * @param  list<list<string|null>>  $lines
 */
function fmiXlsx(array $lines, string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'impor-mutasi-').'.xlsx';
    $writer = new XlsxWriter;
    $writer->openToFile($path);

    foreach ($lines as $line) {
        $writer->addRow(Row::fromValues($line));
    }

    $writer->close();

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * Laporan Buku Besar Sitrendi: judul, periode, baris kosong, kepala kolom di baris 4.
 *
 * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string}>  $rows  [tanggal, no.bukti, deskripsi, debit, kredit]
 */
function fmiSitrendi(array $rows): UploadedFile
{
    $lines = [
        ['LAPORAN BUKU BESAR'],
        ['PERIODE 01-10-2026 s/d 30-10-2026'],
        [],
        ['TANGGAL TRANSAKSI', 'TANGGAL INPUT', 'NO.BUKTI', 'DESKRIPSI', 'DEBIT', 'KREDIT', 'SALDO'],
    ];

    foreach ($rows as [$date, $reference, $description, $debit, $credit]) {
        $lines[] = [$date, $date, $reference, $description, $debit, $credit, '0'];
    }

    $lines[] = ['JUMLAH', null, null, null, '0', '0', '0'];

    return fmiXlsx($lines, 'buku-besar.xlsx');
}

/**
 * Account Activity Bank BJB: kepala file (Account, Period), kepala kolom di baris 5.
 *
 * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $rows  [tanggal, narasi, debit, kredit]
 */
function fmiBjb(array $rows): UploadedFile
{
    $lines = [
        ['Account Activity'],
        ['Account', '0001234567890 - YAYASAN CONTOH'],
        ['Period', '01 Oct 2026 - 30 Oct 2026'],
        [],
        ['Posting Date', 'Effective Date', 'Narasi', 'Debit Transaction', 'Credit Transaction', 'Balance'],
    ];

    foreach ($rows as [$date, $narasi, $debit, $credit]) {
        $lines[] = [$date, $date, $narasi, $debit, $credit, '0.00'];
    }

    return fmiXlsx($lines, 'mutasi-bjb.xlsx');
}

function fmiUpload(mixed $test, UploadedFile $file, string $feeType = 'SPP'): mixed
{
    return $test->post(route('finance.payment-import.mutation'), [
        'organization_id' => $test->smp->id,
        'fee_type' => $feeType,
        'file' => $file,
    ]);
}

/**
 * @param  array<string, string|null>  $data
 */
function fmiDecide(mixed $test, string $key, array $data): mixed
{
    return $test->post(route('finance.payment-import.decide'), array_merge(['key' => $key], $data));
}

function fmiPreview(mixed $test): mixed
{
    return $test->get(route('finance.payment-import.index', ['lembaga' => $test->smp->id]))->assertOk();
}

test('sitrendi: nama santri cocok otomatis, sisanya dipilih & diingat per rekening; tersimpan lewat jalur Kasir; file yang sama jadi "Sudah diimpor"', function () {
    $file = fn () => fmiSitrendi([
        ['2026-10-20 08:00:00', 'TAR-0001', 'Top Up - a.n Bapak  Fauzi, ke Rekening SPP - a.n Ahmad Fauzi', '0', '150.000'],
        ['2026-10-21 09:00:00', 'TAR-0002', 'Setoran [Teller] 0440200001 (1 - SPP) - a.n CITRA L', '0', '300.000'],
        ['2026-10-22 10:00:00', 'TAR-0003', 'Penarikan - a.n Ahmad Fauzi', '50.000', '0'],
        ['2026-10-23 10:00:00', 'TAB-0004', 'Top Up - a.n Ibu Citra, ke Rekening Tabungan - a.n Citra Lestari', '0', '75.000'],
    ]);

    fmiUpload($this, $file())->assertSessionHasNoErrors()->assertRedirect(route('finance.payment-import.index', ['lembaga' => $this->smp->id]));

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('pending.kind', 'MUTASI')
        ->where('preview', null)
        ->where('mutation.source', 'SITRENDI')
        ->where('mutation.fee_type', 'SPP')
        ->where('mutation.skipped_count', 2)
        ->where('mutation.counts.SIAP', 1)
        ->where('mutation.counts.PERLU_DIPILIH', 1)
        ->where('mutation.rows.0.match', 'NAMA')
        ->where('mutation.rows.0.student', 'Ahmad Fauzi')
        ->where('mutation.rows.0.payer', 'BAPAK FAUZI')
        ->where('mutation.rows.0.allocations', ['SPP — Juli 2026'])
        ->where('mutation.rows.1.status', 'PERLU_DIPILIH')
        ->where('mutation.rows.1.account', '0440200001')
        ->where('mutation.rows.1.remember_options', ['REKENING_SITRENDI' => 'Nomor rekening (Sitrendi): 0440200001', 'NAMA_SITRENDI' => 'Nama santri (Sitrendi): CITRA L']));

    // Masih ada yang perlu dipilih → tidak bisa disimpan.
    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_payments')->count())->toBe(0);

    fmiDecide($this, 'TAR-0002', ['action' => 'SISWA', 'enrollment_id' => fmiEnrollment('Citra Lestari'), 'remember' => 'REKENING_SITRENDI'])->assertSessionHasNoErrors();

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.counts.SIAP', 2)
        ->where('mutation.counts.PERLU_DIPILIH', 0)
        ->where('mutation.total', 450000)
        ->where('mutation.rows.1.match', 'PILIHAN')
        ->where('mutation.rows.1.remember', 'REKENING_SITRENDI')
        ->where('mutation.rows.1.allocations', ['SPP — Juli 2026', 'SPP — Agustus 2026']));

    expect(DB::table('fn_payment_source_aliases')->count())->toBe(0);

    $this->post(route('finance.payment-import.save'))->assertSessionHasNoErrors()->assertRedirect();

    expect(fmiState('Ahmad Fauzi'))->toBe(['2026-07 150000 LUNAS', '2026-08 0 TERBUKA', '2026-09 0 TERBUKA', '2026-10 0 TERBUKA'])
        ->and(fmiState('Citra Lestari'))->toBe(['2026-07 150000 LUNAS', '2026-08 150000 LUNAS', '2026-09 0 TERBUKA', '2026-10 0 TERBUKA']);

    $import = DB::table('fn_payment_imports')->sole();
    $payments = DB::table('fn_payments')->orderBy('paid_on')->get(['reference_no', 'method', 'import_id', 'paid_on', 'note']);
    $alias = DB::table('fn_payment_source_aliases')->sole();

    expect($import->source)->toBe('SITRENDI')
        ->and($import->payment_count)->toBe(2)
        ->and($import->total_amount)->toBe(450000)
        ->and($payments->pluck('reference_no')->all())->toBe(['TAR-0001', 'TAR-0002'])
        ->and($payments->pluck('method')->unique()->all())->toBe(['TRANSFER'])
        ->and($payments->pluck('import_id')->unique()->all())->toBe([$import->id])
        ->and(substr((string) $payments[0]->paid_on, 0, 10))->toBe('2026-10-20')
        ->and((string) $payments[0]->note)->toStartWith('Buku besar Sitrendi: Top Up')
        ->and($alias->key_type)->toBe('REKENING_SITRENDI')
        ->and($alias->key_value)->toBe('0440200001')
        ->and($alias->enrollment_id)->toBe(fmiEnrollment('Citra Lestari'))
        ->and($alias->organization_id)->toBe($this->smp->id)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::PAYMENTS_IMPORTED)->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::PAYMENT_ALIASES_SAVED)->count())->toBe(1);

    // Pilihan & file sudah dihapus dari session.
    fmiPreview($this)->assertInertia(fn (Assert $page) => $page->where('pending', null)->where('mutation', null)->has('aliases', 1));

    // File yang sama diunggah lagi: semua "Sudah diimpor", tidak ada yang bisa disimpan.
    fmiUpload($this, $file())->assertSessionHasNoErrors();
    fmiPreview($this)->assertInertia(fn (Assert $page) => $page->where('mutation.counts.SUDAH', 2)->where('mutation.counts.SIAP', 0));
    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors('save');

    // File baru: rekening yang sudah diingat langsung cocok.
    fmiUpload($this, fmiSitrendi([
        ['2026-10-28 08:00:00', 'TAR-0009', 'Setoran [Teller] 0440200001 (1 - SPP) - a.n CITRA L', '0', '150.000'],
    ]))->assertSessionHasNoErrors();
    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.counts.SIAP', 1)
        ->where('mutation.rows.0.match', 'PEMETAAN')
        ->where('mutation.rows.0.student', 'Citra Lestari'));
});

test('bjb: setor tunai otomatis bukan pembayaran siswa; kelebihan bayar salah sampai dilewati; lewati massal; pemetaan nama pengirim', function () {
    fmiUpload($this, fmiBjb([
        ['20 Oct 2026', 'FAST0101 TRF DARI BRI/Budi  Santoso NO REK 0001234567890', '', '150,000.00'],
        ['20 Oct 2026', 'MBL-M001-1 PAY VA MBL 0001234567890/ORTU', '', '150,000.00'],
        ['21 Oct 2026', '0214N0001 SETOR TUNAI KANTOR', '', '5,000,000.00'],
        ['21 Oct 2026', 'BIAYA ADM', '10,000.00', ''],
        ['22 Oct 2026', 'FAST0102 TRF DARI BNI/SITI AMINAH NO REK 0001234567890', '', '900,000.00'],
    ]))->assertSessionHasNoErrors();

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.source', 'BJB')
        ->where('mutation.account', '0001234567890 - YAYASAN CONTOH')
        ->where('mutation.skipped_count', 1)
        ->where('mutation.counts.PERLU_DIPILIH', 3)
        ->where('mutation.counts.BUKAN', 1)
        ->where('mutation.rows.0.payer', 'BUDI SANTOSO')
        ->where('mutation.rows.0.remember_options', ['PENGIRIM_BJB' => 'Nama pengirim (BJB): BUDI SANTOSO'])
        ->where('mutation.rows.2.status', 'BUKAN'));

    fmiDecide($this, 'FAST0101', ['action' => 'SISWA', 'enrollment_id' => fmiEnrollment('Ahmad Fauzi'), 'remember' => 'PENGIRIM_BJB'])->assertSessionHasNoErrors();
    fmiDecide($this, 'FAST0102', ['action' => 'SISWA', 'enrollment_id' => fmiEnrollment('Citra Lestari')])->assertSessionHasNoErrors();
    $this->post(route('finance.payment-import.decide-bulk'), ['action' => 'LEWATI'])->assertSessionHasNoErrors();

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.counts.SIAP', 1)
        ->where('mutation.counts.SALAH', 1)
        ->where('mutation.counts.LEWATI', 1)
        ->where('mutation.counts.PERLU_DIPILIH', 0)
        ->where('mutation.rows.3.status', 'SALAH')
        ->where('mutation.rows.3.messages.0', fn (string $message) => str_contains($message, 'melebihi sisa tagihan')));

    // Satu baris salah = tidak ada yang tersimpan.
    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_payments')->count())->toBe(0);

    fmiDecide($this, 'FAST0102', ['action' => 'LEWATI'])->assertSessionHasNoErrors();
    $this->post(route('finance.payment-import.save'))->assertSessionHasNoErrors();

    expect(DB::table('fn_payments')->pluck('reference_no')->all())->toBe(['FAST0101'])
        ->and(fmiState('Ahmad Fauzi')[0])->toBe('2026-07 150000 LUNAS')
        ->and(DB::table('fn_payment_imports')->value('source'))->toBe('BJB')
        ->and(DB::table('fn_payment_source_aliases')->get(['key_type', 'key_value'])->map(fn ($row): string => $row->key_type.' '.$row->key_value)->all())->toBe(['PENGIRIM_BJB BUDI SANTOSO']);

    // Impor berikutnya: pengirim yang sama otomatis cocok; "Kembalikan otomatis" membatalkan pilihan.
    fmiUpload($this, fmiBjb([
        ['29 Oct 2026', 'FAST0201 TRF DARI BRI/BUDI SANTOSO NO REK 0001234567890', '', '150,000.00'],
    ]))->assertSessionHasNoErrors();
    fmiDecide($this, 'FAST0201', ['action' => 'LEWATI'])->assertSessionHasNoErrors();
    fmiPreview($this)->assertInertia(fn (Assert $page) => $page->where('mutation.counts.LEWATI', 1));
    fmiDecide($this, 'FAST0201', ['action' => 'OTOMATIS'])->assertSessionHasNoErrors();
    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.rows.0.match', 'PEMETAAN')
        ->where('mutation.rows.0.student', 'Ahmad Fauzi')
        ->where('mutation.rows.0.decided', false));
});

test('file & pilihan tidak valid ditolak; pemetaan bisa dihapus; bendahara lembaga lain tidak bisa', function () {
    // Bukan xlsx / format tidak dikenali.
    $this->post(route('finance.payment-import.mutation'), [
        'organization_id' => $this->smp->id,
        'fee_type' => 'SPP',
        'file' => UploadedFile::fake()->createWithContent('mutasi.csv', "a;b\n1;2\n"),
    ])->assertSessionHasErrors('file');
    fmiUpload($this, fmiXlsx([['Tanggal', 'Keterangan'], ['2026-10-01', 'x']], 'lain.xlsx'))->assertSessionHasErrors('file');
    fmiUpload($this, fmiSitrendi([]), 'TIDAKADA')->assertSessionHasErrors('fee_type');

    fmiUpload($this, fmiSitrendi([
        ['2026-10-21 09:00:00', 'TAR-0002', 'Setoran [Teller] 0440200001 (1 - SPP) - a.n CITRA L', '0', '150.000'],
    ]))->assertSessionHasNoErrors();

    // Kunci baris tak dikenal, siswa lembaga lain.
    fmiDecide($this, 'TIDAK-ADA', ['action' => 'LEWATI'])->assertSessionHasErrors('key');
    fmiDecide($this, 'TAR-0002', ['action' => 'SISWA', 'enrollment_id' => (string) DB::table('ac_enrollments')->where('organization_id', '!=', $this->smp->id)->value('id')])
        ->assertSessionHasErrors('enrollment_id');

    fmiDecide($this, 'TAR-0002', ['action' => 'SISWA', 'enrollment_id' => fmiEnrollment('Citra Lestari'), 'remember' => 'NAMA_SITRENDI'])->assertSessionHasNoErrors();
    $this->post(route('finance.payment-import.save'))->assertSessionHasNoErrors();
    $alias = DB::table('fn_payment_source_aliases')->sole();

    CoreFixtures::syncAccess();
    $bendaharaMts = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($bendaharaMts, $this->tenant), CoreFixtures::node($this->tenant, 'U1-MTS')), FinanceAccess::ROLE_BENDAHARA);
    $mts = CoreFixtures::node($this->tenant, 'U1-MTS');

    $this->actingAs($bendaharaMts)->delete(route('finance.payment-import.alias.destroy', ['alias' => $alias->id, 'organization_id' => $this->smp->id]))->assertNotFound();
    $this->actingAs($bendaharaMts)->delete(route('finance.payment-import.alias.destroy', ['alias' => $alias->id, 'organization_id' => $mts->id]))->assertSessionHasErrors('alias');
    $this->actingAs($bendaharaMts)->post(route('finance.payment-import.mutation'), ['organization_id' => $this->smp->id, 'fee_type' => 'SPP', 'file' => fmiSitrendi([])])->assertNotFound();
    expect(DB::table('fn_payment_source_aliases')->count())->toBe(1);

    $this->actingAs(DevAccounts::user('admin.yayasan'))
        ->delete(route('finance.payment-import.alias.destroy', ['alias' => $alias->id, 'organization_id' => $this->smp->id]))
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(DB::table('fn_payment_source_aliases')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', FinanceAuditAction::PAYMENT_ALIAS_REMOVED)->count())->toBe(1);
});

/**
 * Siswa baru di SMP, opsional dengan orang tua/wali baru (tanpa HP).
 *
 * @param  list<array{relation: string, name: string}>  $guardians
 */
function fmiStudent(mixed $test, string $name, array $guardians = []): void
{
    $data = ['name' => $name, 'gender' => 'L', 'organization_id' => $test->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU'];

    if ($guardians !== []) {
        $data['guardians'] = array_map(fn (array $guardian): array => $guardian + ['gender' => '', 'phone' => ''], $guardians);
        $data['primary_guardian'] = 0;
    }

    $test->post(route('academic.students.store'), $data)->assertSessionHasNoErrors();
}

function fmiStudentId(string $name): string
{
    return (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.id');
}

test('bjb fn-8b-2: saran dari nama orang tua/wali (wajib konfirmasi); orang tua dua anak / nama kembar tetap perlu dipilih', function () {
    fmiStudent($this, 'Dewi Rahma', [['relation' => 'AYAH', 'name' => 'Hasan Basri']]);
    fmiStudent($this, 'Eko Prasetyo', [['relation' => 'IBU', 'name' => 'Nur Aini']]);
    fmiStudent($this, 'Fitri Prasetyo');
    $nurAini = (string) DB::table('ac_student_guardians as g')->join('memberships as m', 'm.id', '=', 'g.guardian_membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', 'Nur Aini')->value('m.id');
    $this->post(route('academic.guardians.store', ['student' => fmiStudentId('Fitri Prasetyo')]), ['mode' => 'ada', 'membership_id' => $nurAini, 'relation' => 'IBU'])->assertSessionHasNoErrors();

    $spp = (string) DB::table('fn_fee_types')->where('code', 'SPP')->value('id');
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $spp, 'from' => '2026-07', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();

    fmiUpload($this, fmiBjb([
        ['26 Oct 2026', 'FAST0301 TRF DARI BRI/Hasan  Basri NO REK 0001234567890', '', '150,000.00'],
        ['26 Oct 2026', 'FAST0302 TRF DARI BNI/NUR AINI NO REK 0001234567890', '', '300,000.00'],
        ['27 Oct 2026', 'FAST0303 TRF DARI BRI/JOKO WIDODO NO REK 0001234567890', '', '150,000.00'],
    ]))->assertSessionHasNoErrors();

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.counts.PERINGATAN', 1)
        ->where('mutation.counts.PERLU_DIPILIH', 2)
        ->where('mutation.rows.0.status', 'PERINGATAN')
        ->where('mutation.rows.0.match', 'SARAN')
        ->where('mutation.rows.0.student', 'Dewi Rahma')
        ->where('mutation.rows.0.remember', null)
        ->where('mutation.rows.0.messages', fn ($messages) => str_contains((string) collect($messages)->implode(' '), 'Saran: nama pengirim sama dengan Ayah siswa ini'))
        ->where('mutation.rows.1.status', 'PERLU_DIPILIH')
        ->where('mutation.rows.1.messages.0', 'Pengirim cocok dengan orang tua/wali tercatat yang punya 2 anak di lembaga ini. Pilih siswanya.')
        ->where('mutation.rows.2.messages.0', 'Siswa belum dikenali. Pilih siswanya, atau tandai Bukan pembayaran siswa / Lewati.'));

    // Saran tidak tersimpan tanpa konfirmasi.
    $this->post(route('finance.payment-import.decide-bulk'), ['action' => 'LEWATI'])->assertSessionHasNoErrors();
    $this->post(route('finance.payment-import.save'))->assertSessionHasErrors('save');
    expect(DB::table('fn_payments')->count())->toBe(0);

    $this->post(route('finance.payment-import.save'), ['confirm_warnings' => '1'])->assertSessionHasNoErrors();

    expect(DB::table('fn_payments')->pluck('reference_no')->all())->toBe(['FAST0301'])
        ->and(fmiState('Dewi Rahma')[0])->toBe('2026-07 150000 LUNAS')
        // Saran yang diterima tidak otomatis menjadi pemetaan.
        ->and(DB::table('fn_payment_source_aliases')->count())->toBe(0);

    // Orang tua/wali lain dengan nama yang sama → tidak ada saran lagi.
    fmiStudent($this, 'Gilang Ramadhan', [['relation' => 'AYAH', 'name' => 'HASAN BASRI']]);
    fmiUpload($this, fmiBjb([
        ['28 Oct 2026', 'FAST0304 TRF DARI BRI/HASAN BASRI NO REK 0001234567890', '', '150,000.00'],
    ]))->assertSessionHasNoErrors();

    fmiPreview($this)->assertInertia(fn (Assert $page) => $page
        ->where('mutation.counts.PERLU_DIPILIH', 1)
        ->where('mutation.rows.0.match', null)
        ->where('mutation.rows.0.messages.0', 'Ada 2 orang tua/wali tercatat bernama sama dengan pengirim. Pilih siswanya.'));
});
