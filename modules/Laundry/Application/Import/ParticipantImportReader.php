<?php

namespace Modules\Laundry\Application\Import;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Core\Support\Import\SpreadsheetReader;

/**
 * Membaca file impor peserta .xlsx / .csv lewat SpreadsheetReader Core: lembar "Peserta" (atau lembar pertama).
 */
final class ParticipantImportReader
{
    public const MAX_ROWS = 1000;

    private const SHEET_NAME = 'peserta';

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
            ParticipantImportColumns::keys(),
            ParticipantImportColumns::keys(),
            self::MAX_ROWS,
            'peserta',
        );
    }
}
