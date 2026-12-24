<?php

namespace Modules\Inventory\Application\Report;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Unduhan Ringkasan aset (.xlsx, PRD-013 §13.3): satu lembar per pengelompokan + lembar Keterangan.
 *
 * @phpstan-import-type GroupRow from AssetReports
 * @phpstan-import-type Totals from AssetReports
 */
final class AssetSummaryExport
{
    public static function fileName(CarbonImmutable $today): string
    {
        return 'ringkasan-aset-'.$today->toDateString().'.xlsx';
    }

    /**
     * @param  array{totals: Totals, groups: array<string, list<GroupRow>>}  $summary
     * @param  list<array{0: string, 1: string}>  $notes  pasangan [judul, isi] untuk lembar Keterangan
     */
    public function write(string $path, array $summary, array $notes): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);
        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');

        try {
            $first = true;

            foreach (AssetReports::GROUPS as $key => $title) {
                $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $first = false;
                $sheet->setName(mb_substr($title, 0, 31));
                $sheet->setSheetView(new SheetView(freezeRow: 2));

                foreach ([46, 10, 14, 10, 14, 14, 20, 16] as $index => $width) {
                    $sheet->setColumnWidth($width, $index + 1);
                }

                $writer->addRow(Row::fromValuesWithStyle(
                    [self::groupLabel($key), 'Kode', 'Jumlah barang', 'Baik', 'Rusak ringan', 'Rusak berat', 'Nilai perolehan (Rp)', 'Kode tanpa nilai'],
                    $header,
                ));

                foreach ($summary['groups'][$key] ?? [] as $row) {
                    $writer->addRow(Row::fromValues([$row['label'], $row['codes'], $row['items'], $row['good'], $row['minor'], $row['major'], $row['value'], $row['no_value']]));
                }

                $totals = $summary['totals'];
                $writer->addRow(Row::fromValuesWithStyle(['Jumlah', $totals['codes'], $totals['items'], $totals['good'], $totals['minor'], $totals['major'], $totals['value'], $totals['no_value']], $bold));
            }

            $sheet = $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName('Keterangan');
            $sheet->setColumnWidth(24, 1);
            $sheet->setColumnWidth(90, 2);

            foreach ($notes as [$label, $text]) {
                $writer->addRow(Row::fromValues([$label, $text]));
            }
        } finally {
            $writer->close();
        }
    }

    private static function groupLabel(string $key): string
    {
        return match ($key) {
            'lembaga' => 'Lembaga',
            'kategori' => 'Kategori',
            'lokasi' => 'Lokasi',
            'sumber' => 'Sumber perolehan',
            default => 'Tahun masuk',
        };
    }
}
