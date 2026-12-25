<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Jenis kejadian di riwayat barang (PRD-013 §6.3). IV-3 menambah mutasi (§7.3), IV-5 peminjaman, IV-6 kerusakan & perawatan, IV-7 penghapusan, IV-8 opname, IV-12 pindah kepemilikan.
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
    /** Perawatan/servis (IV-6b, PRD-013 §10.5). */
    case MaintenanceStarted = 'PERAWATAN_MULAI';
    case MaintenanceFinished = 'PERAWATAN_SELESAI';
    case MaintenanceCancelled = 'PERAWATAN_BATAL';
    /** Penghapusan (IV-7a, PRD-013 §11.4). */
    case WriteoffSubmitted = 'DIAJUKAN_DIHAPUS';
    case WrittenOff = 'DIHAPUSKAN';
    case Lost = 'HILANG';
    case WriteoffReturned = 'PENGHAPUSAN_BATAL';
    /** Hasil stok opname saat sesi ditutup (IV-8a, PRD-013 §12.2 butir 6). */
    case Stocktake = 'OPNAME';
    /** Lembar cek kamar asrama (IV-10b, PRD-013 §14.4). */
    case RoomChecked = 'DICEK_KAMAR';
    /** Pindah kepemilikan antar lembaga (IV-12a, PRD-013 §16.2). */
    case TransferSubmitted = 'DIAJUKAN_PINDAH';
    case OwnershipTransferred = 'PINDAH_KEPEMILIKAN';
    case TransferredFrom = 'DITERIMA_DARI';
    case TransferReturned = 'PINDAH_BATAL';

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
            self::MaintenanceStarted => 'Perawatan dimulai',
            self::MaintenanceFinished => 'Perawatan selesai',
            self::MaintenanceCancelled => 'Perawatan dibatalkan',
            self::WriteoffSubmitted => 'Diajukan dihapus',
            self::WrittenOff => 'Dihapuskan',
            self::Lost => 'Hilang',
            self::WriteoffReturned => 'Pengajuan penghapusan ditolak/dibatalkan',
            self::Stocktake => 'Opname',
            self::RoomChecked => 'Dicek kamar',
            self::TransferSubmitted => 'Diajukan pindah kepemilikan',
            self::OwnershipTransferred => 'Pindah kepemilikan',
            self::TransferredFrom => 'Diterima dari lembaga lain',
            self::TransferReturned => 'Pengajuan pindah ditolak/dibatalkan',
        };
    }
}
