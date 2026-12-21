<?php

namespace Modules\Core\Application\Tenancy;

/**
 * Satu langkah hapus dalam rencana pembersihan yayasan: satu tabel, dengan cara memilih barisnya.
 */
final class PurgeStep
{
    /**
     * @param  string  $table  nama tabel
     * @param  bool  $hasTenantColumn  true = baris dipilih lewat `tenant_id`; false = tabel anak tanpa `tenant_id`
     * @param  list<PurgeLink>  $parentLinks  (tabel anak) foreign key ke tabel ber-`tenant_id` yang menentukan barisnya
     * @param  list<PurgeLink>  $selfLinks  foreign key ke tabel ini sendiri yang memblokir hapus (dihapus mulai daun)
     */
    public function __construct(
        public readonly string $table,
        public readonly bool $hasTenantColumn,
        public readonly array $parentLinks = [],
        public readonly array $selfLinks = [],
    ) {}
}
