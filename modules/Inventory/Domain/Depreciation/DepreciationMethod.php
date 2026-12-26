<?php

namespace Modules\Inventory\Domain\Depreciation;

/** Metode penyusutan aset tetap (PRD-013 §18.2, OD-IV-61, OD-IV-62). */
enum DepreciationMethod: string
{
    case StraightLine = 'GARIS_LURUS';
    case DecliningBalance = 'SALDO_MENURUN';
    case None = 'TIDAK_DISUSUTKAN';

    public function label(): string
    {
        return match ($this) {
            self::StraightLine => 'Garis lurus',
            self::DecliningBalance => 'Saldo menurun',
            self::None => 'Tidak disusutkan',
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
