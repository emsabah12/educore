<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik Pembukuan untuk modul Mitra (PRD-015 §7.2, MT-4): saldo akun Utang mitra di neraca, untuk dicocokkan
 * dengan daftar utang per mitra. Izin diperiksa pemanggil.
 */
interface PartnerPayables
{
    /** Pembukuan yayasan ini belum dimulai. */
    public const NOT_STARTED = 'BELUM_MULAI';

    /** Jurnalnya masih disusun, jadi angkanya belum bisa dibandingkan. */
    public const PENDING = 'MENYUSUN';

    public const READY = 'SIAP';

    /**
     * Saldo Utang mitra per lembaga sampai $asOf (termasuk). Positif = pesantren berutang. Lembaga tanpa saldo tidak ikut.
     *
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @param  string  $asOf  Y-m-d
     * @return array{state: self::NOT_STARTED|self::PENDING|self::READY, balances: array<string, int>}
     */
    public function balances(string $tenantId, ?array $organizationIds, string $asOf): array;
}
