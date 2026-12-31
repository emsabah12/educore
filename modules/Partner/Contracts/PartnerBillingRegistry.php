<?php

namespace Modules\Partner\Contracts;

use Closure;

/**
 * Registri PartnerBillings per jenis usaha; modul usaha mendaftar saat boot.
 */
final class PartnerBillingRegistry
{
    /** @var array<string, Closure(): PartnerBillings> */
    private array $resolvers = [];

    /**
     * @param  string  $kind  jenis usaha, mis. PartnerUnits::LAUNDRY
     * @param  Closure(): PartnerBillings  $resolver
     */
    public function register(string $kind, Closure $resolver): self
    {
        $this->resolvers[$kind] = $resolver;

        return $this;
    }

    /**
     * @return list<PartnerBillings>
     */
    public function all(): array
    {
        return array_map(fn (Closure $resolver): PartnerBillings => $resolver(), array_values($this->resolvers));
    }
}
