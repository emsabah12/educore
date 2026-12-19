<?php

namespace Modules\Finance\Application\Invoice\Import;

use Modules\Finance\Application\Invoice\ManageOpeningInvoices;

/**
 * Kolom file impor tunggakan awal (PRD-003 §23, FN-9b). Judul kolom dibandingkan setelah dirapikan (huruf kecil,
 * spasi/tanda hubung → "_", tanda * dibuang) oleh SpreadsheetReader Core.
 */
final class OpeningImportColumns
{
    public const STUDENT = 'nis_atau_nisn';

    public const FEE_TYPE = 'kode_jenis_biaya';

    public const DESCRIPTION = 'keterangan';

    public const AMOUNT = 'nominal';

    public const BILLED_ON = 'tanggal_tagihan';

    public const DUE_DATE = 'jatuh_tempo';

    /**
     * `kind`: text = kolom berformat Teks di template, date = tanggal, number = angka.
     *
     * @return list<array{key: string, label: string, required: bool, kind: 'text'|'date'|'number', hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::STUDENT, 'label' => 'NIS atau NISN', 'required' => true, 'kind' => 'text', 'hint' => 'Nomor induk atau NISN siswa lembaga ini (yang sudah keluar juga boleh). Ketik sebagai teks.'],
            ['key' => self::FEE_TYPE, 'label' => 'Kode jenis biaya', 'required' => true, 'kind' => 'text', 'hint' => 'Mis. SPP (daftar di lembar Petunjuk; jenis yang sudah nonaktif juga boleh).'],
            ['key' => self::DESCRIPTION, 'label' => 'Keterangan', 'required' => true, 'kind' => 'text', 'hint' => 'Maks. '.ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH.' karakter, mis. "SPP Jan–Jun 2026 (sebelum EduCore)". Terlihat juga oleh orang tua/wali.'],
            ['key' => self::AMOUNT, 'label' => 'Nominal', 'required' => true, 'kind' => 'number', 'hint' => 'Rupiah bulat Rp 1 – 100.000.000, mis. 600000.'],
            ['key' => self::BILLED_ON, 'label' => 'Tanggal tagihan', 'required' => true, 'kind' => 'date', 'hint' => 'YYYY-MM-DD atau DD/MM/YYYY. Tidak di masa depan, paling lama '.ManageOpeningInvoices::MAX_YEARS_BACK.' tahun lalu. Sebelum tanggal mulai pembukuan = saldo awal piutang.'],
            ['key' => self::DUE_DATE, 'label' => 'Jatuh tempo', 'required' => false, 'kind' => 'date', 'hint' => 'Opsional. Kosong = sama dengan tanggal tagihan (langsung terhitung tunggakan).'],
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
