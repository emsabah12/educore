<?php

namespace Modules\Academic\Contracts;

use Closure;

/**
 * Siapa siswa yang sedang tinggal di asrama (PRD-002 §29.1). Academic tidak boleh mengenal modul Dormitory (ADR-001),
 * jadi Dormitory yang mendaftarkan penyedianya. Tanpa penyedia = tidak ada yang tercatat di asrama.
 */
final class DormitoryResidency
{
    /** @var (Closure(string, list<string>): list<string>)|null */
    private ?Closure $provider = null;

    /**
     * @param  Closure(string $tenantId, list<string> $membershipIds): list<string>  $provider  keanggotaan yang tinggal di asrama hari ini
     */
    public function provideUsing(Closure $provider): void
    {
        $this->provider = $provider;
    }

    /**
     * @param  list<string>  $membershipIds
     * @return array<string, true>
     */
    public function among(string $tenantId, array $membershipIds): array
    {
        return $this->provider === null || $membershipIds === [] ? [] : array_fill_keys(($this->provider)($tenantId, $membershipIds), true);
    }
}
