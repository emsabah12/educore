<?php

namespace Modules\Finance\Application\Invoice\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor tunggakan awal .xlsx / .csv (PRD-003 §23, FN-9b) lewat SpreadsheetReader Core: lembar
 * "Tunggakan awal" (atau lembar pertama), maks. 1.000 baris.
 */
final class OpeningImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'tunggakan awal';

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
            OpeningImportColumns::keys(),
            OpeningImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'tunggakan awal',
        );
    }
}
