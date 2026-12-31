<?php

namespace Modules\Finance\Contracts;

/**
 * Kontrak publik Finance untuk modul usaha mitra (PRD-014 §3, §6): tarif dan tagihan jenis biaya khusus pesertanya.
 * Izin diperiksa pemanggil. Semua perubahan wajib dipanggil di dalam transaksi pemanggil.
 *
 * @phpstan-import-type InvoiceState from FeeAudience
 *
 * @phpstan-type Bill array{id: string, enrollment_id: string, period: string, due_date: string, amount: int, paid_amount: int, status: 'LUNAS'|'TERBUKA'|'BATAL'}
 */
interface AudienceFees
{
    /**
     * Tarif per bulan tiap tahun ajaran di lembaga ini: id tahun ajaran → rupiah.
     *
     * @return array<string, int>
     */
    public function tariffs(string $tenantId, string $audience, string $organizationId): array;

    /**
     * Simpan tarif satu lembaga × tahun ajaran, lalu kembalikan nominalnya. Jenis biayanya dibuat otomatis saat pertama
     * kali dipakai. Hanya memengaruhi tagihan yang terbit sesudahnya.
     *
     * @param  mixed  $amount  isian pengguna, mis. "130.000"
     *
     * @throws FeeRejected
     */
    public function setTariff(string $tenantId, string $audience, string $typeName, string $organizationId, string $academicYearId, mixed $amount, ?string $actorId): int;

    /**
     * Semua tagihan sasaran ini di satu lembaga (termasuk yang batal), untuk kartu dan laporan modul usaha.
     *
     * @param  string  $from  tanggal 1 bulan pertama
     * @param  string  $to  tanggal 1 bulan terakhir
     * @return list<Bill> urut bulan
     */
    public function bills(string $tenantId, string $audience, string $organizationId, string $from, string $to): array;

    /**
     * Id tagihan sasaran ini sampai bulan itu yang bukan lunas: `open` = belum lunas, `void` = batal.
     *
     * @param  list<string>|null  $organizationIds  null = semua lembaga
     * @param  string  $until  Y-m-d; bulan sesudahnya tidak ikut
     * @return array{open: list<string>, void: list<string>}
     */
    public function unsettled(string $tenantId, string $audience, ?array $organizationIds, string $until): array;

    /**
     * Tagihan yang belum batal milik pendaftaran ini, dikunci sampai transaksi selesai, urut bulan.
     *
     * @return list<InvoiceState>
     */
    public function lockOpen(string $tenantId, string $audience, string $enrollmentId): array;

    /**
     * Batalkan otomatis tagihan yang belum ada pembayarannya. Yang sudah dibayar (sebagian) atau bulannya sudah tutup
     * buku dilewati. Mengembalikan jumlah yang dibatalkan.
     *
     * @param  list<string>  $invoiceIds
     */
    public function voidUnpaid(string $tenantId, string $audience, string $enrollmentId, array $invoiceIds, string $reason): int;
}
