<?php

namespace Modules\Academic\Domain\Student;

/**
 * Hubungan orang tua/wali dengan siswa (PRD-002 §4.5).
 */
enum GuardianRelation: string
{
    case Father = 'AYAH';
    case Mother = 'IBU';
    case Guardian = 'WALI';
    case Other = 'LAINNYA';

    /** Keterangan (mis. "Paman") hanya untuk yang bukan ayah/ibu (§29.2). */
    public function acceptsNote(): bool
    {
        return $this === self::Guardian || $this === self::Other;
    }

    /** "Wali (Paman)". */
    public function describe(?string $note): string
    {
        return $note === null || $note === '' ? $this->label() : $this->label().' ('.$note.')';
    }

    public function label(): string
    {
        return match ($this) {
            self::Father => 'Ayah',
            self::Mother => 'Ibu',
            self::Guardian => 'Wali',
            self::Other => 'Lainnya',
        };
    }
}
