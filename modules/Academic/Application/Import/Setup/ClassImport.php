<?php

namespace Modules\Academic\Application\Import\Setup;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Classroom\ClassData;
use Modules\Academic\Application\Classroom\ManageClasses;
use Modules\Core\Support\Import\ImportCell;

/**
 * Impor kelas (PRD-002 §26, AC-13a): kelas di tahun ajaran berjalan lembaga. Aturan dari ManageClasses
 * (nama unik per lembaga & tahun ajaran, tingkat 1–12, wali kelas pegawai aktif lembaga).
 */
final class ClassImport implements SetupImportKind
{
    public const GRADE = 'tingkat';

    public const NAME = 'nama_kelas';

    public const HOMEROOM = 'wali_kelas';

    public function __construct(
        private readonly ManageClasses $classes,
        private readonly SetupImportEmployees $employees,
    ) {}

    public function key(): string
    {
        return 'kelas';
    }

    public function title(): string
    {
        return 'Impor kelas';
    }

    public function noun(): string
    {
        return 'kelas';
    }

    public function sheetName(): string
    {
        return 'Kelas';
    }

    public function needsYear(): bool
    {
        return true;
    }

    public function backUrl(SetupImportContext $context): string
    {
        return '/kelas?lembaga='.$context->organization->id;
    }

    public function columns(?SetupImportContext $context = null): array
    {
        return [
            ['key' => self::NAME, 'label' => 'Nama kelas', 'required' => true, 'hint' => 'Mis. VII-A. Maks. 50 karakter, unik di lembaga & tahun ajaran ini.', 'text' => true],
            ['key' => self::GRADE, 'label' => 'Tingkat', 'required' => true, 'hint' => 'Angka 1–12, mis. 7 untuk kelas VII.', 'text' => false],
            ['key' => self::HOMEROOM, 'label' => 'Wali kelas', 'required' => false, 'hint' => 'Nomor induk atau nama pegawai aktif lembaga ini (lihat daftar di bawah). Kosongkan bila belum ada.', 'text' => true],
        ];
    }

    public function notes(SetupImportContext $context): array
    {
        return ['Kelas dibuat di tahun ajaran berjalan'.($context->year === null ? '' : " ({$context->year->name})").'. Kelas dengan nama yang sudah ada dilewati.'];
    }

    public function reference(SetupImportContext $context): array
    {
        return [[
            'title' => 'Pegawai aktif lembaga ini (untuk kolom wali_kelas)',
            'header' => ['Nama', 'Nomor induk'],
            'rows' => $this->employees->reference($context),
        ]];
    }

    public function prepare(array $values, SetupImportContext $context): SetupImportPlan
    {
        $errors = [];
        $gradeText = ImportCell::text($values[self::GRADE] ?? null);
        $name = ClassData::cleanName(ImportCell::text($values[self::NAME] ?? null));
        $homeroomText = ImportCell::text($values[self::HOMEROOM] ?? null);
        $grade = null;
        $homeroom = null;

        if ($gradeText === null) {
            $errors[] = ['label' => 'Tingkat', 'message' => 'Wajib diisi.'];
        } elseif (! ctype_digit($gradeText) || (int) $gradeText < 1 || (int) $gradeText > 12) {
            $errors[] = ['label' => 'Tingkat', 'message' => 'Isi angka 1 sampai 12.'];
        } else {
            $grade = (int) $gradeText;
        }

        if ($name === '') {
            $errors[] = ['label' => 'Nama kelas', 'message' => 'Wajib diisi.'];
        }

        if ($homeroomText !== null) {
            $found = $this->employees->resolve($context, $homeroomText);

            if (is_string($found)) {
                $errors[] = ['label' => 'Wali kelas', 'message' => $found];
            } else {
                $homeroom = $found;
            }
        }

        $cells = [
            self::NAME => $name === '' ? null : $name,
            self::GRADE => $gradeText,
            self::HOMEROOM => $homeroom['name'] ?? $homeroomText,
        ];

        if ($errors !== [] || $context->year === null) {
            return new SetupImportPlan($cells, $errors);
        }

        $exists = DB::table('ac_classes')
            ->where('organization_id', $context->organization->id)
            ->where('academic_year_id', $context->year->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists && $context->wasCreated("kelas:{$name}")) {
            return new SetupImportPlan($cells, [['label' => 'Nama kelas', 'message' => "Kelas {$name} sudah ada di baris sebelumnya di file ini."]]);
        }

        if ($exists) {
            return new SetupImportPlan($cells, skip: "Kelas {$name} sudah ada di tahun ajaran ini.");
        }

        $yearId = $context->year->id;

        return new SetupImportPlan($cells, apply: function () use ($context, $yearId, $grade, $name, $homeroom): void {
            $this->classes->create($context->tenantId, $context->organization->id, $yearId, new ClassData($grade, $name, $homeroom['id'] ?? null));
            $context->markCreated("kelas:{$name}");
        });
    }
}
