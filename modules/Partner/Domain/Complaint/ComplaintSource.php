<?php

namespace Modules\Partner\Domain\Complaint;

/** Asal komplain (PRD-015 §8a butir 1). */
enum ComplaintSource: string
{
    case Guardian = 'WALI';
    case Staff = 'PENGURUS';
    case Student = 'SANTRI';

    public function label(): string
    {
        return match ($this) {
            self::Guardian => 'Orang tua/wali',
            self::Staff => 'Pengurus',
            self::Student => 'Atas nama santri',
        };
    }
}
