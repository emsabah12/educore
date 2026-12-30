<?php

namespace Modules\Core\Application\Notification;

/**
 * Alamat push dikirim oleh browser pengguna, lalu dihubungi server. Hanya layanan push browser yang dikenal yang
 * diterima, supaya orang tidak bisa menyuruh server menghubungi alamat lain (SSRF).
 */
final class PushEndpoint
{
    /** Chrome/Edge Android/Samsung/Opera/Brave, Firefox, Safari, Edge Windows. */
    private const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function allowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        foreach (self::HOSTS as $known) {
            if ($host === $known || str_ends_with($host, ".{$known}")) {
                return true;
            }
        }

        return false;
    }
}
