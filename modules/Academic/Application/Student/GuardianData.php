<?php

namespace Modules\Academic\Application\Student;

use Modules\Academic\Domain\Student\GuardianRelation;
use Modules\Core\Domain\Person\Gender;

/**
 * Satu baris orang tua/wali di form tambah siswa (PRD-002 §4.5). Isian sudah dirapikan.
 * $nik opsional; NIK yang sudah tercatat di yayasan ini = orang yang sama (dipakai ulang).
 * $membershipId diisi bila orang tua/wali dipilih dari pencarian (data diri lain diabaikan).
 */
final readonly class GuardianData
{
    public function __construct(
        public GuardianRelation $relation,
        public string $name,
        public ?Gender $gender,
        public ?string $phone,
        public ?string $nik = null,
        public ?string $membershipId = null,
        /** Mis. "Paman"; hanya untuk wali/lainnya. */
        public ?string $relationNote = null,
    ) {}
}
