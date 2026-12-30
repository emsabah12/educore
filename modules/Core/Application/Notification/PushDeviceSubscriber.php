<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Modules\Core\Domain\Identity\User;

/**
 * Keluar akun → perangkat ini berhenti menerima push akun tersebut (PRD-016 §3). Masuk dengan akun lain di perangkat
 * yang sama → akun sebelumnya juga berhenti, misalnya bila sesinya habis tanpa sempat keluar.
 */
final class PushDeviceSubscriber
{
    public function __construct(private readonly PushDevices $devices) {}

    public function handleLogout(Logout $event): void
    {
        $id = $this->deviceId();

        if ($id !== null && $event->user instanceof User) {
            $this->devices->remove($event->user->id, $id);
            Cookie::queue(Cookie::forget(PushDevices::COOKIE));
        }
    }

    public function handleLogin(Login $event): void
    {
        $id = $this->deviceId();

        if ($id !== null && $event->user instanceof User) {
            $this->devices->releaseUnlessOwnedBy($id, $event->user->id);
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(): array
    {
        return [Login::class => 'handleLogin', Logout::class => 'handleLogout'];
    }

    private function deviceId(): ?string
    {
        $id = request()->cookie(PushDevices::COOKIE);

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }
}
