<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak yang DIISI modul usaha mitra (PRD-014 §3): siapa yang ditagih untuk sebuah jenis biaya khusus peserta, dan
 * berapa bagian mitranya. Finance memakainya saat membuat tagihan bulanan tanpa mengenal modul usahanya.
 *
 * @phpstan-type InvoiceState array{id: string, organization_id: string, enrollment_id: string, period: string, description: string, paid_amount: int, paid: bool, paid_on: string|null}
 */
interface FeeAudience
{
    /** Sebutan pesertanya, mis. "peserta laundry". */
    public function label(): string;

    /** Alamat halaman pengelola tarif di modul usaha. */
    public function tariffUrl(): string;

    /**
     * Dari pendaftaran ini, mana yang menjadi peserta minimal satu hari di rentang tanggal itu.
     *
     * @param  list<string>  $enrollmentIds
     * @return list<string>
     */
    public function participantsDuring(string $tenantId, string $organizationId, array $enrollmentIds, string $from, string $to): array;

    /**
     * Hak mitra dari satu tagihan bertarif $baseAmount (tarif − fee pesantren).
     *
     * @throws FeeRejected fee belum diatur atau melebihi tarif
     */
    public function partnerAmount(string $tenantId, string $organizationId, string $academicYearId, int $baseAmount): int;

    /**
     * Tagihan sudah tersimpan. Berjalan di transaksi yang sama, supaya modul usaha merekam mitranya bersamaan.
     *
     * @param  list<array{id: string, enrollment_id: string, period: string, base_amount: int, partner_amount: int}>  $invoices
     */
    public function issued(string $tenantId, string $organizationId, array $invoices): void;

    /**
     * Keadaan bayar tagihan berubah: lunas, terbuka lagi (kuitansi batal), atau dibatalkan. Berjalan di transaksi yang
     * sama; penolakan membatalkan perubahannya. `paid_on` = tanggal kuitansi terakhir, null bila belum lunas.
     *
     * @param  list<InvoiceState>  $invoices
     *
     * @throws FeeRejected
     */
    public function paymentChanged(string $tenantId, array $invoices): void;
}
