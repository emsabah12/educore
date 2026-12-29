<?php

namespace Modules\Partner\Domain\Complaint;

/** Status komplain (PRD-015 §8a). */
enum ComplaintStatus: string
{
    case New = 'BARU';
    case Forwarded = 'DITERUSKAN';
    case Answered = 'DITANGGAPI';
    case Closed = 'SELESAI';
    case Rejected = 'DITOLAK';

    /** Status yang boleh dilihat mitra. */
    public const FOR_PARTNER = [self::Forwarded, self::Answered, self::Closed];

    public function label(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Forwarded => 'Diteruskan ke mitra',
            self::Answered => 'Ditanggapi mitra',
            self::Closed => 'Selesai',
            self::Rejected => 'Ditolak',
        };
    }
}
