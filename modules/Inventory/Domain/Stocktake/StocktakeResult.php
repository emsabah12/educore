<?php

namespace Modules\Inventory\Domain\Stocktake;

/** Hasil cek satu barang di lembar opname (PRD-013 §12.1). */
enum StocktakeResult: string
{
    case Pending = 'BELUM';
    case Present = 'ADA';
    case Missing = 'TIDAK_ADA';
    case Elsewhere = 'DI_RUANG_LAIN';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Belum dicek',
            self::Present => 'Ada',
            self::Missing => 'Tidak ada',
            self::Elsewhere => 'Di ruang lain',
        };
    }
}
