<?php

namespace Modules\Partner\Contracts;

use Closure;

/**
 * Registri "usaha ini masih dipakai siapa" (PRD-015 §5 butir 1). Modul usaha mendaftarkan penghitungnya saat boot,
 * sehingga Mitra bisa menolak penonaktifan tanpa mengenal modul usaha itu.
 */
final class PartnerUsages
{
    /** @var array<string, array{label: string, count: Closure(string, string, string|null): int}> */
    private array $counters = [];

    /**
     * @param  string  $kind  jenis usaha, mis. PartnerUnits::LAUNDRY
     * @param  string  $label  mis. "peserta laundry"
     * @param  Closure(string $tenantId, string $partnerId, string|null $organizationId): int  $count  null = semua lembaga
     */
    public function register(string $kind, string $label, Closure $count): self
    {
        $this->counters[$kind] = ['label' => $label, 'count' => $count];

        return $this;
    }

    /**
     * Uraian pemakaian, mis. "12 peserta laundry"; null bila tidak dipakai.
     *
     * @param  string|null  $kind  null = semua jenis usaha
     */
    public function describe(string $tenantId, string $partnerId, ?string $kind = null, ?string $organizationId = null): ?string
    {
        $parts = [];

        foreach ($this->counters as $key => $counter) {
            $count = $kind === null || $kind === $key ? ($counter['count'])($tenantId, $partnerId, $organizationId) : 0;

            if ($count > 0) {
                $parts[] = "{$count} {$counter['label']}";
            }
        }

        return $parts === [] ? null : implode(' dan ', $parts);
    }
}
