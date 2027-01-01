<?php

namespace Modules\Academic\Application\Import\Setup;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Subject\ManageSubjects;
use Modules\Academic\Application\Subject\SubjectData;
use Modules\Core\Support\Import\ImportCell;

/**
 * Impor mata pelajaran lembaga (PRD-002 §26, AC-13a). Aturan dari ManageSubjects (nama & kode unik per
 * lembaga, rentang tingkat 1–12). Kelompok mapel harus sudah ada di lembaga itu.
 */
final class SubjectImport implements SetupImportKind
{
    public const NAME = 'nama';

    public const CODE = 'kode_singkat';

    public const GRADE_MIN = 'tingkat_min';

    public const GRADE_MAX = 'tingkat_maks';

    public const GROUP = 'kelompok';

    public function __construct(
        private readonly ManageSubjects $subjects,
    ) {}

    public function key(): string
    {
        return 'mapel';
    }

    public function title(): string
    {
        return 'Impor mata pelajaran';
    }

    public function noun(): string
    {
        return 'mata pelajaran';
    }

    public function sheetName(): string
    {
        return 'Mapel';
    }

    public function needsYear(): bool
    {
        return false;
    }

    public function backUrl(SetupImportContext $context): string
    {
        return '/akademik/mapel?lembaga='.$context->organization->id;
    }

    public function columns(?SetupImportContext $context = null): array
    {
        return [
            ['key' => self::NAME, 'label' => 'Nama mata pelajaran', 'required' => true, 'hint' => 'Mis. Fiqih. Maks. 100 karakter, unik di lembaga ini.', 'text' => true],
            ['key' => self::CODE, 'label' => 'Kode singkat', 'required' => false, 'hint' => 'Mis. FQH. Maks. 20 karakter, huruf besar, unik di lembaga ini.', 'text' => true],
            ['key' => self::GRADE_MIN, 'label' => 'Tingkat terendah', 'required' => false, 'hint' => 'Angka 1–12. Kosongkan tingkat_min & tingkat_maks bila berlaku untuk semua tingkat.', 'text' => false],
            ['key' => self::GRADE_MAX, 'label' => 'Tingkat tertinggi', 'required' => false, 'hint' => 'Angka 1–12, tidak kurang dari tingkat_min.', 'text' => false],
            ['key' => self::GROUP, 'label' => 'Kelompok mapel', 'required' => false, 'hint' => 'Nama kelompok yang sudah ada di lembaga ini (lihat daftar di bawah). Kosongkan bila tanpa kelompok.', 'text' => true],
        ];
    }

    public function notes(SetupImportContext $context): array
    {
        return ['Mata pelajaran dengan nama yang sudah ada dilewati. Kelompok mapel dibuat dulu di menu Mata pelajaran → tab Kelompok.'];
    }

    public function reference(SetupImportContext $context): array
    {
        return [[
            'title' => 'Kelompok mapel lembaga ini (untuk kolom kelompok)',
            'header' => ['Nama kelompok'],
            'rows' => array_map(fn (string $name): array => [$name], array_values($this->groups($context))),
        ]];
    }

    public function prepare(array $values, SetupImportContext $context): SetupImportPlan
    {
        $errors = [];
        $name = trim((string) preg_replace('/\s+/u', ' ', ImportCell::text($values[self::NAME] ?? null) ?? ''));
        $code = ImportCell::text($values[self::CODE] ?? null);
        $code = $code === null ? null : mb_strtoupper(trim($code));
        $minText = ImportCell::text($values[self::GRADE_MIN] ?? null);
        $maxText = ImportCell::text($values[self::GRADE_MAX] ?? null);
        $groupText = ImportCell::text($values[self::GROUP] ?? null);
        $groupId = null;

        if ($name === '') {
            $errors[] = ['label' => 'Nama', 'message' => 'Wajib diisi.'];
        }

        $grade = function (?string $text, string $label) use (&$errors): ?int {
            if ($text === null) {
                return null;
            }

            if (! ctype_digit($text)) {
                $errors[] = ['label' => $label, 'message' => 'Isi angka 1 sampai 12.'];

                return null;
            }

            return (int) $text;
        };
        $min = $grade($minText, 'Tingkat terendah');
        $max = $grade($maxText, 'Tingkat tertinggi');

        if ($groupText !== null) {
            $groupId = array_search(mb_strtolower(trim($groupText)), array_map('mb_strtolower', $this->groups($context)), true);

            if ($groupId === false) {
                $errors[] = ['label' => 'Kelompok', 'message' => "Kelompok \"{$groupText}\" belum ada di lembaga ini. Buat dulu di menu Mata pelajaran → Kelompok."];
                $groupId = null;
            }
        }

        $cells = [
            self::NAME => $name === '' ? null : $name,
            self::CODE => $code,
            self::GRADE_MIN => $minText,
            self::GRADE_MAX => $maxText,
            self::GROUP => $groupText,
        ];

        if ($errors !== []) {
            return new SetupImportPlan($cells, $errors);
        }

        $exists = DB::table('ac_subjects')
            ->where('organization_id', $context->organization->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists && $context->wasCreated("mapel:{$name}")) {
            return new SetupImportPlan($cells, [['label' => 'Nama', 'message' => "Mata pelajaran {$name} sudah ada di baris sebelumnya di file ini."]]);
        }

        if ($exists) {
            return new SetupImportPlan($cells, skip: "Mata pelajaran {$name} sudah ada.");
        }

        $data = new SubjectData(
            name: $name,
            code: $code,
            gradeMin: $min,
            gradeMax: $max,
            setsGrouping: $groupId !== null,
            groupId: is_string($groupId) ? $groupId : null,
        );

        return new SetupImportPlan($cells, apply: function () use ($context, $data): void {
            $this->subjects->create($context->tenantId, $context->organization->id, $data);
            $context->markCreated("mapel:{$data->name}");
        });
    }

    /**
     * @return array<string, string> id kelompok => nama
     */
    private function groups(SetupImportContext $context): array
    {
        /** @var array<string, string> */
        return $context->cache['subject_groups'] ??= DB::table('ac_subject_groups')
            ->where('organization_id', $context->organization->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }
}
