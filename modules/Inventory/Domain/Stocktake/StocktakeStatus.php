<?php

namespace Modules\Inventory\Domain\Stocktake;

/** Status sesi opname (PRD-013 §12.1): Berjalan → Ditutup (temuan diterapkan); atau Dibatalkan (tanpa perubahan). */
enum StocktakeStatus: string
{
    case Running = 'BERJALAN';
    case Closed = 'DITUTUP';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Berjalan',
            self::Closed => 'Ditutup',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
