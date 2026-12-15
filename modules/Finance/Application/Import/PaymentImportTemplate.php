<?php

namespace Modules\Finance\Application\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Finance\Domain\Fee\FeeKind;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor pembayaran .xlsx untuk satu lembaga (PRD-003 §22.1), pola template impor aset:
 *
 * - "Pembayaran": judul kolom + baris kosong; NIS/NISN & nomor referensi berformat Teks (angka panjang tidak rusak),
 *                 tanggal berformat tanggal, jumlah berformat angka.
 * - "Petunjuk"  : arti kolom, aturan penting, dan kode jenis biaya aktif yayasan.
 */
final class PaymentImportTemplate
{
    private const TEXT_FORMAT = '@';

    private const DATE_FORMAT = 'yyyy-mm-dd';

    private const NUMBER_FORMAT = '0';

    public static function fileName(Organization $organization): string
    {
        return 'template-impor-pembayaran-'.mb_strtolower((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $organization->code)).'.xlsx';
    }

    public function write(string $tenantId, Organization $organization, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->paymentSheet($writer);
            $this->guideSheet($writer, $tenantId, $organization);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function paymentSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Pembayaran');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $styles = [
            'text' => (new Style)->withFormat(self::TEXT_FORMAT),
            'date' => (new Style)->withFormat(self::DATE_FORMAT),
            'number' => (new Style)->withFormat(self::NUMBER_FORMAT),
        ];
        $headerCells = [];
        $emptyCells = [];

        foreach (PaymentImportColumns::all() as $index => $column) {
            $kind = $column['text'] ? 'text' : ($column['key'] === PaymentImportColumns::DATE ? 'date' : 'number');
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, $styles[$kind]);
            $sheet->setColumnWidth(in_array($column['key'], [PaymentImportColumns::REFERENCE, PaymentImportColumns::NOTE], true) ? 28 : 18, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < PaymentImportReader::MAX_ROWS; $i++) {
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

        $writer->addRow(Row::fromValuesWithStyle(["Impor pembayaran untuk {$organization->name} ({$organization->code})"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (PaymentImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Isi data mulai baris ke-2 lembar Pembayaran. Jangan ubah judul kolom; kolom bertanda * wajib diisi.',
            'Satu baris = satu kuitansi bernomor dari sistem. Nomor kuitansi lama (bila ada) tulis di kolom no_referensi.',
            'Tanpa kode jenis biaya: uang dibayarkan ke tagihan belum lunas siswa mulai jatuh tempo terlama (boleh cicil).',
            'Dengan kode jenis biaya saja: ke tagihan belum lunas jenis itu. Dengan kode + bulan: ke tagihan bulan itu saja.',
            'Baris siswa yang sama diproses urut tanggal bayar, jadi baris kedua memakai sisa tagihan sesudah baris pertama.',
            'Maksimal '.PaymentImportReader::MAX_ROWS.' baris per file. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kode jenis biaya', 'Nama', 'Sifat'], $bold));

        $types = DB::table('fn_fee_types')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['code', 'name', 'kind']);

        if ($types->isEmpty()) {
            $writer->addRow(Row::fromValues(['(belum ada jenis biaya aktif)']));
        }

        foreach ($types as $type) {
            $writer->addRow(Row::fromValues([(string) $type->code, (string) $type->name, FeeKind::tryFrom((string) $type->kind)?->label() ?? '']));
        }
    }
}
