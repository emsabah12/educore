<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak publik Mitra untuk modul usaha (Laundry PRD-014, nanti Kantin): mitra mana yang boleh dipilih di sebuah
 * lembaga. Tanpa data kontak dan rekening.
 */
interface PartnerUnits
{
    /** Jenis usaha laundry (sama dengan BusinessKind::Laundry). */
    public const LAUNDRY = 'LAUNDRY';

    /**
     * Mitra aktif dengan tempat usaha aktif jenis ini di lembaga itu, urut nama.
     *
     * @return list<array{id: string, name: string}>
     */
    public function selectable(string $tenantId, string $organizationId, string $kind): array;

    /**
     * Pastikan mitra masih bisa dipilih dan tahan statusnya sampai transaksi pemanggil selesai, supaya tidak
     * dinonaktifkan di sela-sela penyimpanan. Wajib dipanggil di dalam transaksi.
     */
    public function lockSelectable(string $tenantId, string $organizationId, string $kind, string $partnerId): bool;

    /**
     * Lembaga yang punya tempat usaha jenis ini, termasuk yang sudah nonaktif (riwayatnya tetap perlu dibuka).
     *
     * @return list<string>
     */
    public function organizationIds(string $tenantId, string $kind): array;

    /**
     * Nama mitra, termasuk yang nonaktif; id lain diabaikan.
     *
     * @param  list<string>  $partnerIds
     * @return array<string, string>
     */
    public function names(string $tenantId, array $partnerIds): array;
}
