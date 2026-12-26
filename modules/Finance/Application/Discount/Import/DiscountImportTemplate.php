<?php

namespace Modules\Finance\Application\Discount\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Domain\Fee\FeeKind;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor potongan .xlsx untuk satu lembaga × tahun ajaran (PRD-003 §27.2, FN-12), pola template impor
 * tunggakan awal:
 *
 * - "Potongan" : judul kolom + baris kosong; semua kolom berformat Teks kecuali besar (angka), supaya bulan "2027-01"
 *                tidak diubah Excel menjadi tanggal.
 * - "Petunjuk" : arti kolom, aturan penting, kode jenis biaya aktif (bulanan / sekali bayar), bulan tahun ajaran.
 */
final class DiscountImportTemplate
{
    private const FORMATS = ['text' => '@', 'number' => '0'];

    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /**
     * @param  array{name: string}  $year
     */
    public static function fileName(Organization $organization, array $year): string
    {
        $slug = fn (string $value): string => mb_strtolower(trim((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $value), '-'));

        return 'template-impor-potongan-'.$slug($organization->code).'-'.$slug($year['name']).'.xlsx';
    }

    /**
     * @param  array{name: string, start_date: string, end_date: string}  $year
     */
    public function write(string $tenantId, Organization $organization, array $year, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->dataSheet($writer);
            $this->guideSheet($writer, $tenantId, $organization, $year);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function dataSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Potongan');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $headerCells = [];
        $emptyCells = [];

        foreach (DiscountImportColumns::all() as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, (new Style)->withFormat(self::FORMATS[$column['kind']]));
            $sheet->setColumnWidth($column['key'] === DiscountImportColumns::REASON ? 36 : 18, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < DiscountImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    /**
     * @param  array{name: string, start_date: string, end_date: string}  $year
     */
    private function guideSheet(Writer $writer, string $tenantId, Organization $organization, array $year): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(22, 1);
        $sheet->setColumnWidth(30, 2);
        $sheet->setColumnWidth(80, 3);
        $bold = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle(["Impor potongan untuk {$organization->name} ({$organization->code}), tahun ajaran {$year['name']}"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (DiscountImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Isi data mulai baris ke-2 lembar Potongan. Jangan ubah judul kolom; kolom bertanda * wajib diisi.',
            'Satu baris = satu potongan untuk satu siswa × jenis biaya di tahun ajaran ini. Satu siswa hanya boleh satu baris per jenis biaya.',
            'Siswa yang sudah punya potongan untuk jenis biaya itu akan diganti potongannya (ditandai Peringatan di pratinjau).',
            'Potongan nominal maks. sebesar tarif tagihan; persen dibulatkan ke bawah ke rupiah.',
            'Saat menyimpan bisa dipilih "Terapkan juga ke tagihan yang sudah dibuat" (sejak bulan mulai berlaku; tagihan yang sudah dibayar lebih dari nominal baru dan bulan tutup buku dilewati).',
            'Maksimal '.DiscountImportReader::MAX_ROWS.' baris per file, nominal maks. Rp '.number_format(ManageFeeRates::MAX_AMOUNT, 0, ',', '.').'. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
            'Menghapus potongan tidak lewat impor; pakai halaman Potongan siswa.',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kode jenis biaya', 'Nama', 'Sifat'], $bold));

        $types = DB::table('fn_fee_types')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('code')->get(['code', 'name', 'kind']);

        if ($types->isEmpty()) {
            $writer->addRow(Row::fromValues(['(belum ada jenis biaya aktif)']));
        }

        foreach ($types as $type) {
            $writer->addRow(Row::fromValues([(string) $type->code, (string) $type->name, (string) $type->kind === FeeKind::Monthly->value ? 'Bulanan (boleh isi mulai_berlaku)' : 'Sekali bayar (kosongkan mulai_berlaku)']));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['mulai_berlaku', 'Bulan'], $bold));

        for ($month = substr($year['start_date'], 0, 7).'-01'; $month <= $year['end_date']; $month = date('Y-m-01', (int) strtotime($month.' +1 month'))) {
            $writer->addRow(Row::fromValues([substr($month, 0, 7), self::MONTHS[(int) substr($month, 5, 2) - 1].' '.substr($month, 0, 4)]));
        }
    }
}
