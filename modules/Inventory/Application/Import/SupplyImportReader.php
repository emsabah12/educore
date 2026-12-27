<?php

namespace Modules\Inventory\Application\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor stok awal .xlsx / .csv (PRD-013 §20.2) lewat SpreadsheetReader Core: lembar "Stok" (atau lembar
 * pertama), maks. 1.000 baris.
 */
final class SupplyImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'stok';

    public function __construct(
        private readonly SpreadsheetReader $reader,
    ) {}

    /**
     * @param  'xlsx'|'csv'  $extension
     * @return list<array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}>
     *
     * @throws ImportFileException
     */
    public function read(string $path, string $extension): array
    {
        return $this->reader->read(
            $path,
            $extension,
            self::SHEET_NAME,
            SupplyImportColumns::keys(),
            SupplyImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'baris stok',
        );
    }
}
