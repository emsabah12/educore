<?php

namespace Modules\Inventory\Domain\Writeoff;

/** Alasan penghapusan (PRD-013 §11.1). Hilang berakhir dengan status aset Hilang (OD-IV-33). */
enum WriteoffReason: string
{
    case Broken = 'RUSAK_BERAT';
    case Lost = 'HILANG';
    case Obsolete = 'USANG';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Broken => 'Rusak berat (tidak bisa diperbaiki)',
            self::Lost => 'Hilang',
            self::Obsolete => 'Usang / tidak terpakai',
            self::Other => 'Lainnya',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $reason): array => ['value' => $reason->value, 'label' => $reason->label()], self::cases());
    }
}
