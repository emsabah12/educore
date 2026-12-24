<?php

namespace Modules\Inventory\Domain\Writeoff;

/**
 * Status pengajuan penghapusan (PRD-013 §11.1): Diajukan → (Menunggu persetujuan Yayasan) → Disetujui; atau Ditolak /
 * Dibatalkan.
 */
enum WriteoffStatus: string
{
    case Submitted = 'DIAJUKAN';
    case AwaitingFoundation = 'MENUNGGU_YAYASAN';
    case Approved = 'DISETUJUI';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Menunggu persetujuan',
            self::AwaitingFoundation => 'Menunggu persetujuan Yayasan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Submitted || $this === self::AwaitingFoundation;
    }
}
