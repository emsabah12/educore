<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Status siklus aset (PRD-013 OD-IV-06), terpisah dari kondisi fisik. IV-2 memakai Aktif & Dibatalkan; status lain
 * ditambah di tahapnya.
 */
enum AssetStatus: string
{
    case Active = 'AKTIF';
    case Voided = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Voided => 'Dibatalkan',
        };
    }
}
