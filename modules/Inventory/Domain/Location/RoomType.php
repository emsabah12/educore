<?php

namespace Modules\Inventory\Domain\Location;

/**
 * Jenis ruang (PRD-013 §5.2): atribut ruangan, bukan tingkat pohon (OD-IV-07).
 */
enum RoomType: string
{
    case Classroom = 'KELAS';
    case Office = 'KANTOR';
    case Lab = 'LAB';
    case Workshop = 'BENGKEL';
    case Library = 'PERPUSTAKAAN';
    case Warehouse = 'GUDANG';
    case Bedroom = 'KAMAR';
    case Hall = 'AULA';
    case Worship = 'IBADAH';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Classroom => 'Kelas',
            self::Office => 'Kantor',
            self::Lab => 'Laboratorium',
            self::Workshop => 'Bengkel',
            self::Library => 'Perpustakaan',
            self::Warehouse => 'Gudang',
            self::Bedroom => 'Kamar asrama',
            self::Hall => 'Aula',
            self::Worship => 'Ibadah',
            self::Other => 'Lainnya',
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
