<?php

namespace Modules\Core\Application\IdCard;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\IdCard\IdCardException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Desain kartu unggahan sendiri (PRD-012 KT-2, OD-KT-5): per lembaga & jenis kartu, latar depan (dan belakang
 * opsional) berupa gambar lanskap 85,6 × 54 mm. Sistem hanya menentukan letak isian di atasnya. Pemanggil
 * (modul) wajib memeriksa izin.
 *
 * @phpstan-type Design array{front: string|null, back: string|null, text_color: string}
 */
final class IdCardDesigns
{
    public const MAX_KILOBYTES = 2048;

    /** Lebar minimal (≈ 180 dpi); disarankan 1011 × 638 px (300 dpi). */
    public const MIN_WIDTH = 600;

    /** Rasio kartu KTP 85,6 : 54. */
    public const RATIO = 85.6 / 54;

    public const TEXT_COLORS = ['GELAP' => 'Gelap', 'PUTIH' => 'Putih'];

    public const SIDES = ['depan' => 'front_path', 'belakang' => 'back_path'];

    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Desain lembaga ini: versi gambar (untuk alamat ?v=) atau null bila tidak ada.
     *
     * @return array{front: string|null, back: string|null, text_color: string}
     */
    public function find(string $tenantId, string $organizationId, string $kind): array
    {
        $row = DB::table('id_card_designs')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('kind', $kind)
            ->first(['front_path', 'back_path', 'text_color', 'updated_at']);

        if ($row === null) {
            return ['front' => null, 'back' => null, 'text_color' => 'GELAP'];
        }

        $version = (string) strtotime((string) $row->updated_at);

        return [
            'front' => is_string($row->front_path) ? $version : null,
            'back' => is_string($row->back_path) ? $version : null,
            'text_color' => (string) $row->text_color,
        ];
    }

    /**
     * Simpan desain: gambar baru menggantikan yang lama; `remove*` menghapusnya.
     *
     * @throws IdCardException
     */
    public function save(
        string $tenantId,
        string $organizationId,
        string $kind,
        ?UploadedFile $front,
        ?UploadedFile $back,
        bool $removeFront,
        bool $removeBack,
        string $textColor,
    ): void {
        if (! IdCardKind::isValid($kind)) {
            throw new IdCardException('kind', 'Jenis kartu tidak dikenal.');
        }

        if (! array_key_exists($textColor, self::TEXT_COLORS)) {
            throw new IdCardException('text_color', 'Pilih warna teks gelap atau putih.');
        }

        $newFront = $front === null ? null : $this->store($tenantId, $front, 'front');
        $newBack = $back === null ? null : $this->store($tenantId, $back, 'back');

        $obsolete = DB::transaction(function () use ($tenantId, $organizationId, $kind, $newFront, $newBack, $removeFront, $removeBack, $textColor): array {
            $current = DB::table('id_card_designs')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organizationId)
                ->where('kind', $kind)
                ->lockForUpdate()
                ->first(['id', 'front_path', 'back_path', 'text_color']);

            $oldFront = $current !== null && is_string($current->front_path) ? $current->front_path : null;
            $oldBack = $current !== null && is_string($current->back_path) ? $current->back_path : null;
            $frontPath = $newFront ?? ($removeFront ? null : $oldFront);
            $backPath = $newBack ?? ($removeBack ? null : $oldBack);

            if ($current === null) {
                DB::table('id_card_designs')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'kind' => $kind,
                    'front_path' => $frontPath,
                    'back_path' => $backPath,
                    'text_color' => $textColor,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('id_card_designs')->where('id', $current->id)->update([
                    'front_path' => $frontPath,
                    'back_path' => $backPath,
                    'text_color' => $textColor,
                    'updated_at' => now(),
                ]);
            }

            $this->audit->record(
                AuditAction::ID_CARD_DESIGN_SAVED,
                AuditLogger::SUBJECT_ORGANIZATION,
                $organizationId,
                [
                    'jenis' => $kind,
                    'depan' => $frontPath === null ? 'tidak ada' : ($newFront !== null ? 'diganti' : 'tetap'),
                    'belakang' => $backPath === null ? 'tidak ada' : ($newBack !== null ? 'diganti' : 'tetap'),
                    'warna_teks' => self::TEXT_COLORS[$textColor],
                ],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return array_values(array_filter([
                $oldFront !== $frontPath ? $oldFront : null,
                $oldBack !== $backPath ? $oldBack : null,
            ]));
        });

        foreach ($obsolete as $path) {
            $this->disk()->delete($path);
        }
    }

    /**
     * Gambar desain untuk peramban (pemanggil sudah memeriksa izin), atau null.
     */
    public function response(string $tenantId, string $organizationId, string $kind, string $side): ?Response
    {
        $column = self::SIDES[$side] ?? null;

        if ($column === null) {
            return null;
        }

        $path = DB::table('id_card_designs')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('kind', $kind)
            ->value($column);

        if (! is_string($path) || ! $this->disk()->exists($path)) {
            return null;
        }

        $content = (string) $this->disk()->get($path);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);

        return response($content, 200, [
            'Content-Type' => array_key_exists($mime, self::TYPES) ? $mime : 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function store(string $tenantId, UploadedFile $file, string $field): string
    {
        if (! $file->isValid()) {
            throw new IdCardException($field, 'Gambar desain gagal diunggah. Coba unggah ulang.');
        }

        $realPath = $file->getRealPath();
        $size = (int) $file->getSize();

        if ($realPath === false || $size <= 0 || $size > self::MAX_KILOBYTES * 1024) {
            throw new IdCardException($field, 'Ukuran gambar desain maksimal 2 MB.');
        }

        // Jenis file dari ISI file (bukan nama/header kiriman peramban).
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);

        if (! array_key_exists($mime, self::TYPES)) {
            throw new IdCardException($field, 'Desain harus berupa gambar PNG atau JPG.');
        }

        $info = @getimagesize($realPath);

        if ($info === false) {
            throw new IdCardException($field, 'Gambar desain rusak atau tidak bisa dibaca.');
        }

        [$width, $height] = $info;

        if ($width < self::MIN_WIDTH) {
            throw new IdCardException($field, 'Lebar gambar desain minimal '.self::MIN_WIDTH.' piksel (disarankan 1011 × 638 piksel).');
        }

        // Lanskap seukuran kartu KTP; toleransi ±4% supaya ekspor dari aplikasi desain tetap diterima.
        $ratio = $width / max(1, $height);

        if (abs($ratio - self::RATIO) / self::RATIO > 0.04) {
            throw new IdCardException($field, "Ukuran desain harus lanskap 85,6 × 54 mm (mis. 1011 × 638 piksel). Gambar ini {$width} × {$height} piksel.");
        }

        $path = "tenants/{$tenantId}/core/id-card-designs/".Str::uuid7().'.'.self::TYPES[$mime];

        if (! $this->disk()->putFileAs(dirname($path), $file, basename($path))) {
            throw new IdCardException($field, 'Gambar desain gagal disimpan di server. Coba lagi atau hubungi admin.');
        }

        return $path;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
