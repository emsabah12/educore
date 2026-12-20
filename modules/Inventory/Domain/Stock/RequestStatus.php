<?php

namespace Modules\Inventory\Domain\Stock;

/** Status permintaan barang (PRD-013 §8.5). */
enum RequestStatus: string
{
    case Submitted = 'DIAJUKAN';
    case Fulfilled = 'DISERAHKAN';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Diajukan',
            self::Fulfilled => 'Diserahkan',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
