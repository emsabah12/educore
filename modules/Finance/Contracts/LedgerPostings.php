<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik Pembukuan untuk modul lain (PRD-013 IV-14 §18.1, PRD-007 §11). Dipakai Sarpras untuk penyusutan aset:
 * pilihan akun (pengaturan kategori), akun bawaan, tahun buku, dan (IV-14b) kirim/batalkan jurnal sumber `ASET`.
 *
 * @phpstan-type AccountOption array{id: string, code: string, name: string, contra: bool}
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
}
