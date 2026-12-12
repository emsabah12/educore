<?php

namespace Modules\Inventory\Domain\Category;

/**
 * Jenis kategori barang (PRD-013 OD-IV-11): aset tetap atau barang habis pakai.
 */
enum CategoryKind: string
{
    case Asset = 'ASET';
    case Consumable = 'HABIS_PAKAI';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Aset tetap',
            self::Consumable => 'Habis pakai',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
