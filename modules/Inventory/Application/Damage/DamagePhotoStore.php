<?php

namespace Modules\Inventory\Application\Damage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\InventoryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto laporan kerusakan (PRD-013 §10.1, IV-6a [ASUMSI]): JPG/PNG/WebP maks. 5 MB, jenis dibaca dari ISI file.
 * Disimpan di disk privat `local` dengan path acak `tenants/{yayasan}/inventory/damage/{acak}.{ext}`; tidak ada URL
 * publik — foto keluar lewat controller sesudah hak lihat dicek.
 *
 * Halaman sudah memperkecil foto di peramban (sisi terpanjang 1600 px). Bila ekstensi GD ada, server menyimpan
 * ulang sebagai JPEG (sisi terpanjang maks. 1600 px): ini membuang metadata EXIF termasuk lokasi GPS foto HP,
 * supaya laporan tidak ikut menyimpan data pribadi yang tidak diminta. Pola PersonPhotos (PRD-012 KT-1).
 */
final class DamagePhotoStore
{
    public const MAX_KILOBYTES = 5 * 1024;

    public const MAX_SIDE = 1600;

    /** Batas piksel sebelum diolah GD (menjaga memori server). */
    private const MAX_PIXELS = 30_000_000;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * Periksa foto unggahan tanpa menyimpan (dipakai sebelum transaksi).
     *
     * @throws InventoryException
     */
    public function check(UploadedFile $file, string $field): void
    {
        if (! $file->isValid()) {
            throw InventoryException::make($field, 'Foto gagal diunggah. Coba unggah ulang.');
        }

        $realPath = $file->getRealPath();
        $size = (int) $file->getSize();

        if ($realPath === false || $size <= 0 || $size > self::MAX_KILOBYTES * 1024) {
            throw InventoryException::make($field, 'Ukuran foto maksimal '.(self::MAX_KILOBYTES / 1024).' MB.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);

        if (! array_key_exists($mime, self::TYPES)) {
            throw InventoryException::make($field, 'Foto harus berupa gambar JPG, PNG, atau WebP.');
        }

        $info = @getimagesize($realPath);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw InventoryException::make($field, 'File foto rusak atau tidak bisa dibaca.');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw InventoryException::make($field, 'Resolusi foto terlalu besar. Perkecil dulu atau pakai kamera HP biasa.');
        }
    }

    /**
     * Simpan foto yang sudah lolos `check`; kembalikan path, jenis, dan ukuran yang tersimpan. `$folder` dipakai juga
     * untuk lampiran penghapusan (IV-7b).
     *
     * @return array{path: string, mime: string, size: int}
     *
     * @throws InventoryException
     */
    public function store(string $tenantId, UploadedFile $file, string $field, string $folder = 'damage'): array
    {
        $realPath = (string) $file->getRealPath();
        $content = (string) file_get_contents($realPath);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);

        if (function_exists('imagecreatefromstring')) {
            $content = $this->reencode($content, $mime, $field);
            $mime = 'image/jpeg';
        }

        $path = "tenants/{$tenantId}/inventory/{$folder}/".Str::uuid7().'.'.self::TYPES[$mime];

        if (! $this->disk()->put($path, $content)) {
            throw InventoryException::make($field, 'Foto gagal disimpan di server. Coba lagi atau hubungi admin.');
        }

        return ['path' => $path, 'mime' => $mime, 'size' => strlen($content)];
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }

    /**
     * Isi foto untuk peramban (pemanggil sudah memeriksa hak lihat), atau null bila filenya hilang.
     */
    public function response(string $path, string $mime): ?Response
    {
        if (! $this->disk()->exists($path)) {
            return null;
        }

        return response((string) $this->disk()->get($path), 200, [
            'Content-Type' => array_key_exists($mime, self::TYPES) ? $mime : 'application/octet-stream',
            // Foto laporan tidak pernah berubah; cukup disimpan di peramban pengguna ini.
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="foto-kerusakan.'.(self::TYPES[$mime] ?? 'bin').'"',
        ]);
    }

    /**
     * Perkecil (sisi terpanjang ≤ 1600 px), ikuti arah EXIF untuk JPEG, simpan ulang JPEG tanpa metadata.
     *
     * @throws InventoryException
     */
    private function reencode(string $content, string $mime, string $field): string
    {
        $source = @imagecreatefromstring($content);

        if ($source === false) {
            throw InventoryException::make($field, 'File foto rusak atau tidak bisa dibaca.');
        }

        $source = $this->orient($source, $content, $mime);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        // Latar putih untuk PNG/WebP transparan.
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($source);

        ob_start();
        imagejpeg($target, null, 82);
        imagedestroy($target);

        return (string) ob_get_clean();
    }

    /**
     * Foto HP yang diunggah tanpa lewat halaman bisa miring: putar sesuai tag EXIF Orientation (bila ekstensi exif ada).
     */
    private function orient(\GdImage $image, string $content, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($content));
        $angle = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
