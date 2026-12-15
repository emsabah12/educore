<?php

namespace Modules\Finance\Application\Import;

/**
 * Satu baris file impor pembayaran selama diperiksa (PRD-003 §22.1). Dipakai hanya di dalam `PaymentImporter`:
 * isi file dibaca lebih dulu, lalu siswa, pesan salah/peringatan, dan alokasi diisi bertahap.
 */
final class PaymentImportLine
{
    /** @var array{enrollment_id: string, name: string, class: string|null, active: bool}|null */
    public ?array $student = null;

    /** @var list<string> tagihan yang akan dilunasi (simulasi) */
    public array $allocations = [];

    /** @var list<string> */
    public array $warnings = [];

    /**
     * @param  array{id: string, code: string, name: string, kind: string}|null  $feeType
     * @param  list<string>  $errors
     */
    public function __construct(
        public readonly int $line,
        public readonly string $identifier,
        /** Sel NIS/NISN berupa angka Excel (angka 0 di depan bisa hilang). */
        public readonly bool $numeric,
        public readonly ?string $date,
        public readonly ?int $amount,
        public readonly ?string $method,
        public readonly ?array $feeType,
        /** Tanggal 1 bulan tagihan yang dituju (Y-m-d) atau null. */
        public readonly ?string $month,
        /** Label tujuan untuk pesan, mis. "SPP — Agustus 2026". */
        public readonly ?string $target,
        public readonly ?string $reference,
        public readonly ?string $note,
        public array $errors,
    ) {}

    /**
     * Baris bisa disimulasikan: tanpa salah dan isian pokok lengkap.
     *
     * @phpstan-assert-if-true !null $this->student
     * @phpstan-assert-if-true !null $this->date
     * @phpstan-assert-if-true !null $this->amount
     * @phpstan-assert-if-true !null $this->method
     */
    public function usable(): bool
    {
        return $this->errors === [] && $this->student !== null && $this->date !== null && $this->amount !== null && $this->method !== null;
    }
}
