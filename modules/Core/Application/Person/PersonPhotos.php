<?php

namespace Modules\Core\Application\Person;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Person\Exceptions\PersonPhotoException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto orang (PRD-012 KT-1 §3.1): satu foto per orang, dipakai bersama siswa & pegawai.
 *
 * Halaman memotong (3:4) & memperkecil foto di peramban lalu mengirim JPEG ±60 KB. Server tetap memeriksa isi
 * file dan, bila ekstensi GD ada, menyimpan ulang sebagai JPEG 600 × 800 (potong tengah 3:4) — ini juga
 * membuang metadata (EXIF/GPS) dari foto yang tidak lewat halaman. Berkas di disk privat `local`, keluar hanya
 * lewat controller modul setelah izin dicek. Pemanggil (modul) wajib memeriksa izin sebelum memanggil.
 */
final class PersonPhotos
{
    public const MAX_KILOBYTES = 2048;

    public const MIN_SIDE = 150;

    public const MAX_SIDE = 4000;

    public const WIDTH = 600;

    public const HEIGHT = 800;

    /** Jenis yang diterima (dibaca dari isi file) → ekstensi simpan bila tanpa GD. */
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Alamat versi foto (cap waktu ganti terakhir) atau null bila belum ada foto.
     */
    public function version(string $tenantId, string $membershipId): ?string
    {
        $row = $this->personRow($tenantId, $membershipId);

        if ($row === null || ! is_string($row->photo_path) || $row->photo_updated_at === null) {
            return null;
        }

        return (string) strtotime((string) $row->photo_updated_at);
    }

    /**
     * Versi foto banyak keanggotaan sekaligus (halaman unggah massal): membership_id → versi.
     *
     * @param  list<string>  $membershipIds
     * @return array<string, string>
     */
    public function versions(string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $result = [];

        foreach (array_chunk($membershipIds, 1000) as $chunk) {
            $rows = DB::table('memberships as m')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->where('m.tenant_id', $tenantId)
                ->whereIn('m.id', $chunk)
                ->whereNotNull('p.photo_path')
                ->get(['m.id', 'p.photo_updated_at']);

            foreach ($rows as $row) {
                $result[(string) $row->id] = (string) strtotime((string) $row->photo_updated_at);
            }
        }

        return $result;
    }

