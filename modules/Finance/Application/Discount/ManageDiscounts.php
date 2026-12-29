<?php

namespace Modules\Finance\Application\Discount;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Fee\FeeType;

/**
 * Potongan/beasiswa per siswa (PRD-003 §4, FN-1b). Hak akses (finance.invoices.manage di lembaga
 * pendaftaran) dicek pemanggil.
 *
 * Aturan [ASUMSI disetujui 2026-10-29, rincian FN-1b]:
 * - satu potongan per pendaftaran × jenis biaya × tahun ajaran; simpan ulang = ubah;
 * - PERSEN 1–100 (bulat) atau NOMINAL Rp 1 s.d. Rp 100.000.000 per tagihan;
 * - alasan wajib, maks. 100 karakter (mis. "Yatim", "Anak guru"); tidak dicatat di audit (bisa memuat
 *   keadaan pribadi siswa);
 * - pendaftaran wajib masih aktif di lembaga itu; tahun ajaran dari kalender lembaga; jenis biaya aktif;
 * - hapus boleh; potongan hanya memengaruhi tagihan yang dibuat sesudahnya (FN-2), kecuali bendahara memilih
 *   "Terapkan juga ke tagihan yang sudah dibuat" (FN-7a, §24.2 — `DiscountApplier`);
 * - jenis bulanan boleh punya bulan mulai berlaku (FN-7a, OD-FN-20); kosong / bulan pertama tahun ajaran = seluruh tahun.
 *
 * @phpstan-import-type Plan from DiscountApplier
 */
final class ManageDiscounts
{
    public const KIND_PERCENT = 'PERSEN';

    public const KIND_AMOUNT = 'NOMINAL';

    public const REASON_MAX_LENGTH = 100;

    public function __construct(
        private readonly ManageFeeTypes $types,
        private readonly AcademicYears $years,
        private readonly EnrolledStudents $students,
        private readonly AuditLogger $audit,
        private readonly DiscountApplier $applier,
    ) {}

    /**
     * Simpan potongan; bila `$apply`, sekaligus terapkan ke tagihan yang sudah dibuat (FN-7a).
     *
     * @return array{created: bool, applied: int, skipped: int}
     *
     * @throws FinanceException
     */
    public function set(string $tenantId, string $organizationId, string $enrollmentId, string $typeId, string $yearId, string $kind, mixed $value, string $reason, ?string $membershipId, ?string $startsMonth = null, bool $apply = false): array
    {
        [$percent, $amount] = $this->value($kind, $value);

        $reason = (string) preg_replace('/\s+/u', ' ', trim($reason));

        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw FinanceException::make('reason', 'Alasan potongan wajib diisi, maksimal '.self::REASON_MAX_LENGTH.' karakter.');
        }

        $student = $this->students->describe($tenantId, [$enrollmentId])[$enrollmentId] ?? null;

        if ($student === null || $student['organization_id'] !== $organizationId || ! $student['active']) {
            throw FinanceException::make('enrollment_id', 'Pilih siswa yang masih terdaftar di lembaga ini.');
        }

        $year = $this->year($tenantId, $organizationId, $yearId);

