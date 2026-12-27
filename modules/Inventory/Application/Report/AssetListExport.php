<?php

namespace Modules\Inventory\Application\Report;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Unduhan daftar aset lengkap (.xlsx, PRD-013 §13.4, OD-IV-43) sesuai saringan halaman Aset.
 *
 * @phpstan-type ExportAsset array{code: string, name: string, category: string, brand_model: string|null, serial_number: string|null, specification: string|null, size?: string|null, material?: string|null, fund_source?: string|null, tracking: string, quantity: int, good: int, minor: int, major: int, loaned: int, in_repair: int, status: string, organization: string, location: string, pic: string|null, source: string, acquired_on: string, unit_value: int|null, document_number: string|null, expense?: string|null, accumulated?: int|null, book_value?: int|null}
 */
final class AssetListExport
{
    /** Batas baris sekali unduh (§13.4 [ASUMSI]). */
    public const MAX_ROWS = 20000;

    private const HEADINGS = [
        'Kode', 'Nama barang', 'Kategori', 'Merek/tipe', 'Nomor seri', 'Spesifikasi', 'Ukuran', 'Bahan', 'Dicatat', 'Jumlah', 'Baik', 'Rusak ringan',
        'Rusak berat', 'Dipinjam', 'Diperbaiki', 'Status', 'Lembaga pemilik', 'Lokasi', 'PIC ruangan', 'Sumber perolehan', 'Sumber dana',
        'Tanggal masuk', 'Nilai satuan (Rp)', 'Nilai perolehan (Rp)', 'Akumulasi penyusutan (Rp)', 'Nilai buku (Rp)', 'Nomor dokumen', 'Pengeluaran Keuangan',
    ];

    private const WIDTHS = [26, 32, 18, 20, 18, 30, 14, 14, 10, 8, 8, 12, 12, 10, 11, 16, 26, 40, 22, 18, 16, 13, 16, 18, 20, 16, 18, 36];

    public static function fileName(CarbonImmutable $today): string
    {
        return 'daftar-aset-'.$today->toDateString().'.xlsx';
    }

    /**
     * @param  iterable<ExportAsset>  $rows
     */
    public function write(string $path, iterable $rows): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Aset');
            $sheet->setSheetView(new SheetView(freezeRow: 2));

            foreach (self::WIDTHS as $index => $width) {
                $sheet->setColumnWidth($width, $index + 1);
            }

            $writer->addRow(Row::fromValuesWithStyle(self::HEADINGS, (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7')));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues([
                    $row['code'],
                    $row['name'],
                    $row['category'],
                    $row['brand_model'] ?? '',
                    $row['serial_number'] ?? '',
                    $row['specification'] ?? '',
                    $row['size'] ?? '',
                    $row['material'] ?? '',
                    $row['tracking'],
                    $row['quantity'],
                    $row['good'],
                    $row['minor'],
                    $row['major'],
                    $row['loaned'],
                    $row['in_repair'],
                    $row['status'],
                    $row['organization'],
                    $row['location'],
                    $row['pic'] ?? '',
                    $row['source'],
                    $row['fund_source'] ?? '',
                    CarbonImmutable::parse($row['acquired_on'])->format('d/m/Y'),
                    $row['unit_value'] ?? '',
                    $row['unit_value'] === null ? '' : $row['unit_value'] * $row['quantity'],
                    $row['accumulated'] ?? '',
                    $row['book_value'] ?? '',
                    $row['document_number'] ?? '',
                    $row['expense'] ?? '',
                ]));
            }
        } finally {
            $writer->close();
        }
    }
}
