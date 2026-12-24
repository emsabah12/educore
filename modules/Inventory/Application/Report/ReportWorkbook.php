<?php

namespace Modules\Inventory\Application\Report;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Penulis .xlsx sederhana untuk rekap Sarpras (PRD-013 §13.6–§13.7): beberapa lembar berjudul kolom tebal dengan
 * baris judul dibekukan; lebar kolom mengikuti panjang judul.
 */
final class ReportWorkbook
{
    /**
     * @param  list<array{name: string, headings: list<string>, rows: iterable<list<string|int|null>>}>  $sheets
     */
    public function write(string $path, array $sheets): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');

        try {
            foreach ($sheets as $index => $definition) {
                $sheet = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName(mb_substr($definition['name'], 0, 31));
                $sheet->setSheetView(new SheetView(freezeRow: 2));

                foreach ($definition['headings'] as $column => $heading) {
                    $sheet->setColumnWidth(max(10, min(40, mb_strlen($heading) + 6)), $column + 1);
                }

                $writer->addRow(Row::fromValuesWithStyle($definition['headings'], $header));

                foreach ($definition['rows'] as $row) {
                    $writer->addRow(Row::fromValues(array_map(fn (mixed $value): string|int => $value ?? '', $row)));
                }
            }
        } finally {
            $writer->close();
        }
    }
}
