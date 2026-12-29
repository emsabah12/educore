<?php

namespace Modules\Laundry\Application\Report;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Unduhan laporan laundry .xlsx (PRD-014 §10, LD-3): lembar "Per mitra" dan "Tunggakan".
 *
 * @phpstan-import-type Report from LaundryReport
 */
final class LaundryReportExport
{
    private const TEXT_FORMAT = '@';

    private const MONEY_FORMAT = '#,##0';

    /**
     * @param  Report  $report
     */
    public function write(array $report, string $title, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $money = (new Style)->withFormat(self::MONEY_FORMAT);
        $bold = (new Style)->withFontBold(true);

        try {
            $this->sheet($writer, 'Per mitra', $title, [5, 30, 10, 10, 18, 18, 18, 18], ['No', 'Mitra', 'Santri', 'Tagihan', 'Nominal (Rp)', 'Dibayar (Rp)', 'Belum dibayar (Rp)', 'Tunggakan (Rp)']);
            $rows = [...$report['partners'], ['partner' => 'Total'] + $report['total']];

            foreach ($rows as $index => $row) {
                $isTotal = $index === count($report['partners']);
                $amount = $isTotal ? $bold->withFormat(self::MONEY_FORMAT) : $money;
                $plain = $isTotal ? $bold : new Style;
                $writer->addRow(new Row([
                    Cell::fromValue($isTotal ? '' : $index + 1, $plain), Cell::fromValue($row['partner'], $plain), Cell::fromValue($row['students'], $plain), Cell::fromValue($row['invoices'], $plain),
                    Cell::fromValue($row['amount'], $amount), Cell::fromValue($row['paid'], $amount), Cell::fromValue($row['outstanding'], $amount), Cell::fromValue($row['overdue'], $amount),
                ]));
            }

            $writer->addNewSheetAndMakeItCurrent();
            $this->sheet($writer, 'Tunggakan', $title, [5, 30, 16, 30, 50, 18], ['No', 'Nama', 'NIS', 'Mitra', 'Bulan', 'Tunggakan (Rp)']);

            foreach ($report['overdue'] as $index => $row) {
                $writer->addRow(new Row([
                    Cell::fromValue($index + 1), Cell::fromValue($row['name']), Cell::fromValue($row['student_number'] ?? '', (new Style)->withFormat(self::TEXT_FORMAT)),
                    Cell::fromValue($row['partner']), Cell::fromValue(implode(', ', $row['months'])), Cell::fromValue($row['total'], $money),
                ]));
            }

            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    /**
     * @param  list<int>  $widths
     * @param  list<string>  $columns
     */
    private function sheet(Writer $writer, string $name, string $title, array $widths, array $columns): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($name);
        $sheet->setSheetView(new SheetView(freezeRow: 3));

        foreach ($widths as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }

        $writer->addRow(Row::fromValues([$title]));
        $writer->addRow(Row::fromValuesWithStyle($columns, (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7')));
    }
}
