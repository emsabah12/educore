<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Modules\Core\Application\Notification\PushDevices;
use Modules\Core\Application\Notification\PushEndpoint;
use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\PushResult;
use Modules\Core\Domain\Identity\User;

/**
 * Pengaturan → Notifikasi: nyalakan, matikan, dan uji push per perangkat (PRD-016 NT-1).
 */
final class PushDeviceController
{
    private const COOKIE_MINUTES = 60 * 24 * 400;

    public function __construct(
        private readonly PushDevices $devices,
        private readonly PushGateway $gateway,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        if ($this->gateway->publicKey() === null) {
            return back()->withErrors(['push' => 'Notifikasi HP belum diatur di server. Hubungi admin.']);
        }

        $endpoint = $request->input('endpoint');
        $publicKey = $request->input('public_key');
        $authToken = $request->input('auth_token');

        // Data ini dibuat browser, bukan diketik orang; satu pesan umum sudah cukup.
        if (! is_string($endpoint) || strlen($endpoint) > 2000 || ! PushEndpoint::allowed($endpoint)
            || ! is_string($publicKey) || preg_match('/\A[A-Za-z0-9_-]{87}\z/', $publicKey) !== 1
            || ! is_string($authToken) || preg_match('/\A[A-Za-z0-9_-]{22}\z/', $authToken) !== 1) {
            return back()->withErrors(['push' => 'Browser ini memakai layanan push yang belum didukung. Coba Chrome, Edge, Firefox, atau Safari versi terbaru.']);
        }

        $id = $this->devices->register($this->user($request)->id, $endpoint, $publicKey, $authToken, (string) $request->userAgent());
        Cookie::queue(PushDevices::COOKIE, $id, self::COOKIE_MINUTES);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notifikasi aktif di perangkat ini.']);

        return back();
    }

    public function destroy(Request $request, string $device): RedirectResponse
    {
        abort_unless($this->devices->remove($this->user($request)->id, $device), 404);

        if ($request->cookie(PushDevices::COOKIE) === $device) {
            Cookie::queue(Cookie::forget(PushDevices::COOKIE));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notifikasi di perangkat itu dimatikan.']);

        return back();
    }

    /** Kirim uji ke perangkat ini, langsung tanpa antrean supaya hasilnya segera terlihat. */
    public function test(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $cookie = $request->cookie(PushDevices::COOKIE);
        $device = $this->devices->find($user->id, is_string($cookie) ? $cookie : null);

        if ($device === null) {
            return back()->withErrors(['push' => 'Notifikasi belum aktif di perangkat ini. Aktifkan dulu, lalu coba lagi.']);
        }

        $result = $this->gateway->send($device->endpoint, $device->public_key, $device->auth_token, [
            'title' => 'Uji notifikasi Educore',
            'body' => 'Notifikasi di perangkat ini sudah berfungsi.',
            'url' => '/notifikasi',
            'tag' => 'uji',
        ]);

        if ($result === PushResult::Gone) {
            $this->devices->remove($user->id, $device->id);
            Cookie::queue(Cookie::forget(PushDevices::COOKIE));

            return back()->withErrors(['push' => 'Izin notifikasi perangkat ini sudah tidak berlaku. Aktifkan lagi.']);
        }

        if ($result === PushResult::Failed) {
            return back()->withErrors(['push' => 'Notifikasi uji gagal dikirim. Coba lagi beberapa saat; bila tetap gagal, hubungi admin.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notifikasi uji dikirim. Biasanya muncul dalam beberapa detik.']);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
