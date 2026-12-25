<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Status siklus aset (PRD-013 OD-IV-06), terpisah dari kondisi fisik. IV-2 memakai Aktif & Dibatalkan, IV-5 Dipinjam, IV-6b Dalam perbaikan;
 * status lain ditambah di tahapnya.
 */
enum AssetStatus: string
{
    case Active = 'AKTIF';
    /** Barang per unit yang sedang dipinjam (IV-5, PRD-013 §9.1). Kolektif tetap Aktif dengan `qty_loaned`. */
    case Loaned = 'DIPINJAM';
    /** Barang per unit yang sedang dirawat/diservis (IV-6b, PRD-013 §10.2). Kolektif tetap Aktif dengan `qty_repair_*`. */
    case InRepair = 'DALAM_PERBAIKAN';
    /** Per unit selama pengajuan penghapusan berjalan (IV-7a, PRD-013 §11.1). Kolektif tetap Aktif dengan `qty_writeoff_*`. */
    case PendingWriteoff = 'DIAJUKAN_DIHAPUS';
    /** Per unit selama pengajuan pindah kepemilikan berjalan (IV-12a, PRD-013 §16.2). Kolektif tetap Aktif dengan `qty_transfer_*`. */
    case PendingTransfer = 'DIAJUKAN_PINDAH';
    case WrittenOff = 'DIHAPUSKAN';
    /** Penghapusan beralasan Hilang yang disetujui (OD-IV-33). */
    case Lost = 'HILANG';
    case Voided = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Loaned => 'Dipinjam',
            self::InRepair => 'Dalam perbaikan',
            self::PendingWriteoff => 'Diajukan dihapus',
            self::PendingTransfer => 'Diajukan pindah',
            self::WrittenOff => 'Dihapuskan',
            self::Lost => 'Hilang',
            self::Voided => 'Dibatalkan',
        };
    }
}
