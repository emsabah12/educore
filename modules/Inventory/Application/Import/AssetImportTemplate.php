<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Location\LocationLevel;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor aset .xlsx untuk satu lembaga pemilik (PRD-013 §6.6), pola template impor penempatan:
 *
 * - "Aset"    : judul kolom + baris kosong; kolom teks berformat Teks (nomor seri tidak rusak), tanggal berformat
 *               tanggal, angka berformat angka.
 * - "Petunjuk": arti kolom, kode kategori aset aktif, dan jalur kode ruangan aktif yang boleh menampung barang
 *               lembaga ini.
 */
final class AssetImportTemplate
{
    private const TEXT_FORMAT = '@';

    private const DATE_FORMAT = 'yyyy-mm-dd';

    private const NUMBER_FORMAT = '0';

    public function __construct(
        private readonly ImportLocations $locations,
    ) {}

    public static function fileName(Organization $owner): string
    {
        return 'template-impor-aset-'.mb_strtolower((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $owner->code)).'.xlsx';
    }

    public function write(string $tenantId, Organization $owner, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->assetSheet($writer);
            $this->guideSheet($writer, $tenantId, $owner);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function assetSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Aset');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $styles = [
            'text' => (new Style)->withFormat(self::TEXT_FORMAT),
            'date' => (new Style)->withFormat(self::DATE_FORMAT),
            'number' => (new Style)->withFormat(self::NUMBER_FORMAT),
        ];
        $headerCells = [];
        $emptyCells = [];

        foreach (AssetImportColumns::all() as $index => $column) {
            $kind = $column['text'] ? 'text' : ($column['key'] === AssetImportColumns::DATE ? 'date' : 'number');
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, $styles[$kind]);
            $sheet->setColumnWidth(in_array($column['key'], [AssetImportColumns::NAME, AssetImportColumns::SPECIFICATION, AssetImportColumns::NOTE], true) ? 30 : 16, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < AssetImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, string $tenantId, Organization $owner): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(22, 1);
        $sheet->setColumnWidth(30, 2);
        $sheet->setColumnWidth(80, 3);
        $bold = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle(["Impor aset lama untuk {$owner->name} ({$owner->code})"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (AssetImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Isi data mulai baris ke-2 lembar Aset. Jangan ubah judul kolom; kolom bertanda * wajib diisi.',
            'Kode aset dibuat sistem saat disimpan: {kode lembaga}-{kode kategori}-{tahun masuk}-{urut}.',
            'Maksimal '.AssetImportReader::MAX_ROWS.' baris dan '.AssetImporter::MAX_ASSETS.' barang per file. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        // IV-17a §21.2: sumber dana aktif (kode atau nama boleh dipakai di kolom sumber_dana).
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kode sumber dana', 'Nama sumber dana'], $bold));
        $funds = DB::table('inv_fund_sources')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('code')->get(['code', 'name']);

        if ($funds->isEmpty()) {
            $writer->addRow(Row::fromValues(['(belum ada sumber dana; atur di Pengaturan Sarpras)']));
        }

        foreach ($funds as $fund) {
            $writer->addRow(Row::fromValues([(string) $fund->code, (string) $fund->name]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kode kategori', 'Nama kategori'], $bold));

        $categories = Category::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('kind', CategoryKind::Asset->value)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        if ($categories->isEmpty()) {
            $writer->addRow(Row::fromValues(['(belum ada kategori aset aktif)']));
        }

        foreach ($categories as $category) {
            $writer->addRow(Row::fromValues([$category->code, $category->name]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Lokasi (jalur kode)', 'Nama ruangan', 'Pohon lokasi milik'], $bold));

        $rooms = array_filter($this->locations->paths($tenantId, $owner->id), fn (array $location): bool => $location['level'] === LocationLevel::Room && $location['active']);

        if ($rooms === []) {
            $writer->addRow(Row::fromValues(['(belum ada ruangan aktif; tambahkan di Pengaturan → Lokasi & PIC ruangan)']));
        }

        foreach ($rooms as $room) {
            // Jalur ditulis sebagai teks agar tidak diubah Excel (mis. "1/2" menjadi tanggal).
            $writer->addRow(new Row([
                Cell::fromValue($room['path'], (new Style)->withFormat(self::TEXT_FORMAT)),
                Cell::fromValue($room['name']),
                Cell::fromValue($room['organization']),
            ]));
        }
    }
}
