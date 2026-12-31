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

    /** Ditutup kasir, menunggu diperiksa bendahara. */
    case Closed = 'DITUTUP';

    /** Dikembalikan bendahara; kasir menghitung ulang uangnya, tanpa transaksi baru. */
    case Returned = 'DIKEMBALIKAN';

    case Verified = 'DIPERIKSA';

    /** Masih dipegang kasir; paling banyak satu per kasir per lembaga. */
    public const RUNNING = [self::Open->value, self::Counted->value];

    public function running(): bool
    {
        return in_array($this->value, self::RUNNING, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Counted => 'Menunggu alasan selisih',
            self::Closed => 'Menunggu diperiksa',
            self::Returned => 'Dikembalikan',
            self::Verified => 'Diperiksa',
        };
    }
}
