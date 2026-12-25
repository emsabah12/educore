<?php

namespace Modules\Dormitory\Contracts;

/**
 * Kontrak publik inventaris kamar asrama (DM-12) untuk penyatuan ke Sarpras (PRD-013 IV-10 §14.3, OD-IV-47).
 *
 * Urutan pemakaian saat menyatukan: di dalam satu transaksi, `lockActiveItems` (mengunci asrama sehingga DM-12 tidak
 * bisa diubah bersamaan) → Sarpras membuat asetnya → `markUnified`. Sesudah itu DM-12 asrama tersebut baca saja.
 *
 * @phpstan-type ItemRow array{id: string, room_id: string, name: string, code: string|null, note: string|null, good: int, minor: int, major: int, lost: int, recorded_on: string}
 */
interface DormitoryRoomInventory
{
    /**
     * Barang aktif asrama, urut kamar lalu nama.
     *
     * @return list<ItemRow>
     */
    public function activeItems(string $tenantId, string $dormitoryId): array;

    /**
     * Sama dengan `activeItems`, tetapi mengunci baris asrama sampai transaksi selesai. Wajib dipanggil di dalam transaksi.
     *
     * @return list<ItemRow>
     *
     * @throws DormitoryInventoryUnavailable asrama tidak ada atau sudah disatukan
     */
    public function lockActiveItems(string $tenantId, string $dormitoryId): array;

    /**
     * Tandai asrama disatukan: barang aktifnya keluar dari daftar DM-12 dengan alasan "Dipindah ke Sarpras: {kode}".
     * `$assetCodes` wajib memuat tepat semua barang aktif (id barang → kode aset Sarpras, dipisah koma).
     *
     * @param  array<string, string>  $assetCodes
     *
     * @throws DormitoryInventoryUnavailable daftar barang tidak cocok atau asrama sudah disatukan
     */
    public function markUnified(string $tenantId, string $dormitoryId, array $assetCodes, string $actorId): void;
}
