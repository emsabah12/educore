<?php

namespace Modules\Inventory\Domain\Stock;

/** Jenis riwayat stok habis pakai (PRD-013 §8.2). Masuk/Batal keluar menambah, sisanya mengurangi. */
enum StockMovementType: string
{
    case In = 'MASUK';
    case InVoided = 'BATAL_MASUK';
    case Out = 'KELUAR';
    case Handed = 'DISERAHKAN';
    case OutVoided = 'BATAL_KELUAR';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Masuk',
            self::InVoided => 'Batal masuk',
            self::Out => 'Keluar',
            self::Handed => 'Diserahkan',
            self::OutVoided => 'Batal keluar',
        };
    }
}
