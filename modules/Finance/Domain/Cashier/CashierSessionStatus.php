<?php

namespace Modules\Finance\Domain\Cashier;

/**
 * Status sesi kasir (PRD-017 §4).
 */
enum CashierSessionStatus: string
{
    case Open = 'TERBUKA';

    /** Uang fisik sudah dihitung dan ada selisih yang belum dijelaskan; transaksi berhenti. */
    case Counted = 'DIHITUNG';

    case Closed = 'DITUTUP';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Counted => 'Menunggu alasan selisih',
            self::Closed => 'Ditutup',
        };
    }
}
