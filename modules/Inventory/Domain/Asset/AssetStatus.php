<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Status siklus aset (PRD-013 OD-IV-06), terpisah dari kondisi fisik. IV-2 memakai Aktif & Dibatalkan, IV-5 Dipinjam;
 * status lain ditambah di tahapnya.
 */
enum AssetStatus: string
{
    case Active = 'AKTIF';
    /** Barang per unit yang sedang dipinjam (IV-5, PRD-013 §9.1). Kolektif tetap Aktif dengan `qty_loaned`. */
    case Loaned = 'DIPINJAM';
    case Voided = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Loaned => 'Dipinjam',
            self::Voided => 'Dibatalkan',
        };
    }
}
