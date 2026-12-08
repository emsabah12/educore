<?php

namespace Modules\Academic\Domain\Calendar;

/**
 * Jenis agenda kalender akademik (PRD-002 §24.2). Menentukan warna penanda di tampilan.
 */
enum AgendaCategory: string
{
    case Exam = 'UJIAN';
    case Practice = 'PRAKTIK';
    case Activity = 'KEGIATAN';
    case Deadline = 'BATAS_WAKTU';
    case Report = 'RAPOR';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Exam => 'Ujian',
            self::Practice => 'Praktik',
            self::Activity => 'Kegiatan',
            self::Deadline => 'Batas waktu',
            self::Report => 'Rapor',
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
