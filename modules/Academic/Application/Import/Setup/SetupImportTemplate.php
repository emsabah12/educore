<?php

namespace Modules\Academic\Application\Import\Setup;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template .xlsx impor data awal akademik (PRD-002 §26): lembar data (judul kolom + baris kosong berformat)
 * dan lembar Petunjuk (arti kolom, catatan, daftar rujukan lembaga ini).
 */
final class SetupImportTemplate
{
    private const TEXT_FORMAT = '@';

    public static function fileName(SetupImportKind $kind, SetupImportContext $context): string
    {
        return 'template-impor-'.$kind->key().'-'.mb_strtolower($context->organization->code).'.xlsx';
    }

    public function write(SetupImportKind $kind, SetupImportContext $context, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->dataSheet($writer, $kind, $context);
            $this->guideSheet($writer, $kind, $context);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function dataSheet(Writer $writer, SetupImportKind $kind, SetupImportContext $context): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($kind->sheetName());
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $text = (new Style)->withFormat(self::TEXT_FORMAT);
        $plain = new Style;
        $headerCells = [];
        $emptyCells = [];

        foreach ($kind->columns($context) as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, $column['text'] ? $text : $plain);
            $sheet->setColumnWidth(20, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < SetupImportRunner::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, SetupImportKind $kind, SetupImportContext $context): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(28, 1);
        $sheet->setColumnWidth(18, 2);
        $sheet->setColumnWidth(80, 3);

        $bold = (new Style)->withFontBold(true);
        $organization = $context->organization;

        $writer->addRow(Row::fromValuesWithStyle(["{$kind->title()} untuk {$organization->name} ({$organization->code})"], $bold));

        if ($context->year !== null) {
            $writer->addRow(Row::fromValues(["Tahun ajaran: {$context->year->name}"]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach ($kind->columns($context) as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            "Isi data mulai baris ke-2 lembar {$kind->sheetName()}. Jangan ubah judul kolom; kolom bertanda * wajib diisi.",
            "Satu file = satu lembaga ({$organization->name}). Lembaga lain memakai file tersendiri.",
            ...$kind->notes($context),
            'Data yang sudah ada dilewati (tidak diubah). Simpan hanya bisa bila tidak ada baris yang salah.',
            'Maksimal '.SetupImportRunner::MAX_ROWS.' baris per file. Boleh juga disimpan sebagai CSV (pemisah koma atau titik koma) dengan judul kolom yang sama.',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        foreach ($kind->reference($context) as $table) {
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle([$table['title']], $bold));
            $writer->addRow(Row::fromValuesWithStyle($table['header'], $bold));

            if ($table['rows'] === []) {
                $writer->addRow(Row::fromValues(['(belum ada)']));
            }

            foreach ($table['rows'] as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
    }
}
