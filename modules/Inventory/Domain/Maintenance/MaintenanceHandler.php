<?php

namespace Modules\Inventory\Domain\Maintenance;

/** Yang mengerjakan perawatan (PRD-013 §10.2): tukang/teknisi sekolah atau vendor (nama vendor wajib). */
enum MaintenanceHandler: string
{
    case Internal = 'INTERNAL';
    case Vendor = 'VENDOR';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Internal (tukang/teknisi sekolah)',
            self::Vendor => 'Vendor',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $handler): array => ['value' => $handler->value, 'label' => $handler->label()], self::cases());
    }
}
