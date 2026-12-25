<?php

namespace Modules\Inventory\Domain\Stock;

/**
 * Jenis riwayat stok habis pakai (PRD-013 §8.2). Masuk/Batal keluar menambah, Keluar/Diserahkan/Batal masuk mengurangi,
 * Penyesuaian opname (IV-11 §15) bisa keduanya.
 */
enum StockMovementType: string
{
    case In = 'MASUK';
    case InVoided = 'BATAL_MASUK';
    case Out = 'KELUAR';
    case Handed = 'DISERAHKAN';
    case OutVoided = 'BATAL_KELUAR';
    case Adjustment = 'PENYESUAIAN';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Masuk',
            self::InVoided => 'Batal masuk',
            self::Out => 'Keluar',
            self::Handed => 'Diserahkan',
            self::OutVoided => 'Batal keluar',
            self::Adjustment => 'Penyesuaian opname',
        };
    }
}
