<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Notification\UserNotifications;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\TenantContext;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => fn (): ?array => $this->sharedUser($request),
            ],
            // Yayasan & lembaga kerja aktif; null di halaman tanpa konteks kerja (PRD-000 §6).
            // Dievaluasi saat halaman dirender, yaitu setelah middleware `work.context` berjalan.
            'context' => fn (): ?array => app(TenantContext::class)->get()?->toArray(),
            // Permission di lembaga kerja aktif; HANYA petunjuk untuk menampilkan menu.
            // Setiap aksi tetap dicek ulang di server (PRD-000 §7.1).
            'permissions' => fn (): array => app(AuthorizationService::class)->permissions(),
            // Angka di ikon lonceng (PRD-016 NT-1); null di halaman tanpa konteks kerja.
            'unreadNotifications' => function (): ?int {
                $context = app(TenantContext::class)->get();

                return $context === null ? null : app(UserNotifications::class)->unreadCount($context->membershipId);
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // UX-9: lebar menu samping hasil tarik tepi (px); null = lebar bawaan. Nilai di luar batas diabaikan.
            'sidebarWidth' => $this->sidebarWidth($request),
        ];
    }

    /** Batas lebar menu samping yang boleh disimpan (sama dengan batas di `ui/sidebar.tsx`). */
    public const SIDEBAR_WIDTH_MIN = 200;

    public const SIDEBAR_WIDTH_MAX = 360;

    private function sidebarWidth(Request $request): ?int
    {
        $value = $request->cookie('sidebar_width');

        if (! is_string($value) || ! ctype_digit($value)) {
            return null;
        }

        $width = (int) $value;

        return $width >= self::SIDEBAR_WIDTH_MIN && $width <= self::SIDEBAR_WIDTH_MAX ? $width : null;
    }

    /**
     * Data user yang dikirim ke browser. Daftar field dibuat eksplisit
     * (bukan seluruh model) supaya kolom sensitif tidak ikut terkirim.
     *
     * @return array{id: string, name: string, email: string|null, username: string|null, is_superadmin: bool, two_factor_enabled: bool}|null
     */
    private function sharedUser(Request $request): ?array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        // Nama milik Person (PRD-000 §5); dimuat eksplisit karena lazy loading dimatikan.
        $user->loadMissing('person');

        return [
            'id' => $user->id,
            'name' => $user->person->name,
            'email' => $user->email,
            'username' => $user->username,
            'is_superadmin' => $user->is_superadmin,
            'two_factor_enabled' => $user->hasEnabledTwoFactorAuthentication(),
        ];
    }
}
