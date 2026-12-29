<?php

namespace Modules\Partner\Domain\Settlement;

/** Status settlement (PRD-015 §7); mengikuti pengajuan pengeluarannya. */
enum SettlementStatus: string
{
    case Waiting = 'MENUNGGU';
    case Approved = 'DISETUJUI';
    case Paid = 'DIBAYAR';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, belum dibayar',
            self::Paid => 'Dibayar',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
