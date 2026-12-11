<?php

namespace Modules\Academic\Application\Import\Setup;

/**
 * Hasil pemeriksaan (atau penyimpanan) satu file impor data awal akademik.
 */
final readonly class SetupImportResult
{
    /**
     * @param  list<SetupImportRow>  $rows
     */
    public function __construct(
        public array $rows,
    ) {}

    public function count(string $status): int
    {
        return count(array_filter($this->rows, fn (SetupImportRow $row): bool => $row->status === $status));
    }

    public function canSave(): bool
    {
        return $this->count(SetupImportRow::ERROR) === 0 && $this->count(SetupImportRow::READY) > 0;
    }

    /**
     * @return array{total: int, ready: int, skipped: int, error: int, canSave: bool, rows: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'total' => count($this->rows),
            'ready' => $this->count(SetupImportRow::READY),
            'skipped' => $this->count(SetupImportRow::SKIPPED),
            'error' => $this->count(SetupImportRow::ERROR),
            'canSave' => $this->canSave(),
            'rows' => array_map(fn (SetupImportRow $row): array => $row->toArray(), $this->rows),
        ];
    }
}