        try {
            return DB::transaction(function () use ($tenantId, $organizationId, $enrollmentId, $typeId, $year, $percent, $amount, $reason, $membershipId, $startsMonth, $apply): array {
                $type = $this->types->lock($tenantId, $typeId);

                if (! $type->is_active) {
                    throw FinanceException::make('fee_type_id', "{$type->name} nonaktif; tidak bisa diberi potongan.");
                }

                $startsOn = $this->startsOn($type->kind === FeeKind::Monthly, $startsMonth, $year);
                $created = $this->write($tenantId, $organizationId, $enrollmentId, $type->id, $year['id'], $percent, $amount, $reason, $startsOn, $membershipId);

                $this->audit->record(
                    FinanceAuditAction::DISCOUNT_SET,
                    FinanceAuditAction::SUBJECT_ENROLLMENT,
                    $enrollmentId,
                    ['jenis_biaya' => $type->code, 'tahun_ajaran' => $year['name'], 'potongan' => $percent !== null ? "{$percent}%" : Rupiah::format((int) $amount), 'mulai' => $startsOn === null ? null : substr($startsOn, 0, 7), 'baru' => $created],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );

                $result = ['applied' => 0, 'skipped' => 0];

                if ($apply) {
                    $result = $this->applyNow($tenantId, $organizationId, $enrollmentId, $type->id, (string) $type->code, $year, ['percent' => $percent, 'amount' => $amount], $startsOn);
                }

                return ['created' => $created] + $result;
            });
        } catch (UniqueConstraintViolationException) {
            throw FinanceException::make('form', 'Potongan ini baru saja disimpan pengguna lain. Muat ulang halaman lalu coba lagi.');
        }
    }

    /**
     * Satu baris impor potongan (FN-12, §27), di dalam transaksi pemanggil: isian sudah diperiksa importer (siswa aktif,
     * jenis biaya aktif, besar, bulan mulai, alasan). Tanpa audit per baris — importer mencatat satu audit per impor.
     *
     * @return array{created: bool, applied: int, skipped: int, difference: int}
     */
    public function importRow(string $tenantId, string $organizationId, string $enrollmentId, string $typeId, string $yearId, ?int $percent, ?int $amount, string $reason, ?string $startsOn, ?string $membershipId, bool $apply): array
    {
        $type = $this->types->lock($tenantId, $typeId);

        if (! $type->is_active) {
            throw FinanceException::make('form', "{$type->name} nonaktif; tidak bisa diberi potongan.");
        }

        $created = $this->write($tenantId, $organizationId, $enrollmentId, $type->id, $yearId, $percent, $amount, $reason, $startsOn, $membershipId);

        if (! $apply) {
            return ['created' => $created, 'applied' => 0, 'skipped' => 0, 'difference' => 0];
        }

        $plan = $this->applier->plan($tenantId, $enrollmentId, $type->id, $yearId, ['percent' => $percent, 'amount' => $amount], $startsOn, forUpdate: true);
        $this->applier->apply($tenantId, $plan);

        return ['created' => $created, 'applied' => count($plan['changes']), 'skipped' => count($plan['skipped']), 'difference' => $plan['difference']];
    }

    /**
     * Tulis potongan (baru atau ganti); true bila baru.
     */
    private function write(string $tenantId, string $organizationId, string $enrollmentId, string $typeId, string $yearId, ?int $percent, ?int $amount, string $reason, ?string $startsOn, ?string $membershipId): bool
    {
        $existing = DB::table('fn_discounts')
            ->where('enrollment_id', $enrollmentId)
            ->where('fee_type_id', $typeId)
            ->where('academic_year_id', $yearId)
            ->lockForUpdate()
            ->first(['id']);

        $values = [
            'percent' => $percent,
            'amount' => $amount,
            'reason' => $reason,
            'starts_on' => $startsOn,
            'updated_by_membership_id' => $membershipId,
            'updated_at' => now(),
        ];

        if ($existing === null) {
            DB::table('fn_discounts')->insert($values + [
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'enrollment_id' => $enrollmentId,
                'fee_type_id' => $typeId,
                'academic_year_id' => $yearId,
                'created_at' => now(),
            ]);
        } else {
            DB::table('fn_discounts')->where('id', $existing->id)->update($values);
        }

        return $existing === null;
    }

    /**
     * Pratinjau "Terapkan ke tagihan yang sudah dibuat" untuk isian form potongan; tidak menulis apa pun.
     *
     * @return Plan
     *
     * @throws FinanceException
     */
    public function previewSet(string $tenantId, string $organizationId, string $enrollmentId, string $typeId, string $yearId, string $kind, mixed $value, ?string $startsMonth): array
    {
        [$percent, $amount] = $this->value($kind, $value);
        $student = Str::isUuid($enrollmentId) ? ($this->students->describe($tenantId, [$enrollmentId])[$enrollmentId] ?? null) : null;

        if ($student === null || $student['organization_id'] !== $organizationId) {
            throw FinanceException::make('enrollment_id', 'Pilih siswa yang masih terdaftar di lembaga ini.');
        }

        $year = $this->year($tenantId, $organizationId, $yearId);
        $type = Str::isUuid($typeId) ? FeeType::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($typeId)->first() : null;

        if (! $type instanceof FeeType) {
            throw FinanceException::make('fee_type_id', 'Pilih jenis biaya.');
        }

        $startsOn = $this->startsOn($type->kind === FeeKind::Monthly, $startsMonth, $year);

        return $this->applier->plan($tenantId, $enrollmentId, $type->id, $year['id'], ['percent' => $percent, 'amount' => $amount], $startsOn);
    }

    /**
     * Pratinjau "kembalikan tagihan yang sudah dibuat ke tarif penuh" saat menghapus potongan.
     *
     * @return Plan
     *
     * @throws FinanceException
     */
    public function previewRemove(string $tenantId, string $discountId): array
    {
        $discount = $this->find($tenantId, $discountId, false);

        return $this->applier->plan($tenantId, $discount['enrollment_id'], $discount['fee_type_id'], $discount['academic_year_id'], null, $discount['starts_on']);
    }

    /**
     * Lembaga pemilik potongan (untuk cek hak akses sebelum menghapus), atau null bila tidak ada.
     */
    public function organizationOf(string $tenantId, string $discountId): ?string
    {
        if (! Str::isUuid($discountId)) {
            return null;
        }

        $organizationId = DB::table('fn_discounts')->where('tenant_id', $tenantId)->where('id', $discountId)->value('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }

    /**
     * Hapus potongan; bila `$apply`, tagihan yang sudah dibuat (sejak bulan mulai berlaku) kembali ke tarif penuh.
     *
     * @return array{applied: int, skipped: int}
     *
     * @throws FinanceException
     */
    public function remove(string $tenantId, string $discountId, bool $apply = false): array
    {
        return DB::transaction(function () use ($tenantId, $discountId, $apply): array {
            $discount = $this->find($tenantId, $discountId, true);
            $organizationId = $discount['organization_id'];
            $yearName = $this->yearName($tenantId, $organizationId, $discount['academic_year_id']);

            DB::table('fn_discounts')->where('id', $discount['id'])->delete();

            $this->audit->record(
                FinanceAuditAction::DISCOUNT_REMOVED,
                FinanceAuditAction::SUBJECT_ENROLLMENT,
                $discount['enrollment_id'],
                ['jenis_biaya' => $discount['code'], 'tahun_ajaran' => $yearName],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            if (! $apply) {
                return ['applied' => 0, 'skipped' => 0];
            }

            return $this->applyNow($tenantId, $organizationId, $discount['enrollment_id'], $discount['fee_type_id'], $discount['code'], ['id' => $discount['academic_year_id'], 'name' => $yearName], null, $discount['starts_on']);
        });
    }

    /**
     * Terapkan potongan (atau tarif penuh bila null) ke tagihan yang sudah dibuat, di dalam transaksi pemanggil.
     *
     * @param  array{id: string, name: string}  $year
     * @param  array{percent: int|null, amount: int|null}|null  $discount
     * @return array{applied: int, skipped: int}
     */
    private function applyNow(string $tenantId, string $organizationId, string $enrollmentId, string $typeId, string $typeCode, array $year, ?array $discount, ?string $startsOn): array
    {
        $plan = $this->applier->plan($tenantId, $enrollmentId, $typeId, $year['id'], $discount, $startsOn, forUpdate: true);
        $this->applier->apply($tenantId, $plan);

        if ($plan['changes'] !== [] || $plan['skipped'] !== []) {
            $this->audit->record(
                FinanceAuditAction::DISCOUNT_APPLIED,
                FinanceAuditAction::SUBJECT_ENROLLMENT,
                $enrollmentId,
                ['jenis_biaya' => $typeCode, 'tahun_ajaran' => $year['name'], 'disesuaikan' => count($plan['changes']), 'dilewati' => count($plan['skipped']), 'selisih' => $plan['difference']],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );
        }

        return ['applied' => count($plan['changes']), 'skipped' => count($plan['skipped'])];
    }

    /**
     * @return array{id: string, enrollment_id: string, organization_id: string, academic_year_id: string, fee_type_id: string, starts_on: string|null, code: string}
     *
     * @throws FinanceException
     */
    private function find(string $tenantId, string $discountId, bool $forUpdate): array
    {
        $query = DB::table('fn_discounts as d')
            ->join('fn_fee_types as t', 't.id', '=', 'd.fee_type_id')
            ->where('d.tenant_id', $tenantId)
            ->where('d.id', $discountId);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $discount = Str::isUuid($discountId)
            ? $query->first(['d.id', 'd.enrollment_id', 'd.organization_id', 'd.academic_year_id', 'd.fee_type_id', 'd.starts_on', 't.code'])
            : null;

        if ($discount === null) {
            throw FinanceException::make('form', 'Potongan tidak ditemukan di yayasan ini.');
        }

        return [
            'id' => (string) $discount->id,
            'enrollment_id' => (string) $discount->enrollment_id,
            'organization_id' => (string) $discount->organization_id,
            'academic_year_id' => (string) $discount->academic_year_id,
            'fee_type_id' => (string) $discount->fee_type_id,
            'starts_on' => $discount->starts_on === null ? null : substr((string) $discount->starts_on, 0, 10),
            'code' => (string) $discount->code,
        ];
    }

    /**
     * @return array{0: int|null, 1: int|null} [persen, nominal]
     *
     * @throws FinanceException
     */
    private function value(string $kind, mixed $value): array
    {
        return match ($kind) {
            self::KIND_PERCENT => [$this->percent($value), null],
            self::KIND_AMOUNT => [null, Rupiah::parse($value, 'value', 'nominal potongan', 1, ManageFeeRates::MAX_AMOUNT)],
            default => throw FinanceException::make('kind', 'Pilih jenis potongan: persen atau nominal.'),
        };
    }

    /**
     * Bulan mulai berlaku → tanggal 1 bulan itu, atau null (seluruh tahun). Hanya jenis bulanan; harus di dalam tahun
     * ajaran. Bulan pertama tahun ajaran disimpan sebagai null (sama dengan seluruh tahun).
     *
     * @param  array{start_date: string, end_date: string}  $year
     *
     * @throws FinanceException
     */
    private function startsOn(bool $monthly, ?string $startsMonth, array $year): ?string
    {
        if (! $monthly || $startsMonth === null || trim($startsMonth) === '') {
            return null;
        }

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($startsMonth)) !== 1) {
            throw FinanceException::make('starts_month', 'Pilih bulan mulai berlaku.');
        }

        $startsOn = trim($startsMonth).'-01';
        $firstMonth = substr($year['start_date'], 0, 7).'-01';

        if ($startsOn < $firstMonth || $startsOn > $year['end_date']) {
            throw FinanceException::make('starts_month', 'Bulan mulai berlaku harus di dalam tahun ajaran.');
        }

        return $startsOn === $firstMonth ? null : $startsOn;
    }

    /**
     * @throws FinanceException
     */
    private function percent(mixed $value): int
    {
        $text = is_int($value) ? (string) $value : (is_string($value) ? str_replace(['%', ' '], '', trim($value)) : '');

        if (preg_match('/^\d{1,3}$/', $text) !== 1 || (int) $text < 1 || (int) $text > 100) {
            throw FinanceException::make('value', 'Persen potongan harus angka bulat 1–100.');
        }

        return (int) $text;
    }

    /**
     * @return array{id: string, name: string, start_date: string, end_date: string, is_current: bool}
     *
     * @throws FinanceException
     */
    private function year(string $tenantId, string $organizationId, string $yearId): array
    {
        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            if ($year['id'] === $yearId) {
                return $year;
            }
        }

        throw FinanceException::make('academic_year_id', 'Pilih tahun ajaran dari kalender akademik lembaga ini.');
    }

    private function yearName(string $tenantId, string $organizationId, string $yearId): string
    {
        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            if ($year['id'] === $yearId) {
                return $year['name'];
            }
        }

        return $yearId;
    }
}
