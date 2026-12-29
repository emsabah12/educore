<?php

namespace Modules\Partner\Contracts;

use Closure;

/**
 * Registri PartnerCustomers per jenis usaha; modul usaha mendaftar saat boot.
 */
final class PartnerCustomerRegistry
{
    /** @var array<string, Closure(): PartnerCustomers> */
    private array $resolvers = [];

    /**
     * @param  string  $kind  jenis usaha, mis. PartnerUnits::LAUNDRY
     * @param  Closure(): PartnerCustomers  $resolver
     */
    public function register(string $kind, Closure $resolver): self
    {
        $this->resolvers[$kind] = $resolver;

        return $this;
    }

    public function find(string $kind): ?PartnerCustomers
    {
        return isset($this->resolvers[$kind]) ? ($this->resolvers[$kind])() : null;
    }
}
