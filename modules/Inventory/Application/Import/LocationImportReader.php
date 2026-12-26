<?php

namespace Modules\Inventory\Application\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor lokasi .xlsx / .csv (PRD-013 §19.2) lewat SpreadsheetReader Core: lembar "Lokasi" (atau lembar
 * pertama), maks. 1.000 baris.
 */
final class LocationImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'lokasi';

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
            LocationImportColumns::keys(),
            LocationImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'ruangan',
        );
    }
}
