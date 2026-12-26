<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\Organization;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Template impor lokasi .xlsx untuk satu lembaga pemilik (PRD-013 §19.2), pola template impor aset:
 *
 * - "Lokasi"  : judul kolom + baris kosong; kolom teks berformat Teks (kode seperti "01" tidak berubah menjadi 1),
 *               pic_mulai berformat tanggal.
 * - "Petunjuk": arti kolom, jenis ruang, dan lokasi yang sudah ada di pohon lembaga ini (jalur kode, nama, tingkat).
 */
final class LocationImportTemplate
{
    private const TEXT_FORMAT = '@';

    private const DATE_FORMAT = 'yyyy-mm-dd';

    public static function fileName(Organization $owner): string
    {
        return 'template-impor-lokasi-'.mb_strtolower((string) preg_replace('/[^A-Za-z0-9\-]+/', '-', $owner->code)).'.xlsx';
    }

    public function write(string $tenantId, Organization $owner, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $this->locationSheet($writer);
            $this->guideSheet($writer, $tenantId, $owner);
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    private function locationSheet(Writer $writer): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Lokasi');
        $sheet->setSheetView(new SheetView(freezeRow: 2));

        $header = (new Style)->withFontBold(true)->withBackgroundColor('DDEBF7');
        $text = (new Style)->withFormat(self::TEXT_FORMAT);
        $date = (new Style)->withFormat(self::DATE_FORMAT);
        $headerCells = [];
        $emptyCells = [];

        foreach (LocationImportColumns::all() as $index => $column) {
            $headerCells[] = Cell::fromValue($column['key'].($column['required'] ? ' *' : ''), $header);
            $emptyCells[] = Cell::fromValue(null, $column['text'] ? $text : $date);
            $sheet->setColumnWidth(str_starts_with($column['key'], 'nama_') || $column['key'] === LocationImportColumns::PIC ? 28 : 16, $index + 1);
        }

        $writer->addRow(new Row($headerCells));

        for ($i = 0; $i < LocationImportReader::MAX_ROWS; $i++) {
            $writer->addRow(new Row($emptyCells));
        }
    }

    private function guideSheet(Writer $writer, string $tenantId, Organization $owner): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Petunjuk');
        $sheet->setColumnWidth(22, 1);
        $sheet->setColumnWidth(36, 2);
        $sheet->setColumnWidth(80, 3);
        $bold = (new Style)->withFontBold(true);
        $text = (new Style)->withFormat(self::TEXT_FORMAT);

        $writer->addRow(Row::fromValuesWithStyle(["Impor lokasi & PIC ruangan untuk {$owner->name} ({$owner->code})"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Keterangan'], $bold));

        foreach (LocationImportColumns::all() as $column) {
            $writer->addRow(Row::fromValues([$column['key'], $column['required'] ? 'Ya' : '', $column['label'].'. '.$column['hint']]));
        }

        $writer->addRow(Row::fromValues([]));

        foreach ([
            'Satu baris = satu ruangan. Isi mulai baris ke-2 lembar Lokasi; jangan ubah judul kolom.',
            'Gedung & lantai yang belum ada dibuat otomatis. Lokasi yang kodenya sudah ada dipakai apa adanya (nama & jenis tidak diubah).',
            'Ruangan yang sudah punya PIC lain: PIC lama diakhiri pada tanggal pic_mulai, lalu PIC baru mulai.',
            'Kamar asrama tidak dibuat lewat impor: pakai tombol Dari asrama. Kamar yang sudah ada boleh diberi PIC.',
            'Maksimal '.LocationImportReader::MAX_ROWS.' baris per file. Simpan hanya bisa bila tidak ada baris yang salah (semua atau tidak).',
        ] as $note) {
            $writer->addRow(Row::fromValues([$note]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Jenis ruang', 'Sebutan'], $bold));

        foreach (RoomType::cases() as $type) {
            $writer->addRow(Row::fromValues([$type->value, $type->label()]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Lokasi yang sudah ada (jalur kode)', 'Nama', 'Tingkat'], $bold));

        $nodes = DB::table('inv_locations')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $owner->id)
            ->where('is_active', true)
            ->get(['id', 'parent_id', 'code', 'name', 'level'])
            ->keyBy('id');
        $paths = [];

        foreach ($nodes as $node) {
            $codes = [(string) $node->code];
            $parent = $node->parent_id === null ? null : $nodes->get($node->parent_id);

            while ($parent !== null) {
                array_unshift($codes, (string) $parent->code);
                $parent = $parent->parent_id === null ? null : $nodes->get($parent->parent_id);
            }

            $paths[implode('/', $codes)] = [(string) $node->name, LocationLevel::from((string) $node->level)->label()];
        }

        ksort($paths);

        if ($paths === []) {
            $writer->addRow(Row::fromValues(['(belum ada lokasi)']));
        }

        foreach ($paths as $path => [$name, $level]) {
            $writer->addRow(new Row([Cell::fromValue((string) $path, $text), Cell::fromValue($name), Cell::fromValue($level)]));
        }
    }
}
