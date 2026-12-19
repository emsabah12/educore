<?php

namespace Modules\Finance\Application\Invoice\Import;

/**
 * Satu baris file impor tunggakan awal selama diperiksa (PRD-003 §23, FN-9b). Kelas dengan properti bertipe, bukan
 * array shape yang diisi bertahap (pelajaran FN-8a/FN-8b fix1).
 */
final class OpeningImportLine
{
    /** @var array{enrollment_id: string, name: string, class: string|null, active: bool}|null */
    public ?array $student = null;

    /** @var list<string> */
    public array $warnings = [];

    /**
     * @param  array{id: string, code: string, name: string, kind: string}|null  $feeType
     * @param  list<string>  $errors
     */
    public function __construct(
        public readonly int $line,
        public readonly string $identifier,
        public readonly bool $numeric,
        public readonly ?array $feeType,
        public readonly ?string $description,
        public readonly ?int $amount,
        public readonly ?string $billedOn,
        public readonly ?string $dueDate,
        public array $errors = [],
    ) {}

    /**
     * Semua isian terbaca dan siswanya diketahui.
     *
     * @phpstan-assert-if-true !null $this->student
     * @phpstan-assert-if-true !null $this->feeType
     * @phpstan-assert-if-true !null $this->description
     * @phpstan-assert-if-true !null $this->amount
     * @phpstan-assert-if-true !null $this->billedOn
     * @phpstan-assert-if-true !null $this->dueDate
     */
    public function usable(): bool
    {
        return $this->errors === [] && $this->student !== null && $this->feeType !== null && $this->description !== null
            && $this->amount !== null && $this->billedOn !== null && $this->dueDate !== null;
    }
}
