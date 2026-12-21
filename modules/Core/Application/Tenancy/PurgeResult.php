<?php

namespace Modules\Core\Application\Tenancy;

/**
 * Hasil pembersihan satu yayasan (sebelum commit, sehingga bisa ditampilkan lalu dibatalkan).
 */
final class PurgeResult
{
    /** @var array<string, int> tabel => jumlah baris dihapus (hanya yang > 0) */
    public array $rows = [];

    public int $persons = 0;

    public int $users = 0;

    /** Akun yang tetap ada karena masih anggota yayasan lain atau superadmin. */
    public int $keptUsers = 0;

    public function add(string $table, int $count): void
    {
        if ($count > 0) {
            $this->rows[$table] = ($this->rows[$table] ?? 0) + $count;
        }
    }

    public function totalRows(): int
    {
        return array_sum($this->rows);
    }
}
