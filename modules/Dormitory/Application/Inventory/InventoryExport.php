<?php

namespace Modules\Dormitory\Application\Inventory;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Unduhan inventaris kamar (.xlsx, PRD-010 DM-12): semua barang aktif dalam cakupan/saringan.
 *
 * @phpstan-import-type ExportRow from InventoryDirectory
 */
final class InventoryExport
{
    public static function fileName(CarbonImmutable $today): string
    {
        return 'inventaris-asrama-'.$today->toDateString().'.xlsx';
    }

    /**
     * @param  list<ExportRow>  $rows
     */
    public function write(string $path, array $rows): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Inventaris');
            $sheet->setSheetView(new SheetView(freezeRow: 2));

            foreach ([5, 26, 20, 10, 28, 16, 8, 8, 12, 12, 8, 30, 14] as $index => $width) {
                $sheet->setColumnWidth($width, $index + 1);
            }

            $writer->addRow(Row::fromValuesWithStyle(
                ['No', 'Asrama', 'Gedung', 'Kamar', 'Barang', 'No. inventaris', 'Jumlah', 'Baik', 'Rusak ringan', 'Rusak berat', 'Hilang', 'Catatan', 'Terakhir dicek'],
                (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7'),
            ));

            foreach ($rows as $index => $row) {
                $writer->addRow(Row::fromValues([
                    $index + 1,
                    $row['dormitory'],
                    $row['building'],
                    $row['room'],
                    $row['name'],
                    $row['code'] ?? '',
                    $row['total'],
                    $row['good'],
                    $row['minor'],
                    $row['major'],
                    $row['lost'],
                    $row['note'] ?? '',
                    $row['last_checked_on'] === null ? '' : CarbonImmutable::parse($row['last_checked_on'])->format('d/m/Y'),
                ]));
            }
        } finally {
            $writer->close();
        }
    }
}