    /**
     * Simpan/ganti foto orang pemilik keanggotaan ini.
     *
     * @throws PersonPhotoException
     */
    public function store(string $tenantId, string $membershipId, UploadedFile $file, ?string $organizationId = null): void
    {
        $row = $this->personRow($tenantId, $membershipId);

        if ($row === null) {
            throw new PersonPhotoException('Data orang tidak ditemukan.');
        }

        [$content, $extension] = $this->prepare($file);
        $path = "tenants/{$tenantId}/core/person-photos/".Str::uuid7().'.'.$extension;

        if (! $this->disk()->put($path, $content)) {
            throw new PersonPhotoException('Foto gagal disimpan di server. Coba lagi atau hubungi admin.');
        }

        $oldPath = DB::transaction(function () use ($row, $path, $tenantId, $membershipId, $organizationId): ?string {
            $locked = DB::table('persons')->where('id', $row->person_id)->lockForUpdate()->first(['photo_path']);
            DB::table('persons')->where('id', $row->person_id)->update([
                'photo_path' => $path,
                'photo_updated_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                AuditAction::PERSON_PHOTO_UPDATED,
                AuditAction::SUBJECT_MEMBERSHIP,
                $membershipId,
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return $locked !== null && is_string($locked->photo_path) ? $locked->photo_path : null;
        });

        if ($oldPath !== null && $oldPath !== $path) {
            $this->disk()->delete($oldPath);
        }
    }

    /**
     * Hapus foto orang pemilik keanggotaan ini (tidak apa-apa bila memang belum ada).
     */
    public function remove(string $tenantId, string $membershipId, ?string $organizationId = null): void
    {
        $row = $this->personRow($tenantId, $membershipId);

        if ($row === null || ! is_string($row->photo_path)) {
            return;
        }

        $oldPath = DB::transaction(function () use ($row, $tenantId, $membershipId, $organizationId): ?string {
            $locked = DB::table('persons')->where('id', $row->person_id)->lockForUpdate()->first(['photo_path']);
            DB::table('persons')->where('id', $row->person_id)->update([
                'photo_path' => null,
                'photo_updated_at' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(
                AuditAction::PERSON_PHOTO_REMOVED,
                AuditAction::SUBJECT_MEMBERSHIP,
                $membershipId,
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return $locked !== null && is_string($locked->photo_path) ? $locked->photo_path : null;
        });

        if ($oldPath !== null) {
            $this->disk()->delete($oldPath);
        }
    }

    /**
     * Isi foto untuk dikirim ke peramban (pemanggil sudah memeriksa izin), atau null bila tidak ada.
     */
    public function response(string $tenantId, string $membershipId): ?Response
    {
        $row = $this->personRow($tenantId, $membershipId);

        if ($row === null || ! is_string($row->photo_path) || ! $this->disk()->exists($row->photo_path)) {
            return null;
        }

        $content = (string) $this->disk()->get($row->photo_path);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);

        return response($content, 200, [
            'Content-Type' => array_key_exists($mime, self::TYPES) ? $mime : 'application/octet-stream',
            // Alamat foto memuat versi (?v=…): aman disimpan di peramban pengguna ini saja.
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="foto.jpg"',
        ]);
    }

    /**
     * Periksa isi file; dengan GD: potong tengah 3:4, perkecil ke 600 × 800, simpan ulang JPEG (tanpa metadata).
     *
     * @return array{0: string, 1: string} [isi, ekstensi]
     */
    private function prepare(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new PersonPhotoException('Foto gagal diunggah. Coba unggah ulang.');
        }

        $realPath = $file->getRealPath();
        $size = (int) $file->getSize();

        if ($realPath === false || $size <= 0 || $size > self::MAX_KILOBYTES * 1024) {
            throw new PersonPhotoException('Ukuran foto maksimal 2 MB.');
        }

        // Jenis file dari ISI file (bukan nama/header kiriman peramban).
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);

        if (! array_key_exists($mime, self::TYPES)) {
            throw new PersonPhotoException('Foto harus berupa gambar JPG, PNG, atau WEBP.');
        }

        $info = @getimagesize($realPath);

        if ($info === false) {
            throw new PersonPhotoException('File foto rusak atau tidak bisa dibaca.');
        }

        [$width, $height] = $info;

        if (min($width, $height) < self::MIN_SIDE || max($width, $height) > self::MAX_SIDE) {
            throw new PersonPhotoException('Ukuran gambar harus antara '.self::MIN_SIDE.' dan '.self::MAX_SIDE.' piksel.');
        }

        $content = (string) file_get_contents($realPath);

        if (! function_exists('imagecreatefromstring')) {
            return [$content, self::TYPES[$mime]];
        }

        return [$this->reencode($content, $width, $height), 'jpg'];
    }

    private function reencode(string $content, int $width, int $height): string
    {
        $source = @imagecreatefromstring($content);

        if ($source === false) {
            throw new PersonPhotoException('File foto rusak atau tidak bisa dibaca.');
        }

        // Potong tengah ke rasio 3:4.
        if ($width * 4 > $height * 3) {
            $cropHeight = $height;
            $cropWidth = (int) round($height * 3 / 4);
        } else {
            $cropWidth = $width;
            $cropHeight = (int) round($width * 4 / 3);
        }

        $x = intdiv($width - $cropWidth, 2);
        $y = intdiv($height - $cropHeight, 2);
        $targetWidth = min(self::WIDTH, $cropWidth);
        $targetHeight = (int) round($targetWidth * 4 / 3);

        $target = imagecreatetruecolor(max(1, $targetWidth), max(1, $targetHeight));
        // Latar putih untuk PNG/WEBP transparan.
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, $x, $y, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($target, null, 85);
        $jpeg = (string) ob_get_clean();

        return $jpeg;
    }

    /**
     * @return object{person_id: string, photo_path: string|null, photo_updated_at: string|null}|null
     */
    private function personRow(string $tenantId, string $membershipId): ?object
    {
        if (! Str::isUuid($membershipId)) {
            return null;
        }

        /** @var object{person_id: string, photo_path: string|null, photo_updated_at: string|null}|null */
        return DB::table('memberships as m')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('m.tenant_id', $tenantId)
            ->where('m.id', $membershipId)
            ->first(['m.person_id', 'p.photo_path', 'p.photo_updated_at']);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
