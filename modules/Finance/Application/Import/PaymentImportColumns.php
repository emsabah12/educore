<?php

namespace Modules\Finance\Application\Import;

/**
 * Kolom file impor pembayaran (PRD-003 §22.1, FN-8a). Judul kolom dibandingkan setelah dirapikan (huruf kecil,
 * spasi/tanda hubung → "_", tanda * dibuang) oleh SpreadsheetReader Core.
 */
final class PaymentImportColumns
{
    public const STUDENT = 'nis_atau_nisn';

    public const DATE = 'tanggal_bayar';

    public const AMOUNT = 'jumlah';

    public const METHOD = 'cara_bayar';

    public const FEE_TYPE = 'kode_jenis_biaya';

    public const MONTH = 'bulan';

    public const REFERENCE = 'no_referensi';

    public const NOTE = 'catatan';

    /**
     * `text` = kolom berformat Teks di template (selain itu angka/tanggal).
     *
     * @return list<array{key: string, label: string, required: bool, text: bool, hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::STUDENT, 'label' => 'NIS atau NISN', 'required' => true, 'text' => true, 'hint' => 'Nomor induk atau NISN siswa lembaga ini (yang sudah keluar juga boleh). Ketik sebagai teks.'],
            ['key' => self::DATE, 'label' => 'Tanggal bayar', 'required' => true, 'text' => false, 'hint' => 'YYYY-MM-DD atau DD/MM/YYYY. Tidak di masa depan, paling lama 1 tahun lalu.'],
            ['key' => self::AMOUNT, 'label' => 'Jumlah', 'required' => true, 'text' => false, 'hint' => 'Rupiah bulat, mis. 150000. Tidak boleh melebihi sisa tagihan (kelebihan bayar ditolak).'],
            ['key' => self::METHOD, 'label' => 'Cara bayar', 'required' => true, 'text' => true, 'hint' => 'TUNAI atau TRANSFER.'],
            ['key' => self::FEE_TYPE, 'label' => 'Kode jenis biaya', 'required' => false, 'text' => true, 'hint' => 'Opsional, mis. SPP (daftar di lembar Petunjuk). Kosong = dibayarkan ke tagihan jatuh tempo terlama.'],
            ['key' => self::MONTH, 'label' => 'Bulan', 'required' => false, 'text' => true, 'hint' => 'Opsional, hanya bersama kode jenis biaya bulanan: YYYY-MM atau "Agustus 2026".'],
            ['key' => self::REFERENCE, 'label' => 'Nomor referensi', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 60 karakter: nomor referensi transfer atau nomor kuitansi lama. Mencegah pembayaran yang sama diimpor dua kali.'],
            ['key' => self::NOTE, 'label' => 'Catatan', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 200 karakter. Tampil di kuitansi.'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    /**
     * @return list<string>
     */
    public static function requiredKeys(): array
    {
        return array_column(array_filter(self::all(), fn (array $column): bool => $column['required']), 'key');
    }
}
