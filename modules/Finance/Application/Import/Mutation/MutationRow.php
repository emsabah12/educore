<?php

namespace Modules\Finance\Application\Import\Mutation;

/**
 * Satu baris uang masuk dari file mutasi (PRD-003 §22.2, FN-8b), sudah dibaca tetapi belum dicocokkan ke siswa.
 */
final class MutationRow
{
    /**
     * @param  string  $key  kunci baris yang unik di file (nomor referensi; diberi akhiran bila dobel), dipakai untuk pilihan bendahara
     * @param  string  $reference  nomor referensi transaksi (BJB: kata pertama narasi; Sitrendi: NO.BUKTI)
     * @param  string|null  $date  tanggal bayar Y-m-d, null bila tidak terbaca
     * @param  string|null  $payer  nama pengirim (BJB) / pembayar (Sitrendi), sudah dirapikan
     * @param  string|null  $studentName  nama santri dari deskripsi Sitrendi, sudah dirapikan
     * @param  string|null  $virtualAccount  nomor VA tujuan BJB
     * @param  string|null  $account  nomor rekening Sitrendi (baris setoran)
     * @param  string|null  $nonStudent  alasan baris otomatis dianggap bukan pembayaran siswa (setor tunai, RTGS, bunga, …)
     */
    public function __construct(
        public readonly string $key,
        public readonly int $line,
        public readonly string $reference,
        public readonly ?string $date,
        public readonly int $amount,
        public readonly string $description,
        public readonly ?string $payer,
        public readonly ?string $studentName,
        public readonly ?string $virtualAccount,
        public readonly ?string $account,
        public readonly ?string $nonStudent,
    ) {}
}
