<?php

namespace Modules\Finance\Application\Invoice\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Finance\Application\Invoice\ManageOpeningInvoices;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor tunggakan awal .xlsx untuk satu lembaga (PRD-003 §23, FN-9b), pola template impor pembayaran:
 *
 * - "Tunggakan awal": judul kolom + baris kosong; NIS/NISN, kode & keterangan berformat Teks, tanggal berformat
 *                     tanggal, nominal berformat angka.
 * - "Petunjuk"      : arti kolom, aturan penting, dan kode jenis biaya yayasan (aktif & nonaktif).
 */
final class OpeningImportTemplate
{
    private const FORMATS = ['text' => '@', 'date' => 'yyyy-mm-dd', 'number' => '0'];

    public static function fileName(Organization $organization): string
    {
        return 'template-impor-tunggakan-awal-'.mb_strtolower((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $organization->code)).'.xlsx';
    }

    public function write(string $tenantId, Organization $organization, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->dataSheet($writer);
            $this->guideSheet($writer, $tenantId, $organization);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function dataSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Tunggakan awal');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $headerCells = [];
        $emptyCells = [];

        foreach (OpeningImportColumns::all() as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, (new Style)->withFormat(self::FORMATS[$column['kind']]));
            $sheet->setColumnWidth($column['key'] === OpeningImportColumns::DESCRIPTION ? 40 : 18, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < OpeningImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, string $tenantId, Organization $organization): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(22, 1);
        $sheet->setColumnWidth(30, 2);
        $sheet->setColumnWidth(80, 3);
        $bold = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle(["Impor tunggakan awal untuk {$organization->name} ({$organization->code})"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (OpeningImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Tunggakan awal = tagihan dari masa sebelum memakai EduCore (dicatat di buku/Excel lama).',
            'Isi data mulai baris ke-2 lembar Tunggakan awal. Jangan ubah judul kolom; kolom bertanda * wajib diisi.',
            'Satu baris = satu tagihan bertanda "Tunggakan awal". Boleh per bulan atau total per jenis biaya; keterangan menjelaskan isinya.',
            'Siswa yang sudah keluar boleh diisi bila masih tercatat di EduCore. Siswa yang belum tercatat harus ditambahkan dulu di Akademik.',
            'Tanggal tagihan sebelum tanggal mulai pembukuan masuk ke saldo awal piutang siswa, bukan pendapatan tahun berjalan.',
            'Maksimal '.OpeningImportReader::MAX_ROWS.' baris per file, nominal maks. Rp '.number_format(ManageOpeningInvoices::MAX_AMOUNT, 0, ',', '.').' per baris. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
            'Bulan yang sudah lewat di tahun ajaran yang ada di EduCore lebih baik dibuat lewat Tagihan → Buat tagihan bulanan.',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kode jenis biaya', 'Nama', 'Status'], $bold));

        $types = DB::table('fn_fee_types')
            ->where('tenant_id', $tenantId)
            ->whereNull('audience')
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get(['code', 'name', 'is_active']);

        if ($types->isEmpty()) {
            $writer->addRow(Row::fromValues(['(belum ada jenis biaya)']));
        }

        foreach ($types as $type) {
            $writer->addRow(Row::fromValues([(string) $type->code, (string) $type->name, $type->is_active ? 'Aktif' : 'Nonaktif']));
        }
    }
}
