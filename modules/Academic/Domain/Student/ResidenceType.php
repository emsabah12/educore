<?php

namespace Modules\Academic\Domain\Student;

/** Jenis tempat tinggal siswa; daftarnya sama dengan formulir F-PD Dapodik (PRD-002 §29.1). */
enum ResidenceType: string
{
    case Parents = 'ORANG_TUA';
    case Guardian = 'WALI';
    case Boarding = 'KOS';
    case Dormitory = 'ASRAMA';
    case Orphanage = 'PANTI_ASUHAN';

    public function label(): string
    {
        return match ($this) {
            self::Parents => 'Bersama orang tua',
            self::Guardian => 'Wali',
            self::Boarding => 'Kos',
            self::Dormitory => 'Asrama',
            self::Orphanage => 'Panti asuhan',
        };
    }
}
