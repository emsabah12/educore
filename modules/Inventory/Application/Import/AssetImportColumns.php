<?php

namespace Modules\Inventory\Application\Import;

/**
 * Kolom file impor aset lama (PRD-013 §6.6, OD-IV-16). Judul kolom dibandingkan setelah dirapikan (huruf kecil,
 * spasi/tanda hubung → "_", tanda * dibuang).
 */
final class AssetImportColumns
{
    public const CATEGORY = 'kategori';

    public const NAME = 'nama';

    public const BRAND = 'merek_tipe';

    public const SERIAL = 'nomor_seri';

    public const SPECIFICATION = 'spesifikasi';

    public const SIZE = 'ukuran';

    public const MATERIAL = 'bahan';

    public const TRACKING = 'dicatat';

    public const QUANTITY = 'jumlah';

    public const GOOD = 'jumlah_baik';

    public const MINOR = 'jumlah_rusak_ringan';

    public const MAJOR = 'jumlah_rusak_berat';

    public const LOCATION = 'lokasi';

    public const DATE = 'tanggal_masuk';

    public const SOURCE = 'sumber';

    public const FUND_SOURCE = 'sumber_dana';

    public const VALUE = 'nilai_satuan';

    public const DOCUMENT = 'nomor_dokumen';

    public const NOTE = 'catatan';

    /**
     * `text` = kolom berformat Teks di template (selain itu angka/tanggal).
     *
     * @return list<array{key: string, label: string, required: bool, text: bool, hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::CATEGORY, 'label' => 'Kategori', 'required' => true, 'text' => true, 'hint' => 'Kode kategori aset tetap, mis. KOM (daftar di lembar Petunjuk).'],
            ['key' => self::NAME, 'label' => 'Nama barang', 'required' => true, 'text' => true, 'hint' => 'Maks. 150 karakter.'],
            ['key' => self::BRAND, 'label' => 'Merek/tipe', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 100 karakter.'],
            ['key' => self::SERIAL, 'label' => 'Nomor seri', 'required' => false, 'text' => true, 'hint' => 'Hanya untuk Unit dengan jumlah 1. Ketik sebagai teks.'],
            ['key' => self::SPECIFICATION, 'label' => 'Spesifikasi', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 1.000 karakter.'],
            ['key' => self::SIZE, 'label' => 'Ukuran', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 50 karakter, mis. 14" atau 120×60 cm.'],
            ['key' => self::MATERIAL, 'label' => 'Bahan', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 50 karakter, mis. Kayu, Besi.'],
            ['key' => self::TRACKING, 'label' => 'Dicatat', 'required' => true, 'text' => true, 'hint' => 'Unit (tiap buah dapat kode & label sendiri) atau Kolektif (satu kode untuk banyak buah sejenis).'],
            ['key' => self::QUANTITY, 'label' => 'Jumlah', 'required' => true, 'text' => false, 'hint' => 'Unit: jumlah N membuat N barang (maks. 200 per baris). Kolektif: minimal 2.'],
            ['key' => self::GOOD, 'label' => 'Jumlah baik', 'required' => false, 'text' => false, 'hint' => 'Tiga kolom kondisi kosong semua = semuanya Baik. Bila diisi, totalnya harus sama dengan jumlah.'],
            ['key' => self::MINOR, 'label' => 'Jumlah rusak ringan', 'required' => false, 'text' => false, 'hint' => 'Lihat jumlah_baik.'],
            ['key' => self::MAJOR, 'label' => 'Jumlah rusak berat', 'required' => false, 'text' => false, 'hint' => 'Lihat jumlah_baik.'],
            ['key' => self::LOCATION, 'label' => 'Lokasi', 'required' => true, 'text' => true, 'hint' => 'Jalur kode ruangan, mis. GA/L2/8A (daftar di lembar Petunjuk).'],
            ['key' => self::DATE, 'label' => 'Tanggal masuk', 'required' => false, 'text' => false, 'hint' => 'YYYY-MM-DD. Kosong = hari ini. Boleh bertahun-tahun lalu, tidak boleh di masa depan.'],
            ['key' => self::SOURCE, 'label' => 'Sumber', 'required' => false, 'text' => true, 'hint' => 'Pembelian, Hibah, Wakaf, Sewa/pinjam, atau Inventarisasi awal. Kosong = Inventarisasi awal.'],
            ['key' => self::FUND_SOURCE, 'label' => 'Sumber dana', 'required' => false, 'text' => true, 'hint' => 'Opsional. Kode atau nama sumber dana aktif (daftar di lembar Petunjuk), mis. BOS.'],
            ['key' => self::VALUE, 'label' => 'Nilai satuan', 'required' => false, 'text' => false, 'hint' => 'Rupiah per buah, angka bulat. Kosong = tidak diketahui.'],
            ['key' => self::DOCUMENT, 'label' => 'Nomor dokumen', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 60 karakter (nota, BA hibah, dsb.).'],
            ['key' => self::NOTE, 'label' => 'Catatan', 'required' => false, 'text' => true, 'hint' => 'Opsional, maks. 300 karakter. Tampil di riwayat barang.'],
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
