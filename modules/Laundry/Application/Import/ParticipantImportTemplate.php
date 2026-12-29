<?php

namespace Modules\Laundry\Application\Import;

use Modules\Partner\Contracts\PartnerUnits;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor peserta .xlsx untuk satu lembaga: lembar "Peserta" (kolom teks berformat Teks agar 0 di depan
 * NISN/NIS tidak hilang) dan "Petunjuk" (arti kolom, aturan, daftar mitra aktif).
 */
final class ParticipantImportTemplate
{
    public function __construct(
        private readonly PartnerUnits $partners,
    ) {}

    public function write(string $tenantId, string $organizationId, string $organizationName, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->participantSheet($writer);
            $this->guideSheet($writer, $tenantId, $organizationId, $organizationName);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function participantSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Peserta');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $text = (new Style)->withFormat('@');
        $date = (new Style)->withFormat('yyyy-mm-dd');
        $headerCells = [];
        $emptyCells = [];

        foreach (ParticipantImportColumns::all() as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].' *', $header);
            $emptyCells[] = Cell::fromValue(null, $column['text'] ? $text : $date);
            $sheet->setColumnWidth($column['key'] === ParticipantImportColumns::PARTNER ? 32 : 20, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < ParticipantImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, string $tenantId, string $organizationId, string $organizationName): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(24, 1);
        $sheet->setColumnWidth(80, 2);
        $bold = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle(["Impor peserta laundry untuk {$organizationName}"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Keterangan'], $bold));

        foreach (ParticipantImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Isi data mulai baris ke-2 lembar Peserta. Jangan ubah judul kolom; semua kolom wajib diisi.',
            'Satu baris = satu santri yang pendaftarannya masih aktif di lembaga ini.',
            'Santri yang sudah menjadi peserta ditolak. Untuk pindah mitra, pakai Ganti mitra di halaman Peserta.',
            'Maksimal '.ParticipantImportReader::MAX_ROWS.' baris per file. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Mitra yang bisa dipakai'], $bold));
        $partners = $this->partners->selectable($tenantId, $organizationId, PartnerUnits::LAUNDRY);

        foreach ($partners === [] ? [['name' => '(belum ada mitra laundry aktif)']] : $partners as $partner) {
            $writer->addRow(Row::fromValues([$partner['name']]));
        }
    }
}
