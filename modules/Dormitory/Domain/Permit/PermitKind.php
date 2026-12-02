<?php

namespace Modules\Dormitory\Domain\Permit;

/** Jenis izin santri (PRD-010 DM-9): keluar beberapa jam di hari yang sama, atau pulang menginap. */
enum PermitKind: string
{
    case Out = 'KELUAR';
    case Home = 'PULANG';

    public function label(): string
    {
        return match ($this) {
            self::Out => 'Izin keluar',
            self::Home => 'Izin pulang',
        };
    }
}
