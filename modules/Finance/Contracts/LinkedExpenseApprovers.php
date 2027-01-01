<?php

namespace Modules\Finance\Contracts;

/**
 * Registri penyetuju pengajuan modul lain (PRD-004 §17, PRD-015 OD-MT-14). Modul pemilik sumber mendaftarkan izinnya
 * saat boot; pengajuan dari sumber itu lalu hanya disetujui pemegang izin tersebut, bukan pemegang izin persetujuan
 * pengeluaran umum. Sumber yang tidak didaftarkan memakai aturan umum.
 *
 * Pengajuan sumber terdaftar juga tidak boleh dibayar oleh orang yang menyetujuinya, dan bukti bayarnya wajib (MT-6).
 */
final class LinkedExpenseApprovers
{
    /** @var array<string, string> sumber → izin */
    private array $permissions = [];

    public function register(string $source, string $permission): self
    {
        $this->permissions[$source] = $permission;

        return $this;
    }

    public function permission(?string $source): ?string
    {
        return $source === null ? null : ($this->permissions[$source] ?? null);
    }

    /**
     * @return array<string, string> sumber → izin
     */
    public function all(): array
    {
        return $this->permissions;
    }
}
