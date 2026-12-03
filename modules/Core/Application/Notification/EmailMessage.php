<?php

namespace Modules\Core\Application\Notification;

/**
 * Isi satu email notifikasi (PRD-010 DM-15). Sengaja ringkas: tanpa data pribadi sensitif (keperluan, kronologi,
 * alasan); rinciannya dibuka lewat tombol ke aplikasi.
 */
final readonly class EmailMessage
{
    /**
     * @param  list<string>  $lines
     * @param  string  $path  alamat di aplikasi, mis. /asrama/izin?tab=menunggu
     */
    public function __construct(
        public string $subject,
        public array $lines,
        public string $actionLabel,
        public string $path,
    ) {}
}
