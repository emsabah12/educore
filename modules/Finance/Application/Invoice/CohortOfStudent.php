<?php

namespace Modules\Finance\Application\Invoice;

use Modules\Finance\Application\Fee\Cohort;

/**
 * Angkatan tarif satu santri (PRD-003 §25.3). `cohort` null = tidak bisa dihitung (lembaga tanpa kalender).
 * `schoolId` = sekolah formal yang dipakai mencari tarif angkatan per sekolah (§26, OD-FN-28); null = tanpa sekolah
 * formal. Sekolah selalu otomatis, juga bila angkatannya ditetapkan manual.
 */
final class CohortOfStudent
{
    public function __construct(
        public readonly ?int $cohort,
        public readonly bool $manual,
        public readonly ?string $reason,
        public readonly ?string $schoolId = null,
        public readonly ?string $schoolCode = null,
    ) {}

    public function label(): ?string
    {
        return $this->cohort === null ? null : Cohort::label($this->cohort);
    }
}
