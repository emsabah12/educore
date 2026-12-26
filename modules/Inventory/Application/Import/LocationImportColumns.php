<?php

namespace Modules\Inventory\Application\Import;

/**
 * Kolom file impor lokasi & PIC ruangan (PRD-013 §19.3, OD-IV-65: satu baris = satu ruangan). Judul kolom dibandingkan
 * setelah dirapikan (huruf kecil, spasi/tanda hubung → "_", tanda * dibuang).
 */
final class LocationImportColumns
{
    public const BUILDING_CODE = 'kode_gedung';

    public const BUILDING_NAME = 'nama_gedung';

    public const FLOOR_CODE = 'kode_lantai';

    public const FLOOR_NAME = 'nama_lantai';

    public const ROOM_CODE = 'kode_ruangan';

    public const ROOM_NAME = 'nama_ruangan';

    public const ROOM_TYPE = 'jenis_ruang';

    public const PIC = 'pic';

    public const PIC_START = 'pic_mulai';

    /**
     * `text` = kolom berformat Teks di template (selain itu tanggal).
     *
     * @return list<array{key: string, label: string, required: bool, text: bool, hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::BUILDING_CODE, 'label' => 'Kode gedung', 'required' => true, 'text' => true, 'hint' => 'Huruf, angka, dan "-", maks. 30. Spasi diubah menjadi "-".'],
            ['key' => self::BUILDING_NAME, 'label' => 'Nama gedung', 'required' => false, 'text' => true, 'hint' => 'Wajib bila gedung belum ada (cukup di baris pertama gedung itu). Gedung yang sudah ada tidak diubah.'],
            ['key' => self::FLOOR_CODE, 'label' => 'Kode lantai', 'required' => false, 'text' => true, 'hint' => 'Kosong = ruangan langsung di bawah gedung (mis. masjid, aula).'],
            ['key' => self::FLOOR_NAME, 'label' => 'Nama lantai', 'required' => false, 'text' => true, 'hint' => 'Wajib bila lantai belum ada (cukup di baris pertama lantai itu).'],
            ['key' => self::ROOM_CODE, 'label' => 'Kode ruangan', 'required' => true, 'text' => true, 'hint' => 'Unik di lantai/gedung yang sama.'],
            ['key' => self::ROOM_NAME, 'label' => 'Nama ruangan', 'required' => false, 'text' => true, 'hint' => 'Wajib bila ruangan belum ada.'],
            ['key' => self::ROOM_TYPE, 'label' => 'Jenis ruang', 'required' => false, 'text' => true, 'hint' => 'Wajib bila ruangan belum ada: Kelas, Kantor, Lab, Bengkel, Perpustakaan, Gudang, Kamar, Aula, Ibadah, atau Lainnya.'],
            ['key' => self::PIC, 'label' => 'PIC', 'required' => false, 'text' => true, 'hint' => 'Nomor induk pegawai atau nama lengkap pegawai aktif. Kosong = PIC tidak diubah.'],
            ['key' => self::PIC_START, 'label' => 'PIC mulai', 'required' => false, 'text' => false, 'hint' => 'YYYY-MM-DD. Kosong = hari ini. Tidak boleh di masa depan, paling jauh 1 tahun lalu.'],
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
