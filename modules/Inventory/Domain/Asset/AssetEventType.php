<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Jenis kejadian di riwayat barang (PRD-013 §6.3). Tahap berikutnya menambah mutasi, peminjaman, kerusakan, dst.
 */
enum AssetEventType: string
{
    case Received = 'DITERIMA';
    case Imported = 'DIIMPOR';
    case Updated = 'DIUBAH';
    case ConditionCorrected = 'KOREKSI_KONDISI';
    case Voided = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Diterima',
            self::Imported => 'Diimpor',
            self::Updated => 'Data diubah',
            self::ConditionCorrected => 'Koreksi kondisi',
            self::Voided => 'Penerimaan dibatalkan',
        };
    }
}
