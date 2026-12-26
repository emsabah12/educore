<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik tautan pengeluaran untuk modul lain (PRD-013 IV-13 §17.1, PRD-004 §14). Dipakai Sarpras untuk
 * menautkan penerimaan barang Pembelian ke pengeluaran yang sudah direalisasi (OD-IV-57 s.d. OD-IV-60).
 *
 * Data yang dikembalikan sengaja ringkas (tanpa lampiran, bukti, pengaju, catatan persetujuan) karena pemakainya
 * belum tentu punya izin Keuangan (§17.3).
 *
 * @phpstan-type ExpenseRow array{id: string, organization_id: string|null, cash: string, category: string, description: string, realized_on: string, amount: int, linked: int, remaining: int}
 */
interface ExpenseLinks
{
    public const SOURCE_SARPRAS = 'SARPRAS';

    /**
     * Pengeluaran Direalisasi di kas lembaga `$organizationId` (bila punya kas) dan kas Yayasan, terbaru dulu.
     *
     * @return list<ExpenseRow>
     */
    public function candidates(string $tenantId, string $organizationId, ?string $search, int $limit = 30): array;

    /**
     * Ringkasan satu pengeluaran (status apa pun yang pernah direalisasi); null bila tidak ada di yayasan itu atau
     * belum/tidak lagi direalisasi.
     *
     * @return ExpenseRow|null
     */
    public function find(string $tenantId, string $expenseId): ?array;

    /**
     * Tautkan rujukan ke pengeluaran. Wajib di dalam transaksi pemanggil; baris pengeluaran dikunci sehingga jumlah
     * nilai bertaut tidak pernah melebihi realisasi. Rujukan yang sama sebelumnya (ke pengeluaran mana pun) diganti.
     *
     * @throws ExpenseLinkUnavailable
     */
    public function link(string $tenantId, string $expenseId, string $organizationId, string $source, string $referenceId, string $label, string $url, int $value, ?string $actorId): void;

    /** Lepas rujukan (tanpa galat bila tidak ada). */
    public function unlink(string $tenantId, string $source, string $referenceId): void;
}
