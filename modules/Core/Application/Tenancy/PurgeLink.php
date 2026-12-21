<?php

namespace Modules\Core\Application\Tenancy;

/**
 * Satu foreign key (bisa beberapa kolom) dari katalog PostgreSQL.
 */
final class PurgeLink
{
    /**
     * @param  list<string>  $childColumns
     * @param  list<string>  $parentColumns
     * @param  bool  $blocking  true = NO ACTION/RESTRICT dan tidak deferrable (menentukan urutan hapus)
     * @param  bool  $cascades  true = ON DELETE CASCADE (baris anak ikut terhapus bersama induknya)
     */
    public function __construct(
        public readonly string $child,
        public readonly string $parent,
        public readonly array $childColumns,
        public readonly array $parentColumns,
        public readonly bool $blocking,
        public readonly bool $cascades,
    ) {}
}
