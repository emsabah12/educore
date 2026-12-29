<?php

namespace Modules\Finance\Application\Invoice;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Invoice\InvoiceStatus;

/**
 * Tunggakan awal (PRD-003 §23, FN-9a): tagihan dari masa sebelum memakai EduCore, dicatat per siswa dengan nominal &
 * keterangan bebas (OD-FN-16, 17). Hak akses (finance.invoices.manage di lembaga siswa) dicek pemanggil.
 *
 * Tanggal tagihan menjadi tanggal jurnal (OD-FN-18): sebelum tanggal mulai pembukuan → saldo awal piutang siswa,
 * sesudahnya → jurnal tagihan biasa. Boleh lebih dari satu per siswa × jenis biaya.
 */
final class ManageOpeningInvoices
{
    public const DESCRIPTION_MAX_LENGTH = 150;

    public const MAX_AMOUNT = 100_000_000;

    /** Paling lama 10 tahun ke belakang [ASUMSI]. */
    public const MAX_YEARS_BACK = 10;

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly AcademicYears $years,
        private readonly LedgerLock $lock,
        private readonly AuditLogger $audit,
        private readonly InvoiceScopes $scopes,
    ) {}

    /**
     * Tanggal tagihan bawaan: sehari sebelum tanggal mulai pembukuan bila pembukuan aktif, kalau tidak hari ini.
     */
    public function defaultBilledOn(string $tenantId): string
    {
        $today = BusinessClock::todayString();
        $start = DB::table('fn_ledger_settings')->where('tenant_id', $tenantId)->value('start_date');

        if ($start === null) {
            return $today;
        }

        $dayBefore = CarbonImmutable::parse((string) $start)->subDay()->toDateString();

        return $dayBefore < $today ? $dayBefore : $today;
    }

    /**
     * Pilihan jenis biaya: yang aktif dulu, lalu yang nonaktif (tunggakan lama bisa untuk biaya yang sudah tidak dipakai).
     *
     * @return list<array{value: string, label: string}>
     */
    public function feeTypeOptions(string $tenantId): array
    {
        $options = [];

        foreach (DB::table('fn_fee_types')->where('tenant_id', $tenantId)->whereNull('audience')->orderByDesc('is_active')->orderBy('name')->get(['id', 'code', 'name', 'is_active']) as $type) {
            $options[] = ['value' => (string) $type->id, 'label' => (string) $type->name.' ('.(string) $type->code.')'.($type->is_active ? '' : ' — nonaktif')];
        }

        return $options;
    }

    /**
     * Tunggakan awal yang belum batal milik siswa ini dengan jenis biaya & nominal yang sama (kemungkinan dobel).
     */
    public function similarCount(string $tenantId, string $enrollmentId, string $feeTypeId, int $amount): int
    {
        if (! Str::isUuid($enrollmentId) || ! Str::isUuid($feeTypeId)) {
            return 0;
        }

        return DB::table('fn_invoices')
            ->where('tenant_id', $tenantId)
            ->where('enrollment_id', $enrollmentId)
            ->where('fee_type_id', $feeTypeId)
            ->where('is_opening', true)
            ->where('amount', $amount)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->count();
    }

    /**
     * @return string id tagihan baru
     *
     * @throws FinanceException
     */
    public function create(
        string $tenantId,
        string $organizationId,
        string $enrollmentId,
        string $feeTypeId,
        string $description,
        int $amount,
        string $billedOn,
        ?string $dueDate,
        bool $confirmDuplicate,
        ?string $membershipId,
    ): string {
        $student = Str::isUuid($enrollmentId) ? ($this->students->describe($tenantId, [$enrollmentId])[$enrollmentId] ?? null) : null;

        if ($student === null || $student['organization_id'] !== $organizationId) {
            throw FinanceException::make('enrollment_id', 'Siswa tidak ditemukan di lembaga ini.');
        }

        $feeType = Str::isUuid($feeTypeId)
            ? DB::table('fn_fee_types')->where('tenant_id', $tenantId)->whereNull('audience')->where('id', $feeTypeId)->first(['id', 'code', 'name'])
            : null;

        if ($feeType === null) {
            throw FinanceException::make('fee_type_id', 'Pilih jenis biaya.');
        }

        $description = (string) preg_replace('/\s+/u', ' ', trim($description));

        if ($description === '' || mb_strlen($description) > self::DESCRIPTION_MAX_LENGTH) {
            throw FinanceException::make('description', 'Keterangan wajib diisi, maksimal '.self::DESCRIPTION_MAX_LENGTH.' karakter.');
        }

        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw FinanceException::make('amount', 'Nominal Rp 1 – Rp 100.000.000.');
        }

        $billedOn = $this->date($billedOn, 'billed_on', 'Tanggal tagihan');
        $today = BusinessClock::todayString();
        $earliest = self::earliestBilledOn();

        if ($billedOn > $today) {
            throw FinanceException::make('billed_on', 'Tanggal tagihan tidak boleh di masa depan.');
        }

        if ($billedOn < $earliest) {
            throw FinanceException::make('billed_on', 'Tanggal tagihan paling lama '.self::MAX_YEARS_BACK.' tahun ke belakang.');
        }

        $dueDate = $dueDate === null || trim($dueDate) === '' ? $billedOn : $this->date($dueDate, 'due_date', 'Jatuh tempo');

        if ($dueDate < $billedOn) {
            throw FinanceException::make('due_date', 'Jatuh tempo tidak boleh sebelum tanggal tagihan.');
        }

        // Periode tutup buku; sebelum tanggal mulai pembukuan ikut terkunci bila bulan pertamanya terkunci.
        $this->lock->assertChangeable($tenantId, $billedOn, 'billed_on');

        $yearId = $this->yearFor($tenantId, $organizationId, $billedOn);

        if ($yearId === null) {
            throw FinanceException::make('form', 'Lembaga ini belum punya tahun ajaran di kalender akademik.');
        }

        if (! $confirmDuplicate && $this->similarCount($tenantId, $enrollmentId, (string) $feeType->id, $amount) > 0) {
            throw FinanceException::make('confirm_duplicate', 'Siswa ini sudah punya tunggakan awal '.(string) $feeType->name.' dengan nominal yang sama. Centang "Tetap simpan" bila memang berbeda.');
        }

        return DB::transaction(function () use ($tenantId, $organizationId, $enrollmentId, $yearId, $feeType, $description, $amount, $billedOn, $dueDate, $membershipId, $student): string {
            $id = $this->insert($tenantId, $organizationId, $enrollmentId, $yearId, (string) $feeType->id, $description, $amount, $billedOn, $dueDate, $membershipId);
            // Sekolah/kelas & asrama/kamar santri pada tanggal tagihan (FN-10b, §25.4).
            $this->scopes->record($tenantId, [$id]);

            // Keterangan tidak dicatat (bisa memuat keadaan pribadi); jenis, nominal, tanggal cukup sebagai jejak.
            $this->audit->record(
                FinanceAuditAction::OPENING_INVOICE_CREATED,
                FinanceAuditAction::SUBJECT_INVOICE,
                $id,
                ['siswa' => $student['name'], 'jenis_biaya' => (string) $feeType->code, 'nominal' => $amount, 'tanggal_tagihan' => $billedOn, 'jatuh_tempo' => $dueDate],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return $id;
        });
    }

    /**
     * Simpan satu tunggakan awal yang sudah diperiksa (dipakai `create` dan impor FN-9b, di dalam transaksi pemanggil).
     * Pengaman database tetap berlaku: kunci periode (trigger PB-4) dan CHECK tunggakan awal.
     *
     * @return string id tagihan baru
     */
    public function insert(string $tenantId, string $organizationId, string $enrollmentId, string $yearId, string $feeTypeId, string $description, int $amount, string $billedOn, string $dueDate, ?string $membershipId, ?string $importId = null): string
    {
        $id = (string) Str::uuid7();
        $now = now();

        DB::table('fn_invoices')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'organization_id' => $organizationId,
            'enrollment_id' => $enrollmentId,
            'academic_year_id' => $yearId,
            'fee_type_id' => $feeTypeId,
            'period' => null,
            'description' => $description,
            'grade' => null,
            'base_amount' => $amount,
            'discount_amount' => 0,
            'discount_label' => null,
            'amount' => $amount,
            'paid_amount' => 0,
            'due_date' => $dueDate,
            'status' => InvoiceStatus::Open->value,
            'is_opening' => true,
            'billed_on' => $billedOn,
            'import_id' => $importId,
            'created_by_membership_id' => $membershipId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * Tanggal tagihan paling awal yang diterima (10 tahun ke belakang dari hari ini).
     */
    public static function earliestBilledOn(): string
    {
        $today = BusinessClock::todayString();

        return (CarbonImmutable::createFromFormat('!Y-m-d', $today) ?: CarbonImmutable::today())->subYears(self::MAX_YEARS_BACK)->toDateString();
    }

    /**
     * Tahun ajaran kalender lembaga yang memuat tanggal itu; bila tidak ada, tahun ajaran berjalan / terbaru [ASUMSI].
     */
    public function yearFor(string $tenantId, string $organizationId, string $date): ?string
    {
        $years = $this->years->forOrganization($tenantId, $organizationId);

        foreach ($years as $year) {
            if ($year['start_date'] <= $date && $date <= $year['end_date']) {
                return $year['id'];
            }
        }

        foreach ($years as $year) {
            if ($year['is_current']) {
                return $year['id'];
            }
        }

        return $years[0]['id'] ?? null;
    }

    /**
     * @throws FinanceException
     */
    private function date(string $value, string $field, string $label): string
    {
        // Sama dengan ManualJournals: pola dicek dulu (Carbon bisa melempar pengecualian untuk teks yang salah format),
        // lalu tanggal mustahil (mis. 2026-02-30) ditolak lewat perbandingan hasilnya.
        $value = trim($value);
        $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;

        if ($parsed === null || $parsed->toDateString() !== $value) {
            throw FinanceException::make($field, "{$label} tidak valid.");
        }

        return $parsed->toDateString();
    }
}
