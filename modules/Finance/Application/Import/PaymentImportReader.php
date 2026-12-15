<?php

namespace Modules\Finance\Application\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor pembayaran .xlsx / .csv (PRD-003 §22.1) lewat SpreadsheetReader Core: lembar "Pembayaran" (atau
 * lembar pertama), maks. 1.000 baris.
 */
final class PaymentImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'pembayaran';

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
            PaymentImportColumns::keys(),
            PaymentImportColumns::requiredKeys(),
            self::MAX_ROWS,
            'pembayaran',
        );
    }
}
