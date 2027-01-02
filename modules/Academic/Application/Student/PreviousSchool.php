<?php

namespace Modules\Academic\Application\Student;

/** Sekolah asal siswa saat masuk sebuah lembaga (PRD-002 §29.1); kosong = dihapus. Sudah dirapikan pemanggil. */
final readonly class PreviousSchool
{
    public const NPSN_PATTERN = '/^[0-9]{8}$/';

    public function __construct(
        public ?string $name,
        public ?string $npsn,
        public ?string $certificateNumber,
        public ?string $address = null,
    ) {}
}
