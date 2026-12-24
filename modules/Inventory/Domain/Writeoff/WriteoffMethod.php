<?php

namespace Modules\Inventory\Domain\Writeoff;

/** Cara penghapusan (OD-IV-36). Tidak diisi untuk alasan Hilang. */
enum WriteoffMethod: string
{
    case Destroyed = 'DIMUSNAHKAN';
    case Sold = 'DIJUAL';
    case Donated = 'DIHIBAHKAN';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Destroyed => 'Dimusnahkan',
            self::Sold => 'Dijual',
            self::Donated => 'Dihibahkan',
            self::Other => 'Lainnya',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $method): array => ['value' => $method->value, 'label' => $method->label()], self::cases());
    }
}
