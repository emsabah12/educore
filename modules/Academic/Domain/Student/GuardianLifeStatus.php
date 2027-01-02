<?php

namespace Modules\Academic\Domain\Student;

/** Keadaan orang tua/wali (PRD-002 §29.2). */
enum GuardianLifeStatus: string
{
    case Alive = 'HIDUP';
    case Deceased = 'MENINGGAL';
    case Unknown = 'TIDAK_DIKETAHUI';

    public function label(): string
    {
        return match ($this) {
            self::Alive => 'Masih hidup',
            self::Deceased => 'Sudah meninggal',
            self::Unknown => 'Tidak diketahui',
        };
    }

    /** Boleh menjadi kontak utama & punya akun login. */
    public function contactable(): bool
    {
        return $this === self::Alive;
    }
}
