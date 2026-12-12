<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Kondisi fisik (PRD-013 OD-IV-06). Disimpan sebagai jumlah per kondisi di `inv_assets` (qty_good/minor/major).
 */
enum AssetCondition: string
{
    case Good = 'BAIK';
    case Minor = 'RUSAK_RINGAN';
    case Major = 'RUSAK_BERAT';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::Minor => 'Rusak ringan',
            self::Major => 'Rusak berat',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Good => 'qty_good',
            self::Minor => 'qty_minor',
            self::Major => 'qty_major',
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
