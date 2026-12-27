<?php

namespace Modules\Inventory\Application\Import;

/**
 * Kolom file impor stok awal barang habis pakai (PRD-013 §20.3). Judul kolom dibandingkan setelah dirapikan (huruf
 * kecil, spasi/tanda hubung → "_", tanda * dibuang).
 */
final class SupplyImportColumns
{
    public const WAREHOUSE = 'gudang';

    public const NAME = 'nama_barang';

    public const CATEGORY = 'kategori';

    public const UNIT = 'satuan';

    public const QUANTITY = 'jumlah';

    public const UNIT_PRICE = 'harga_satuan';

    /**
     * `text` = kolom berformat Teks di template (selain itu angka).
     *
     * @return list<array{key: string, label: string, required: bool, text: bool, hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::WAREHOUSE, 'label' => 'Gudang', 'required' => true, 'text' => true, 'hint' => 'Jalur kode ruangan berjenis Gudang, mis. GA/L1/GDG (lihat lembar Petunjuk).'],
            ['key' => self::NAME, 'label' => 'Nama barang', 'required' => true, 'text' => true, 'hint' => 'Nama di katalog. Barang yang belum ada dibuat otomatis (isi kategori & satuan).'],
            ['key' => self::CATEGORY, 'label' => 'Kategori', 'required' => false, 'text' => true, 'hint' => 'Kode kategori Habis pakai. Wajib bila barang belum ada di katalog.'],
            ['key' => self::UNIT, 'label' => 'Satuan', 'required' => false, 'text' => true, 'hint' => 'Mis. rim, pcs, box. Wajib bila barang belum ada; bila barang sudah ada harus sama dengan katalog.'],
            ['key' => self::QUANTITY, 'label' => 'Jumlah', 'required' => true, 'text' => false, 'hint' => 'Bilangan bulat 1–1.000.000.'],
            ['key' => self::UNIT_PRICE, 'label' => 'Harga satuan', 'required' => false, 'text' => false, 'hint' => 'Opsional, Rupiah tanpa titik/koma desimal (catatan saja).'],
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
