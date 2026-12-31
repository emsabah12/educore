<?php

namespace Modules\Partner\Domain\Settlement;

/** Status penarikan (PRD-015 §7, §7.2); sejak MENUNGGU mengikuti pengajuan pengeluarannya. */
enum SettlementStatus: string
{
    /** Diajukan mitra, belum diperiksa kasir; belum ada pengajuan pengeluarannya. */
    case Requested = 'DIAJUKAN';
    case Waiting = 'MENUNGGU';
    case Approved = 'DISETUJUI';
    case Paid = 'DIBAYAR';
    case Cancelled = 'DIBATALKAN';

    /** Uangnya belum keluar dan belum dibatalkan. */
    public const UNFINISHED = [self::Requested->value, self::Waiting->value, self::Approved->value];

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Menunggu diperiksa kasir',
            self::Waiting => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, belum dibayar',
            self::Paid => 'Dibayar',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
