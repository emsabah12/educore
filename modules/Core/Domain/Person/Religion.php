<?php

namespace Modules\Core\Domain\Person;

/** Agama; daftarnya sama dengan formulir F-PD Dapodik (PRD-002 §29.1). */
enum Religion: string
{
    case Islam = 'ISLAM';
    case Protestant = 'KRISTEN';
    case Catholic = 'KATOLIK';
    case Hindu = 'HINDU';
    case Buddhist = 'BUDDHA';
    case Confucian = 'KHONGHUCU';
    case Belief = 'KEPERCAYAAN';

    public function label(): string
    {
        return match ($this) {
            self::Islam => 'Islam',
            self::Protestant => 'Kristen Protestan',
            self::Catholic => 'Katolik',
            self::Hindu => 'Hindu',
            self::Buddhist => 'Buddha',
            self::Confucian => 'Khonghucu',
            self::Belief => 'Kepercayaan kepada Tuhan YME',
        };
    }
}
