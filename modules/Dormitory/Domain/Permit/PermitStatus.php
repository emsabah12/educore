<?php

namespace Modules\Dormitory\Domain\Permit;

/** Status izin santri (PRD-010 DM-9). */
enum PermitStatus: string
{
    case Pending = 'MENUNGGU';
    case Approved = 'DISETUJUI';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';
    case Out = 'KELUAR';
    case Returned = 'KEMBALI';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, belum berangkat',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
            self::Out => 'Sedang keluar',
            self::Returned => 'Sudah kembali',
        };
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::Pending->value, self::Approved->value, self::Out->value];
    }
}
