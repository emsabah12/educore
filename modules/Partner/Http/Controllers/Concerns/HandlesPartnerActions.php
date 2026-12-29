<?php

namespace Modules\Partner\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Core\Application\Identity\IssuedPassword;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Partner\Domain\PartnerException;

/**
 * Bantuan bersama controller modul Mitra: konteks, pesan aturan ke isian form, toast, dan sandi sementara.
 */
trait HandlesPartnerActions
{
    private function tenantId(): string
    {
        return app(TenantContext::class)->require()->tenantId;
    }

    /** Membership pengguna yang sedang login. */
    private function actorId(): string
    {
        return app(TenantContext::class)->require()->membershipId;
    }

    private function sessionId(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->getId() : null;
    }

    private function text(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_string($value) ? $value : '';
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
        } catch (PartnerException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag($errorBag);
        }
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function done(string $message): RedirectResponse
    {
        $this->toast($message);

        return back();
    }

    /** Sandi sementara lewat flash: tampil sekali, tidak masuk props halaman maupun riwayat browser (PRD-000 §4.7). */
    private function withPassword(IssuedPassword $issued, string $message): RedirectResponse
    {
        Inertia::flash('issuedPassword', $issued->toFlash());

        return $this->done($message);
    }
}
