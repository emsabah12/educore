<?php

namespace Modules\Finance\Application\Invoice;

use Modules\Finance\Application\Fee\Cohort;

/**
 * Angkatan tarif satu santri (PRD-003 §25.3). `cohort` null = tidak bisa dihitung (lembaga tanpa kalender).
 */
final class CohortOfStudent
{
    public function __construct(
        public readonly ?int $cohort,
        public readonly bool $manual,
        public readonly ?string $reason,
    ) {}

    public function label(): ?string
    {
        return $this->cohort === null ? null : Cohort::label($this->cohort);
    }
}
