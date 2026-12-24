<?php

namespace Modules\Inventory\Application\Writeoff;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Inventory\Application\Damage\DamagePhotoStore;
use Modules\Inventory\Domain\InventoryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lampiran pengajuan penghapusan (PRD-013 §11.1, OD-IV-36, IV-7b): 0–3 file. Foto (JPG/PNG/WebP) diperiksa & disimpan
 * ulang JPEG tanpa EXIF lewat DamagePhotoStore; PDF diperiksa dari isi file dan disimpan apa adanya. Disk privat,
 * keluar hanya lewat controller sesudah hak lihat dicek.
 */
final class WriteoffFileStore
{
    public const MAX_FILES = 3;

    public const MAX_KILOBYTES = 5 * 1024;

    public function __construct(
        private readonly DamagePhotoStore $photos,
    ) {}

    /**
     * Periksa semua lampiran sebelum transaksi.
     *
     * @param  list<mixed>  $files
     * @return list<UploadedFile>
     *
     * @throws InventoryException
     */
    public function check(array $files): array
    {
        $uploads = array_values(array_filter($files, fn (mixed $file): bool => $file instanceof UploadedFile));

        if (count($uploads) !== count($files)) {
            throw InventoryException::make('files', 'Lampiran gagal diunggah. Coba unggah ulang.');
        }

        if (count($uploads) > self::MAX_FILES) {
            throw InventoryException::make('files', 'Paling banyak '.self::MAX_FILES.' lampiran.');
        }

        foreach ($uploads as $index => $file) {
            $field = 'files.'.$index;

            if (self::isPdf($file)) {
                if ((int) $file->getSize() > self::MAX_KILOBYTES * 1024) {
                    throw InventoryException::make($field, 'Ukuran lampiran maksimal 5 MB.');
                }

                continue;
            }

            try {
                $this->photos->check($file, $field);
            } catch (InventoryException) {
                throw InventoryException::make($field, 'Lampiran harus foto JPG/PNG/WebP atau PDF, maksimal 5 MB.');
            }
        }

        return $uploads;
    }

    /**
     * @return array{path: string, mime: string, size: int, name: string}
     *
     * @throws InventoryException
     */
    public function store(string $tenantId, UploadedFile $file, string $field): array
    {
        $name = self::displayName($file);

        if (self::isPdf($file)) {
            $path = "tenants/{$tenantId}/inventory/writeoff/".Str::uuid7().'.pdf';
            $content = (string) file_get_contents((string) $file->getRealPath());

            if (! Storage::disk('local')->put($path, $content)) {
                throw InventoryException::make($field, 'Lampiran gagal disimpan di server. Coba lagi atau hubungi admin.');
            }

            return ['path' => $path, 'mime' => 'application/pdf', 'size' => strlen($content), 'name' => $name];
        }

        return $this->photos->store($tenantId, $file, $field, 'writeoff') + ['name' => $name];
    }

    public function delete(string $path): void
    {
        Storage::disk('local')->delete($path);
    }

    public function response(string $path, string $mime, string $name): ?Response
    {
        if ($mime !== 'application/pdf') {
            return $this->photos->response($path, $mime);
        }

        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        return response((string) Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"',
        ]);
    }

    private static function isPdf(UploadedFile $file): bool
    {
        $real = $file->getRealPath();

        return $real !== false && $file->isValid() && (new \finfo(FILEINFO_MIME_TYPE))->file($real) === 'application/pdf';
    }

    /** Nama file untuk ditampilkan: tanpa jalur & karakter aneh, maks. 150. */
    private static function displayName(UploadedFile $file): string
    {
        $name = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', basename($file->getClientOriginalName())));

        return mb_substr($name === '' ? 'lampiran' : $name, 0, 150);
    }
}
