<?php

namespace Modules\Laundry\Application\Import;

/**
 * Kolom file impor peserta laundry (PRD-014 §5 butir 5).
 */
final class ParticipantImportColumns
{
    public const STUDENT = 'nisn_atau_nis';

    public const PARTNER = 'mitra';

    public const START = 'tanggal_mulai';

    /**
     * @return list<array{key: string, label: string, required: bool, text: bool, hint: string}>
     */
    public static function all(): array
    {
        return [
            ['key' => self::STUDENT, 'label' => 'NISN atau NIS', 'required' => true, 'text' => true, 'hint' => 'NISN santri, atau nomor induk di lembaga ini.'],
            ['key' => self::PARTNER, 'label' => 'Mitra', 'required' => true, 'text' => true, 'hint' => 'Nama usaha mitra, sama dengan daftar di lembar Petunjuk.'],
            ['key' => self::START, 'label' => 'Tanggal mulai', 'required' => true, 'text' => false, 'hint' => 'YYYY-MM-DD. Hari pertama menjadi peserta.'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }
}
