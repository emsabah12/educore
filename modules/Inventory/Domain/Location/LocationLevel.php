<?php

namespace Modules\Inventory\Domain\Location;

/**
 * Tingkat lokasi (PRD-013 OD-IV-07): Gedung → Lantai → Ruangan. Ruangan boleh langsung di bawah gedung.
 */
enum LocationLevel: string
{
    case Building = 'GEDUNG';
    case Floor = 'LANTAI';
    case Room = 'RUANGAN';

    public function label(): string
    {
        return match ($this) {
            self::Building => 'Gedung',
            self::Floor => 'Lantai',
            self::Room => 'Ruangan',
        };
    }

    /**
     * Tingkat induk yang sah untuk tingkat ini (kosong = tanpa induk).
     *
     * @return list<self>
     */
    public function allowedParents(): array
    {
        return match ($this) {
            self::Building => [],
            self::Floor => [self::Building],
            self::Room => [self::Building, self::Floor],
        };
    }
}
