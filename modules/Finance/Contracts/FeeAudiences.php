<?php

namespace Modules\Finance\Contracts;

use Closure;

/**
 * Registri sasaran jenis biaya khusus peserta. Modul usaha mendaftar saat boot; kuncinya disimpan di
 * `fn_fee_types.audience`.
 */
final class FeeAudiences
{
    public const LAUNDRY = 'LAUNDRY';

    /** @var array<string, Closure(): FeeAudience> */
    private array $audiences = [];

    /**
     * @param  Closure(): FeeAudience  $resolver
     */
    public function register(string $key, Closure $resolver): self
    {
        $this->audiences[$key] = $resolver;

        return $this;
    }

    public function find(?string $key): ?FeeAudience
    {
        return $key === null || ! isset($this->audiences[$key]) ? null : ($this->audiences[$key])();
    }
}
