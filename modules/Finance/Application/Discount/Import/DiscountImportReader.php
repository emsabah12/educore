<?php

namespace Modules\Finance\Application\Discount\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor potongan .xlsx / .csv (PRD-003 §27, FN-12) lewat SpreadsheetReader Core: lembar "Potongan"
 * (atau lembar pertama), maks. 1.000 baris.
 */
final class DiscountImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'potongan';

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
            DiscountImportColumns::keys(),
            DiscountImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'potongan',
        );
    }
}
