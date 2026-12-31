<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak yang DIISI modul usaha (PRD-015 §7.2, MT-4): bagian mitra dari tagihan yang sudah menjadi utang di pembukuan,
 * lunas maupun belum. Dipakai untuk saldo dan daftar utang.
 */
interface PartnerBillings
{
    /**
     * Jumlah bagian mitra dari tagihan sah yang bulannya sudah tiba, per mitra dan lembaga.
     *
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @param  string|null  $partnerId  null = semua mitra
     * @param  string  $asOf  Y-m-d; tagihan bulan sesudahnya tidak dihitung, karena belum masuk neraca (PRD-007 OD-PB-03)
     * @return list<array{partner_id: string, organization_id: string, issued: int, unpaid: int}> `unpaid` = bagian `issued` yang belum lunas
     */
    public function totals(string $tenantId, ?array $organizationIds, ?string $partnerId, string $asOf): array;
}
