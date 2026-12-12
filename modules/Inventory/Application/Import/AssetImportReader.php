<?php

namespace Modules\Inventory\Application\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor aset .xlsx / .csv (PRD-013 §6.6) lewat SpreadsheetReader Core: lembar "Aset" (atau lembar
 * pertama), maks. 1.000 baris.
 */
final class AssetImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'aset';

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
            AssetImportColumns::keys(),
            AssetImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'aset',
        );
    }
}
