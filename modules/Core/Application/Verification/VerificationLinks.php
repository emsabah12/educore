<?php

namespace Modules\Core\Application\Verification;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Alat bersama untuk dokumen ber-QR cek keaslian (UX-4a kuitansi/slip, PRD-010 DM-9b surat izin): tautan publik dari
 * APP_URL, gambar QR, dan penyamaran nama untuk halaman cek tanpa login.
 */
final class VerificationLinks
{
    /** Kode verifikasi: 32 heksadesimal acak (dibuat database). */
    public const TOKEN_PATTERN = '[0-9a-f]{32}';

    public static function isToken(string $token): bool
    {
        return preg_match('/^'.self::TOKEN_PATTERN.'$/', $token) === 1;
    }

    /**
     * Selalu dari APP_URL (bukan alamat yang sedang dipakai petugas, mis. IP jaringan lokal), agar QR yang tercetak
     * bisa dibuka dari mana saja.
     */
    public static function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * Gambar QR (SVG) sebuah tautan, sebagai data URI untuk <img> — tanpa skrip/HTML mentah di halaman.
     */
    public static function qrDataUri(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(160, 0), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($url));
    }

    /**
     * "Ahmad Fauzi" → "Ahm** Fau**"; kata ≤ 3 huruf → huruf pertama saja ("Ali" → "A**").
     */
    public static function maskName(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(function (string $word): string {
            $length = mb_strlen($word);
            $kept = $length <= 3 ? 1 : 3;

            return mb_substr($word, 0, $kept).str_repeat('*', max(1, $length - $kept));
        }, $words));
    }
}
