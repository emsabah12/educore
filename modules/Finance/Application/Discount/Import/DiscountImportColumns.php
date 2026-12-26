<?php

namespace Modules\Finance\Application\Discount\Import;

use Modules\Finance\Application\Discount\ManageDiscounts;

/**
 * Kolom file impor potongan (PRD-003 §27.3, FN-12). Judul kolom dibandingkan setelah dirapikan (huruf kecil,
 * spasi/tanda hubung → "_", tanda * dibuang) oleh SpreadsheetReader Core.
 */
final class DiscountImportColumns
{
    public const STUDENT = 'nis_atau_nisn';

    public const FEE_TYPE = 'kode_jenis_biaya';

    public const KIND = 'jenis';

    public const VALUE = 'besar';

    public const STARTS = 'mulai_berlaku';

    public const REASON = 'alasan';

    /**
     * `kind`: text = kolom berformat Teks di template, number = angka.
     *
     * @return list<array{key: string, label: string, required: bool, kind: 'text'|'number', hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::STUDENT, 'label' => 'NIS atau NISN', 'required' => true, 'kind' => 'text', 'hint' => 'Nomor induk atau NISN siswa yang masih aktif di lembaga ini. Ketik sebagai teks.'],
            ['key' => self::FEE_TYPE, 'label' => 'Kode jenis biaya', 'required' => true, 'kind' => 'text', 'hint' => 'Kode jenis biaya aktif, mis. SYAH (daftar di lembar Petunjuk).'],
            ['key' => self::KIND, 'label' => 'Jenis', 'required' => true, 'kind' => 'text', 'hint' => 'PERSEN atau NOMINAL.'],
            ['key' => self::VALUE, 'label' => 'Besar', 'required' => true, 'kind' => 'number', 'hint' => 'PERSEN: angka bulat 1–100. NOMINAL: rupiah bulat per tagihan, Rp 1 – 100.000.000.'],
            ['key' => self::STARTS, 'label' => 'Mulai berlaku', 'required' => false, 'kind' => 'text', 'hint' => 'Hanya jenis biaya bulanan: bulan dalam tahun ajaran ini, mis. 2027-01 atau 01/2027. Kosong = seluruh tahun. Jenis sekali bayar wajib dikosongkan.'],
            ['key' => self::REASON, 'label' => 'Alasan', 'required' => true, 'kind' => 'text', 'hint' => 'Maks. '.ManageDiscounts::REASON_MAX_LENGTH.' karakter, mis. "Yatim", "Anak guru".'],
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
