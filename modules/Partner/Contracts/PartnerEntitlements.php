<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak publik hak mitra (PRD-015 §3, §7). Modul usaha melaporkan hak dari uang yang sudah diterima pesantren; satu
 * sumber (mis. satu tagihan) = satu hak. Semua method wajib dipanggil di dalam transaksi pemanggil.
 *
 * Hak yang sudah masuk settlement aktif tidak bisa diubah: nomor settlementnya dikembalikan dan tidak ada yang berubah.
 */
interface PartnerEntitlements
{
    /**
     * Catat atau perbarui hak satu sumber.
     *
     * @param  string  $kind  jenis usaha, mis. PartnerUnits::LAUNDRY
     * @param  string  $availableOn  Y-m-d; baru boleh dibayarkan sejak tanggal ini
     * @return string|null nomor settlement yang menahannya; null = tersimpan
     */
    public function record(string $tenantId, string $partnerId, string $organizationId, string $kind, string $sourceId, string $description, int $gross, int $fee, string $availableOn): ?string;

    /**
     * Tarik hak satu sumber (tanpa galat bila memang tidak ada).
     *
     * @return string|null nomor settlement yang menahannya; null = ditarik
     */
    public function withdraw(string $tenantId, string $kind, string $sourceId): ?string;

    /** Haknya ada, belum masuk penarikan mana pun. */
    public const PAYOUT_READY = 'BELUM';

    /** Ada di penarikan yang uangnya belum keluar. */
    public const PAYOUT_IN_PROCESS = 'DIPROSES';

    public const PAYOUT_PAID = 'DITARIK';

    /**
     * Keadaan penarikan tiap sumber (PRD-015 §7.2 MT-5), tanpa nominal. Sumber tanpa hak, atau yang haknya ditarik,
     * tidak ada di hasilnya.
     *
     * @param  list<string>  $sourceIds
     * @return array<string, array{status: string, paid_on: string|null}>
     */
    public function payouts(string $tenantId, string $kind, array $sourceIds): array;
}
