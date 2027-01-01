<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik pengajuan pengeluaran dari modul lain (PRD-004 §17). Persetujuan, realisasi, dan pembatalan realisasi
 * tetap lewat halaman Pengeluaran; perubahannya dikabarkan lewat event LinkedExpenseChanged. Izin diperiksa pemanggil;
 * submit & withdraw wajib dipanggil di dalam transaksi pemanggil.
 */
interface LinkedExpenses
{
    /** Hak mitra (PRD-015 §7): jurnal realisasinya mendebit Utang mitra. */
    public const SOURCE_PARTNER = 'MITRA';

    public const METHOD_CASH = 'TUNAI';

    public const METHOD_TRANSFER = 'TRANSFER';

    /**
     * Ajukan pengeluaran di kas lembaga itu. Mengembalikan id pengajuan.
     *
     * @param  string  $label  tautan di kartu pengeluaran, mis. "Settlement SET-202701-000001"
     *
     * @throws ExpenseRejected
     */
    public function submit(string $tenantId, string $organizationId, string $source, string $sourceId, string $label, string $url, string $description, int $amount, ?string $actorId): string;

    /**
     * Tarik pengajuan yang belum dibayar (menunggu maupun sudah disetujui).
     *
     * @throws ExpenseRejected sudah dibayar atau sudah ditutup
     */
    public function withdraw(string $tenantId, string $source, string $sourceId, string $reason): void;

    /**
     * Pembayarannya, atau null bila belum dibayar.
     *
     * @return array{method: string, paid_by: string|null, has_proof: bool}|null
     */
    public function payment(string $tenantId, string $source, string $sourceId): ?array;

    /**
     * File bukti pembayarannya (path absolut di disk privat), atau null. Izin diperiksa pemanggil.
     *
     * @return array{path: string, name: string}|null
     */
    public function proof(string $tenantId, string $source, string $sourceId): ?array;
}
