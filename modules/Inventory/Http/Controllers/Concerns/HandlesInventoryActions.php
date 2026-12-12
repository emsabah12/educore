<?php

namespace Modules\Inventory\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Inventory\Domain\InventoryException;

/**
 * Bantuan bersama controller Sarpras: yayasan aktif, petugas, pesan sukses, dan pelanggaran aturan sebagai pesan di
 * isian form terkait (bukan galat 500).
 */
trait HandlesInventoryActions
{
    private function tenantId(): string
    {
        return app(TenantContext::class)->require()->tenantId;
    }

    private function actorId(): string
    {
        return app(TenantContext::class)->require()->membershipId;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action, ?string $errorBag = null): mixed
    {
        try {
            return $action();
        } catch (InventoryException $exception) {
            $error = ValidationException::withMessages([$exception->field => $exception->getMessage()]);

            throw $errorBag === null ? $error : $error->errorBag($errorBag);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
