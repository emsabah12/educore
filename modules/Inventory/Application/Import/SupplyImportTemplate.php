<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor stok awal .xlsx untuk satu lembaga pemilik (PRD-013 §20.2), pola template impor lokasi:
 *
 * - "Stok"    : judul kolom + baris kosong; kolom teks berformat Teks, jumlah & harga berformat angka.
 * - "Petunjuk": arti kolom, kategori habis pakai aktif, gudang lembaga ini (jalur kode), barang katalog aktif.
 */
final class SupplyImportTemplate
{
    private const TEXT_FORMAT = '@';

    private const NUMBER_FORMAT = '0';

    public function __construct(private readonly ImportLocations $locations) {}

    public static function fileName(Organization $owner): string
    {
        return 'template-impor-stok-awal-'.mb_strtolower((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $owner->code)).'.xlsx';
    }

    public function write(string $tenantId, Organization $owner, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->stockSheet($writer);
            $this->guideSheet($writer, $tenantId, $owner);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function stockSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Stok');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $text = (new Style)->withFormat(self::TEXT_FORMAT);
        $number = (new Style)->withFormat(self::NUMBER_FORMAT);
        $headerCells = [];
        $emptyCells = [];

        foreach (SupplyImportColumns::all() as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, $column['text'] ? $text : $number);
            $sheet->setColumnWidth($column['key'] === SupplyImportColumns::NAME ? 36 : ($column['key'] === SupplyImportColumns::WAREHOUSE ? 22 : 14), $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < SupplyImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, string $tenantId, Organization $owner): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(26, 1);
        $sheet->setColumnWidth(40, 2);
        $sheet->setColumnWidth(70, 3);
        $bold = (new Style)->withFontBold(true);
        $text = (new Style)->withFormat(self::TEXT_FORMAT);

        $writer->addRow(Row::fromValuesWithStyle(["Impor stok awal barang habis pakai untuk {$owner->name} ({$owner->code})"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (SupplyImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Satu baris = satu barang di satu gudang. Isi mulai baris ke-2 lembar Stok; jangan ubah judul kolom.',
            'Tanggal stok awal dipilih di halaman impor dan berlaku untuk semua baris.',
            'Setiap gudang menjadi satu penerimaan "Inventarisasi awal". Salah impor: batalkan penerimaannya di halaman Penerimaan.',
            'Barang yang sudah pernah punya stok di gudang itu ditolak; sesuaikan lewat Hitung stok atau Terima barang.',
            'Maksimal '.SupplyImportReader::MAX_ROWS.' baris per file. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Gudang (jalur kode)', 'Nama ruangan'], $bold));
        $roomTypes = DB::table('inv_locations')->where('tenant_id', $tenantId)->where('room_type', RoomType::Warehouse->value)->pluck('id')->flip()->all();
        $count = 0;

        foreach ($this->locations->paths($tenantId, $owner->id) as $node) {
            if ($node['active'] && $node['level'] === LocationLevel::Room && isset($roomTypes[$node['id']])) {
                $writer->addRow(new Row([Cell::fromValue($node['path'], $text), Cell::fromValue($node['name'])]));
                $count++;
            }
        }

        if ($count === 0) {
            $writer->addRow(Row::fromValues(['(belum ada gudang; buat ruangan berjenis Gudang di Lokasi & PIC ruangan)']));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kategori habis pakai (kode)', 'Nama'], $bold));

        foreach (DB::table('inv_categories')->where('tenant_id', $tenantId)->where('kind', CategoryKind::Consumable->value)->where('is_active', true)->orderBy('code')->get(['code', 'name']) as $category) {
            $writer->addRow(new Row([Cell::fromValue((string) $category->code, $text), Cell::fromValue((string) $category->name)]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Barang di katalog', 'Satuan', 'Kategori'], $bold));

        foreach (DB::table('inv_supplies as s')
            ->join('inv_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.is_active', true)
            ->orderBy('s.name')
            ->get(['s.name', 's.unit', 'c.code']) as $supply) {
            $writer->addRow(new Row([Cell::fromValue((string) $supply->name, $text), Cell::fromValue((string) $supply->unit), Cell::fromValue((string) $supply->code)]));
        }
    }
}
