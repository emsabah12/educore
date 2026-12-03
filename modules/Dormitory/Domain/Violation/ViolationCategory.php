<?php

namespace Modules\Dormitory\Domain\Violation;

/** Kategori jenis pelanggaran asrama (PRD-010 DM-11). */
enum ViolationCategory: string
{
    case Light = 'RINGAN';
    case Medium = 'SEDANG';
    case Heavy = 'BERAT';

    public function label(): string
    {
        return match ($this) {
            self::Light => 'Ringan',
            self::Medium => 'Sedang',
            self::Heavy => 'Berat',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $category): array => ['value' => $category->value, 'label' => $category->label()], self::cases());
    }
}
