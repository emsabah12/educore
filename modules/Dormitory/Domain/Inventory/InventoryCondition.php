<?php

namespace Modules\Dormitory\Domain\Inventory;

/**
 * Kondisi unit barang inventaris kamar (PRD-010 DM-12). Nilai = nama kolom jumlah di dm_inventory_items dan kunci isian
 * form (good, minor, major, lost).
 */
enum InventoryCondition: string
{
    case Good = 'good';
    case Minor = 'minor';
    case Major = 'major';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::Minor => 'Rusak ringan',
            self::Major => 'Rusak berat',
            self::Lost => 'Hilang',
        };
    }

    public function column(): string
    {
        return $this->value.'_qty';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $condition): array => ['value' => $condition->value, 'label' => $condition->label()], self::cases());
    }
}
