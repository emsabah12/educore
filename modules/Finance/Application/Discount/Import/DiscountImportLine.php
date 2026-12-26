<?php

namespace Modules\Finance\Application\Discount\Import;

/**
 * Satu baris file impor potongan selama diperiksa (PRD-003 §27, FN-12).
 */
final class DiscountImportLine
{
    /** @var array{enrollment_id: string, name: string, class: string|null}|null */
    public ?array $student = null;

    /** @var list<string> */
    public array $warnings = [];

    /**
     * @param  array{id: string, code: string, name: string, monthly: bool}|null  $feeType
     * @param  list<string>  $errors
     */
    public function __construct(
        public readonly int $line,
        public readonly string $identifier,
        public readonly bool $numeric,
        public readonly ?array $feeType,
        public readonly ?int $percent,
        public readonly ?int $amount,
        public readonly ?string $startsOn,
        public readonly ?string $reason,
        public array $errors = [],
    ) {}

    /**
     * Semua isian terbaca dan siswanya diketahui.
     *
     * @phpstan-assert-if-true !null $this->student
     * @phpstan-assert-if-true !null $this->feeType
     * @phpstan-assert-if-true !null $this->reason
     */
    public function usable(): bool
    {
        return $this->errors === [] && $this->student !== null && $this->feeType !== null && $this->reason !== null
            && ($this->percent !== null || $this->amount !== null);
    }

    public function label(): ?string
    {
        return $this->percent !== null ? "{$this->percent}%" : ($this->amount === null ? null : 'Rp '.number_format($this->amount, 0, ',', '.'));
    }
}
