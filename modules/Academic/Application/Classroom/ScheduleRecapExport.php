<?php

namespace Modules\Academic\Application\Classroom;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Rekap jam mengajar .xlsx (PRD-002 §28.4, AC-15c): lembar "Rekap" (sama dengan halaman) dan "Rincian" (per kelas &
 * mapel). Teks ditulis sebagai StringCell, supaya nama yang diawali "=" tidak dibaca Excel sebagai rumus.
 *
 * Hak akses dicek pemanggil.
 *
 * @phpstan-import-type Recap from ScheduleRecap
 */
final class ScheduleRecapExport
{
    public static function fileName(string $organizationCode, string $yearName): string
    {
        return 'rekap-jam-'.mb_strtolower($organizationCode).'-'.str_replace('/', '-', $yearName).'.xlsx';
    }

    /**
     * @param  Recap  $recap
     * @param  string  $subtitle  tahun ajaran & jadwal yang direkap
     */
    public function write(array $recap, string $organizationName, string $subtitle, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $bold = (new Style)->withFontBold(true);
            $header = $bold->withBackgroundColor('DDEBF7');

            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Rekap');
            $sheet->setSheetView(new SheetView(freezeRow: 6));

            foreach ([32, 9, 9, 9, 12, 9, 18] as $index => $width) {
                $sheet->setColumnWidth($width, $index + 1);
            }

            $writer->addRow(self::row(["Rekap jam mengajar per minggu — {$organizationName}"], $bold));
            $writer->addRow(self::row([$subtitle]));
            $writer->addRow(self::row(["Jadwal tanpa jam pelajaran dihitung {$recap['minutes_per_jp']} menit per JP, dibulatkan ke bawah. Jadwal gabungan dihitung satu pertemuan."]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(self::row(['Guru', 'Mapel', 'Kelas', 'Hari', 'Pertemuan', 'JP', 'JP di lembaga lain'], $header));

            foreach ($recap['rows'] as $row) {
                $writer->addRow(self::row([$row['name'], $row['subjects'], $row['classes'], $row['days'], $row['meetings'], $row['jp'], $row['elsewhere_jp']]));
            }

            $totals = $recap['totals'];
            $writer->addRow(self::row(['Jumlah', $totals['subjects'], $totals['classes'], $totals['days'], $totals['meetings'], $totals['jp'], ''], $bold));

            $sheet = $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName('Rincian');
            $sheet->setSheetView(new SheetView(freezeRow: 2));

            foreach ([32, 24, 28, 12, 9] as $index => $width) {
                $sheet->setColumnWidth($width, $index + 1);
            }

            $writer->addRow(self::row(['Guru', 'Kelas', 'Mapel', 'Pertemuan', 'JP'], $header));

            foreach ($recap['rows'] as $row) {
                foreach ($row['details'] as $detail) {
                    $writer->addRow(self::row([$row['name'], $detail['classes'], $detail['subject'], $detail['meetings'], $detail['jp']]));
                }
            }

            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    /**
     * @param  list<string|int>  $values
     */
    private static function row(array $values, Style $style = new Style): Row
    {
        return new Row(array_map(
            fn (string|int $value): Cell => is_int($value) ? new NumericCell($value, $style) : new StringCell($value, $style),
            $values,
        ));
    }
}
