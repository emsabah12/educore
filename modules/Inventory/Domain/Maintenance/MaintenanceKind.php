<?php

namespace Modules\Inventory\Domain\Maintenance;

/**
 * Jenis perawatan (PRD-013 §10.2): Perbaikan untuk barang rusak; Servis rutin untuk barang Baik (kondisi tidak berubah
 * kecuali servis menemukan kerusakan).
 */
enum MaintenanceKind: string
{
    case Repair = 'PERBAIKAN';
    case Service = 'SERVIS_RUTIN';

    public function label(): string
    {
        return match ($this) {
            self::Repair => 'Perbaikan',
            self::Service => 'Servis rutin',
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
