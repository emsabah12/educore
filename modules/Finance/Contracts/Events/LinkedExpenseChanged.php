<?php

namespace Modules\Finance\Contracts\Events;

/**
 * Kejadian publik Finance (PRD-004 §17, PRD-015 §7): status pengajuan pengeluaran milik modul lain berubah. Dikirim
 * SINKRON di dalam transaksi yang mengubahnya; bila pendengar gagal, perubahannya ikut dibatalkan.
 */
final readonly class LinkedExpenseChanged
{
    /** Disetujui penuh dan belum dibayar; juga dikirim saat realisasinya dibatalkan. */
    public const APPROVED = 'DISETUJUI';

    /** Uang sudah keluar; `$date` = tanggal keluar. */
    public const PAID = 'DIBAYAR';

    /** Ditolak penyetuju atau dibatalkan; `$note` = alasannya bila ada. */
    public const CLOSED = 'DITUTUP';

    public function __construct(
        public string $tenantId,
        public string $source,
        public string $sourceId,
        public string $status,
        public ?string $date = null,
        public ?string $note = null,
    ) {}
}
