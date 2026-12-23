<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Jenis kejadian di riwayat barang (PRD-013 §6.3). IV-3 menambah mutasi (§7.3), IV-5 peminjaman, IV-6 kerusakan.
 */
enum AssetEventType: string
{
    case Received = 'DITERIMA';
    case Imported = 'DIIMPOR';
    case Updated = 'DIUBAH';
    case ConditionCorrected = 'KOREKSI_KONDISI';
    case Voided = 'DIBATALKAN';
    case Moved = 'DIPINDAH';
    case Split = 'DIPECAH';
    case SplitFrom = 'DIPECAH_DARI';
    case Loaned = 'DIPINJAM';
    case Returned = 'DIKEMBALIKAN';
    /** Laporan kerusakan diterima petugas (IV-6a, PRD-013 §10.5). */
    case Damaged = 'KERUSAKAN';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Diterima',
            self::Imported => 'Diimpor',
            self::Updated => 'Data diubah',
            self::ConditionCorrected => 'Koreksi kondisi',
            self::Voided => 'Penerimaan dibatalkan',
            self::Moved => 'Dipindah',
            self::Split => 'Dipecah',
            self::SplitFrom => 'Hasil pecahan',
            self::Loaned => 'Dipinjam',
            self::Returned => 'Dikembalikan',
            self::Damaged => 'Kerusakan',
        };
    }
}
