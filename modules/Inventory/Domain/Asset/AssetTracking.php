<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Cara mencatat aset tetap (PRD-013 OD-IV-02): per unit (kode & label sendiri) atau kolektif (satu kode untuk
 * sekelompok barang sejenis, jumlah per kondisi).
 */
enum AssetTracking: string
{
    case Unit = 'UNIT';
    case Collective = 'KOLEKTIF';

    public function label(): string
    {
        return match ($this) {
            self::Unit => 'Per unit',
            self::Collective => 'Kolektif',
        };
    }
}
