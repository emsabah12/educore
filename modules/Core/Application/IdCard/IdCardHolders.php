<?php

namespace Modules\Core\Application\IdCard;

use Closure;

/**
 * Registri pemegang kartu per jenis (PRD-012 KT-2): Akademik mendaftarkan SISWA, HR mendaftarkan PEGAWAI.
 * Dipakai halaman cek keaslian publik untuk menentukan apakah pemegang masih terdaftar di lembaga kartu itu,
 * tanpa Core bergantung pada modul.
 *
 * @phpstan-type Holder array{active: bool, detail_label: string, detail: string|null}
 */
final class IdCardHolders
{
    /** @var array<string, Closure(string, string, string): (array{active: bool, detail_label: string, detail: string|null}|null)> */
    private array $resolvers = [];

    /**
     * @param  Closure(string, string, string): (array{active: bool, detail_label: string, detail: string|null}|null)  $resolver
     *                                                                                                                            (yayasan, keanggotaan, lembaga) → data pemegang atau null bila bukan pemegang jenis ini
     */
    public function register(string $kind, Closure $resolver): self
    {
        $this->resolvers[$kind] = $resolver;

        return $this;
    }

    /**
     * @return array{active: bool, detail_label: string, detail: string|null}|null
     */
    public function resolve(string $kind, string $tenantId, string $membershipId, string $organizationId): ?array
    {
        $resolver = $this->resolvers[$kind] ?? null;

        return $resolver === null ? null : $resolver($tenantId, $membershipId, $organizationId);
    }
}
