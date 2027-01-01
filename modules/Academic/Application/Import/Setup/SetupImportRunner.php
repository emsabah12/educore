<?php

namespace Modules\Academic\Application\Import\Setup;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Import\ImportSaveException;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;
use Throwable;

/**
 * Menjalankan impor data awal akademik (PRD-002 §26, AC-13).
 *
 * Pemeriksaan = **simulasi**: setiap baris benar-benar disimpan lewat service yang sama dengan tambah satu
 * per satu di dalam satu transaksi, lalu seluruhnya dibatalkan. Jadi semua aturan (nama unik, bentrok
 * jadwal, pengampu, termasuk bentrok antarbaris di file yang sama) diperiksa persis seperti saat simpan.
 * Simpan menjalankan hal yang sama lalu menyimpan, hanya bila tidak ada baris yang salah (semua atau
 * tidak sama sekali). Baris yang datanya sudah ada dilewati.
 */
final class SetupImportRunner
{
    public const MAX_ROWS = 1000;

    public function __construct(
        private readonly SpreadsheetReader $reader,
    ) {}

    /**
     * @throws ImportFileException file tidak bisa dibaca / kolom wajib tidak ada / terlalu banyak baris
     * @throws ImportSaveException simpan diminta tetapi masih ada baris yang salah
     */
    public function run(SetupImportKind $kind, SetupImportContext $context, string $path, string $extension, bool $commit): SetupImportResult
    {
        $columns = $kind->columns($context);
        $raw = $this->reader->read(
            $path,
            $extension === 'xlsx' ? 'xlsx' : 'csv',
            mb_strtolower($kind->sheetName()),
            array_column($columns, 'key'),
            array_column(array_filter($columns, fn (array $column): bool => $column['required']), 'key'),
            self::MAX_ROWS,
            $kind->noun(),
        );

        $rows = [];
        DB::beginTransaction();

        try {
            foreach ($raw as $item) {
                $rows[] = $this->row($kind, $context, $item['line'], $item['values']);
            }

            $result = new SetupImportResult($rows);

            if ($commit && $result->canSave()) {
                DB::commit();

                return $result;
            }

            DB::rollBack();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        if ($commit) {
            throw $result->count(SetupImportRow::ERROR) > 0
                ? ImportSaveException::hasErrors($result->count(SetupImportRow::ERROR))
                : new ImportSaveException('Tidak ada baris baru untuk disimpan: semua sudah ada.');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function row(SetupImportKind $kind, SetupImportContext $context, int $line, array $values): SetupImportRow
    {
        $plan = $kind->prepare($values, $context);

        if ($plan->errors !== []) {
            return new SetupImportRow($line, SetupImportRow::ERROR, $plan->cells, $plan->errors, null);
        }

        if ($plan->skip !== null || $plan->apply === null) {
            return new SetupImportRow($line, SetupImportRow::SKIPPED, $plan->cells, [], $plan->skip);
        }

        try {
            // Savepoint per baris: baris yang ditolak tidak mengganggu baris lain.
            DB::transaction($plan->apply);
        } catch (DomainException $exception) {
            return new SetupImportRow($line, SetupImportRow::ERROR, $plan->cells, [['label' => 'Baris', 'message' => $exception->getMessage()]], null);
        }

        return new SetupImportRow($line, SetupImportRow::READY, $plan->cells, [], $plan->note);
    }
}
