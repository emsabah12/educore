<?php

namespace Modules\Laundry\Domain\Participant;

/**
 * Status kepesertaan pada suatu hari; dihitung dari tanggal, tidak disimpan.
 */
enum ParticipantStatus: string
{
    case Upcoming = 'AKAN_MULAI';
    case Active = 'AKTIF';
    case Ended = 'SELESAI';
    case Void = 'BATAL';

    public static function on(string $today, string $startOn, ?string $endOn): self
    {
        return match (true) {
            $endOn !== null && $endOn < $startOn => self::Void,
            $endOn !== null && $endOn < $today => self::Ended,
            $startOn > $today => self::Upcoming,
            default => self::Active,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'Akan mulai',
            self::Active => 'Aktif',
            self::Ended => 'Selesai',
            self::Void => 'Batal',
        };
    }

    public function isCurrent(): bool
    {
        return $this === self::Upcoming || $this === self::Active;
    }
}
