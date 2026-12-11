<?php

namespace Modules\Academic\Application\Import\Setup;

use Illuminate\Support\Facades\DB;

/**
 * Pencarian kelas (tahun ajaran berjalan) dan mata pelajaran aktif lembaga untuk impor akademik
 * (PRD-002 §26: AC-13b mapel kelas, AC-13c jadwal). Hasil disimpan di cache konteks impor.
 */
final class SetupImportLookup
{
    /**
     * Kelas tahun ajaran berjalan lembaga, dikunci nama (huruf kecil).
     *
     * @return array<string, array{id: string, name: string, grade: int}>
     */
    public function classes(SetupImportContext $context): array
    {
        if ($context->year === null) {
            return [];
        }

        /** @var array<string, array{id: string, name: string, grade: int}> */
        return $context->cache['classes'] ??= DB::table('ac_classes')
            ->where('organization_id', $context->organization->id)
            ->where('academic_year_id', $context->year->id)
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'name', 'grade'])
            ->mapWithKeys(fn (object $row): array => [self::normalize((string) $row->name) => ['id' => (string) $row->id, 'name' => (string) $row->name, 'grade' => (int) $row->grade]])
            ->all();
    }

    /**
     * Mapel aktif lembaga, urut nama.
     *
     * @return list<array{id: string, name: string, code: string|null, min: int|null, max: int|null}>
     */
    public function subjects(SetupImportContext $context): array
    {
        /** @var list<array{id: string, name: string, code: string|null, min: int|null, max: int|null}> */
        return $context->cache['subjects'] ??= DB::table('ac_subjects')
            ->where('organization_id', $context->organization->id)
            ->where('is_active', true)
            ->orderByRaw('lower(name)')
            ->get(['id', 'name', 'code', 'grade_min', 'grade_max'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'code' => is_string($row->code) ? $row->code : null,
                'min' => $row->grade_min === null ? null : (int) $row->grade_min,
                'max' => $row->grade_max === null ? null : (int) $row->grade_max,
            ])
            ->values()
            ->all();
    }

    /**
     * Nama dulu, lalu kode singkat. Mapel nonaktif tidak dikenali (tidak bisa ditambahkan ke kelas).
     *
     * @return array{id: string, name: string, code: string|null, min: int|null, max: int|null}|null
     */
    public function findSubject(SetupImportContext $context, string $text): ?array
    {
        $wanted = self::normalize($text);

        foreach ($this->subjects($context) as $subject) {
            if (self::normalize($subject['name']) === $wanted) {
                return $subject;
            }
        }

        foreach ($this->subjects($context) as $subject) {
            if ($subject['code'] !== null && self::normalize($subject['code']) === $wanted) {
                return $subject;
            }
        }

        return null;
    }

    public static function normalize(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }
}
