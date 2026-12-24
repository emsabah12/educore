<?php

namespace Modules\Inventory\Domain\Maintenance;

/** Status perawatan (PRD-013 §10.2): Berjalan → Selesai; atau Dibatalkan (alasan) bila salah catat. */
enum MaintenanceStatus: string
{
    case Running = 'BERJALAN';
    case Finished = 'SELESAI';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Berjalan',
            self::Finished => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
