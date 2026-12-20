<?php

namespace Modules\Inventory\Domain\Asset;

/** Jenis penerimaan (PRD-013 §8.3): aset tetap (IV-2a) atau barang habis pakai (IV-4a). */
enum ReceiptKind: string
{
    case Asset = 'ASET';
    case Supply = 'HABIS_PAKAI';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Aset tetap',
            self::Supply => 'Habis pakai',
        };
    }
}
