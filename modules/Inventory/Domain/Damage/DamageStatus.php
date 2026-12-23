<?php

namespace Modules\Inventory\Domain\Damage;

/**
 * Status laporan kerusakan (PRD-013 §10.1): Dilaporkan → Diterima (kondisi aset berubah, OD-IV-30) / Ditolak
 * (alasan) / Dibatalkan (oleh pelapor).
 */
enum DamageStatus: string
{
    case Reported = 'DILAPORKAN';
    case Accepted = 'DITERIMA';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Reported => 'Dilaporkan',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
