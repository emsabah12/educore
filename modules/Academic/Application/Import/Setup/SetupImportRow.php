<?php

namespace Modules\Academic\Application\Import\Setup;

/**
 * Satu baris pratinjau impor data awal akademik.
 */
final readonly class SetupImportRow
{
    public const READY = 'SIAP';

    public const SKIPPED = 'LEWATI';

    public const ERROR = 'SALAH';

    /**
     * @param  array<string, string|null>  $cells
     * @param  list<array{label: string, message: string}>  $errors
     */
    public function __construct(
        public int $line,
        public string $status,
        public array $cells,
        public array $errors,
        public ?string $note,
    ) {}

    /**
     * @return array{line: int, status: string, cells: array<string, string|null>, errors: list<array{label: string, message: string}>, note: string|null}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'status' => $this->status,
            'cells' => $this->cells,
            'errors' => $this->errors,
            'note' => $this->note,
        ];
    }
}
