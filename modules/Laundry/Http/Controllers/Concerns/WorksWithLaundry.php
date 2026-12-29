<?php

namespace Modules\Laundry\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Domain\LaundryException;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Bantuan bersama halaman Laundry petugas: lembaga sesuai cakupan, cek izin per lembaga, pesan aturan ke isian form.
 */
trait WorksWithLaundry
{
    /**
     * Lembaga dalam cakupan pengguna yang punya usaha laundry (aktif maupun riwayatnya), urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    private function organizations(string $permission = LaundryAccess::VIEW): array
    {
        $ids = array_intersect(
            app(AuthorizationService::class)->visibleNodeIds($permission),
            app(PartnerUnits::class)->organizationIds($this->tenantId(), PartnerUnits::LAUNDRY),
        );
        $options = [];

        foreach (Organization::query()->whereIn('id', $ids)->orderBy('name')->get() as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    /** Di luar cakupan lihat → 404 (keberadaannya tidak dibocorkan); terlihat tetapi tanpa izin kelola → 403. */
    private function authorizeManageAt(string $organizationId): void
    {
        $this->authorizeAt($organizationId, LaundryAccess::MANAGE);
    }

    private function authorizeAt(string $organizationId, string $permission): void
    {
        $authorization = app(AuthorizationService::class);

        abort_unless(Str::isUuid($organizationId) && $authorization->allows(LaundryAccess::VIEW, $organizationId), 404);
        abort_unless($authorization->allows($permission, $organizationId), 403);
    }

    /**
     * Nilai dari alamat bila termasuk pilihan; selain itu bawaannya.
     *
     * @param  list<string>  $allowed
     */
    private function choose(array $allowed, mixed $value, ?string $default = null): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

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
    private function attempt(callable $action, string $errorBag): mixed
    {
        try {
            return $action();
        } catch (LaundryException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag($errorBag);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
