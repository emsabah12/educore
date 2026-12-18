<?php

namespace Modules\Finance\Application\Import\Mutation;

/**
 * Isi file mutasi yang sudah dibaca (PRD-003 §22.2): sumber, keterangan kepala file, baris uang masuk, dan ringkasan
 * baris yang tidak diimpor (uang keluar / penarikan).
 */
final class MutationFile
{
    public const SOURCE_BJB = 'BJB';

    public const SOURCE_SITRENDI = 'SITRENDI';

    /**
     * @param  self::SOURCE_*  $source
     * @param  list<MutationRow>  $rows
     */
    public function __construct(
        public readonly string $source,
        /** BJB: "nomor - nama rekening"; Sitrendi: null. */
        public readonly ?string $account,
        public readonly ?string $period,
        public readonly array $rows,
        /** Jumlah & total baris uang keluar (BJB) atau penarikan / rekening selain SPP (Sitrendi) yang tidak diimpor. */
        public readonly int $skippedCount,
        public readonly int $skippedAmount,
    ) {}

    public function sourceLabel(): string
    {
        return $this->source === self::SOURCE_BJB ? 'Mutasi Bank BJB' : 'Buku besar Sitrendi';
    }
}
