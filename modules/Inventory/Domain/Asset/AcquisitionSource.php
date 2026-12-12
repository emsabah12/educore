<?php

namespace Modules\Inventory\Domain\Asset;

/**
 * Sumber perolehan / status kepemilikan (catatan owner; PRD-013 §6.1). Inventarisasi awal hanya untuk impor aset lama
 * (OD-IV-16), tidak dipilih di form penerimaan.
 */
enum AcquisitionSource: string
{
    case Purchase = 'PEMBELIAN';
    case Grant = 'HIBAH';
    case Waqf = 'WAKAF';
    case Rental = 'SEWA_PINJAM';
    case Initial = 'INVENTARISASI_AWAL';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Pembelian',
            self::Grant => 'Hibah/bantuan',
            self::Waqf => 'Wakaf',
            self::Rental => 'Sewa/pinjam',
            self::Initial => 'Inventarisasi awal',
        };
    }

    /**
     * Pilihan untuk form penerimaan (tanpa Inventarisasi awal).
     *
     * @return list<array{value: string, label: string}>
     */
    public static function receiptOptions(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            [self::Purchase, self::Grant, self::Waqf, self::Rental],
        );
    }
}
