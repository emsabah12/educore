<?php

namespace Modules\Dormitory\Domain\Visit;

/**
 * Hubungan pengunjung dengan santri (PRD-010 DM-10). Pengunjung dari data orang tua/wali tercatat memakai hubungannya
 * di data siswa (AYAH/IBU/WALI/LAINNYA); tamu lain boleh memilih Keluarga.
 */
enum VisitRelation: string
{
    case Father = 'AYAH';
    case Mother = 'IBU';
    case Guardian = 'WALI';
    case Family = 'KELUARGA';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Father => 'Ayah',
            self::Mother => 'Ibu',
            self::Guardian => 'Wali',
            self::Family => 'Keluarga',
            self::Other => 'Lainnya',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $relation): array => ['value' => $relation->value, 'label' => $relation->label()], self::cases());
    }
}
