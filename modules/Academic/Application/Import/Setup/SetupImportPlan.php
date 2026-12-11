<?php

namespace Modules\Academic\Application\Import\Setup;

use Closure;

/**
 * Hasil membaca satu baris impor: isian untuk ditampilkan, kesalahan isian, alasan dilewati (data
 * sudah ada), dan aksi penyimpanannya (memanggil service yang sama dengan tambah satu per satu).
 * `note` = keterangan untuk baris Siap (mis. "Mapel sudah ada; pengampu diisi").
 */
final readonly class SetupImportPlan
{
    /**
     * @param  array<string, string|null>  $cells  kunci kolom => nilai yang ditampilkan di pratinjau
     * @param  list<array{label: string, message: string}>  $errors
     * @param  (Closure(): void)|null  $apply
     */
    public function __construct(
        public array $cells,
        public array $errors = [],
        public ?string $skip = null,
        public ?Closure $apply = null,
        public ?string $note = null,
    ) {}
}
