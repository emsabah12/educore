<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak publik Mitra: mitra milik orang yang sedang login (PRD-015 §6). Modul usaha WAJIB mengambil id mitra dari
 * sini, tidak pernah dari alamat atau isian browser.
 */
interface CurrentPartner
{
    /**
     * Null bila orang ini tidak punya tautan aktif di mitra yang aktif (→ 404 di pemanggil).
     *
     * @return array{id: string, name: string, is_manager: bool}|null
     */
    public function of(string $tenantId, string $membershipId): ?array;
}
