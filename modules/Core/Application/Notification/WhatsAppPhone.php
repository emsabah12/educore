<?php

namespace Modules\Core\Application\Notification;

/**
 * Nomor HP data orang → nomor WhatsApp internasional tanpa + (PRD-010 DM-16): 0812… / +62812… / 62812… → 62812….
 */
final class WhatsAppPhone
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^[1-9][0-9]{9,14}$/', $digits) === 1 ? $digits : null;
    }

    /** 6281234567890 → 0812••••7890 untuk ditampilkan. */
    public static function mask(string $phone): string
    {
        $local = str_starts_with($phone, '62') ? '0'.substr($phone, 2) : $phone;

        return substr($local, 0, 4).str_repeat('•', max(0, strlen($local) - 8)).substr($local, -4);
    }
}
