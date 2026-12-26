<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik Pembukuan untuk modul lain (PRD-013 IV-14 §18.1, PRD-007 §11). Dipakai Sarpras untuk penyusutan aset:
 * pilihan akun (pengaturan kategori), akun bawaan, tahun buku, dan (IV-14b) kirim/batalkan jurnal sumber `ASET`.
 *
 * @phpstan-type AccountOption array{id: string, code: string, name: string, contra: bool}
 * @phpstan-type PostingLine array{account_id: string, organization_id: string|null, debit: int, credit: int}
 */
interface LedgerPostings
{
    public const SOURCE_ASSET = 'ASET';

    /** Kode akun bawaan penyusutan (COA PRD-007 §3.2). */
    public const DEFAULT_EQUIPMENT = '1-2200';

    public const DEFAULT_LAND_BUILDING = '1-2100';

    public const DEFAULT_ACCUMULATED = '1-2900';

    public const DEFAULT_DEPRECIATION_EXPENSE = '5-1700';

    public const DEFAULT_DISPOSAL_LOSS = '5-1800';

    /** Izin memproses jurnal dari modul lain (pemegang buku tingkat Yayasan, PRD-007 §8). */
    public const PERMISSION_MANAGE = 'finance.ledger.manage';

    /**
     * Akun posting aktif bukan kas/bank, golongan `ASET` atau `BEBAN`, urut kode. Kosong bila COA belum dibuat.
     *
     * @param  'ASET'|'BEBAN'  $group
     * @return list<AccountOption>
     */
    public function accountOptions(string $tenantId, string $group): array;

    /**
     * Id akun posting aktif per kode (mis. akun bawaan); kode yang tidak ada tidak ikut.
     *
     * @param  list<string>  $codes
     * @return array<string, string> kode → id
     */
    public function accountIdsByCode(string $tenantId, array $codes): array;

    /** Bulan awal tahun buku (1–12; bawaan 1 bila pembukuan belum diatur). */
    public function fiscalStartMonth(string $tenantId): int;

    /**
     * Keadaan pembukuan: aktif (tanggal mulai terisi), tanggal mulai, dan terkunci sampai.
     *
     * @return array{active: bool, start_date: string|null, locked_through: string|null}
     */
    public function status(string $tenantId): array;

    /**
     * Lembaga dimensi buku (PRD-007 §3.1): id bila node LEMBAGA aktif, selain itu null (Yayasan).
     */
    public function ledgerOrganization(string $tenantId, string $organizationId): ?string;

    /**
     * Kirim satu jurnal sumber `ASET` (wajib di dalam transaksi pemanggil). `$sourceId` unik per jurnal.
     * Finance memeriksa: pembukuan aktif, tanggal ≥ tanggal mulai & di luar periode terkunci, akun posting aktif,
     * lembaga sah, baris debit ATAU kredit > 0, total seimbang. Mengembalikan id jurnal.
     *
     * @param  list<PostingLine>  $lines
     *
     * @throws LedgerPostingRejected
     */
    public function post(string $tenantId, string $sourceId, string $date, string $description, array $lines, ?string $actorId): string;

    /**
     * Batalkan jurnal sumber `ASET` (alasan disimpan). Ditolak bila periode terkunci.
     *
     * @throws LedgerPostingRejected
     */
    public function void(string $tenantId, string $journalId, string $reason): void;

    /**
     * Saldo (debit − kredit) jurnal SAH s.d. tanggal, per akun × lembaga dimensi.
     *
     * @param  list<string>  $accountIds
     * @return list<array{account_id: string, organization_id: string|null, balance: int}>
     */
    public function balances(string $tenantId, array $accountIds, string $through): array;
}
