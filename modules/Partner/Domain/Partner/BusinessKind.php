<?php

namespace Modules\Partner\Domain\Partner;

/**
 * Jenis usaha yang dikelola mitra (PRD-015 §4). Kantin/Edumart menyusul dengan PRD sendiri; saat ditambah, perbarui
 * juga CHECK `pt_partner_units_kind_check` lewat migrasi baru.
 */
enum BusinessKind: string
{
    case Laundry = 'LAUNDRY';

    public function label(): string
    {
        return match ($this) {
            self::Laundry => 'Laundry',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind): array => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
