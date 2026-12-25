<?php

namespace Modules\Inventory\Domain\OwnershipTransfer;

/** Status pengajuan pindah kepemilikan (PRD-013 §16.1): Diajukan → Diterima; atau Ditolak / Dibatalkan. */
enum OwnershipTransferStatus: string
{
    case Submitted = 'DIAJUKAN';
    case Accepted = 'DITERIMA';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Menunggu diterima',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
