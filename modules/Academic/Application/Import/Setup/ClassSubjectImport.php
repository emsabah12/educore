<?php

namespace Modules\Academic\Application\Import\Setup;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Classroom\ManageClassSubjects;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Core\Support\Import\ImportCell;

/**
 * Impor mapel per kelas + guru pengampu (PRD-002 §26, AC-13b) untuk kelas di tahun ajaran berjalan lembaga.
 * Aturan dari ManageClassSubjects (mapel aktif lembaga yang memuat tingkat kelas, sekali per kelas; pengampu
 * pegawai aktif lembaga; bentrok jadwal pengampu).
 *
 * Mapel yang sudah ada di kelas dilewati, kecuali pengampunya masih kosong dan file mengisinya: pengampu
 * diisi [ASUMSI AC-13b]. Pengampu yang sudah terisi tidak diganti lewat impor.
 */
final class ClassSubjectImport implements SetupImportKind
{
    public const CLASS_NAME = 'kelas';

    public const SUBJECT = 'mapel';

    public const TEACHER = 'pengampu';

    public function __construct(
        private readonly ManageClassSubjects $classSubjects,
        private readonly SetupImportEmployees $employees,
        private readonly SetupImportLookup $lookup,
    ) {}

    public function key(): string
    {
        return 'mapel-kelas';
    }

    public function title(): string
    {
        return 'Impor mapel kelas & pengampu';
    }

    public function noun(): string
    {
        return 'mapel kelas';
    }

    public function sheetName(): string
    {
        return 'MapelKelas';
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
            ['key' => self::CLASS_NAME, 'label' => 'Kelas', 'required' => true, 'hint' => 'Nama kelas di tahun ajaran berjalan, mis. VII-A (lihat daftar di bawah).', 'text' => true],
            ['key' => self::SUBJECT, 'label' => 'Mata pelajaran', 'required' => true, 'hint' => 'Nama atau kode singkat mapel lembaga ini (lihat daftar di bawah). Satu baris = satu mapel di satu kelas.', 'text' => true],
            ['key' => self::TEACHER, 'label' => 'Pengampu', 'required' => false, 'hint' => 'Nomor induk atau nama pegawai aktif lembaga ini. Kosongkan bila belum ada.', 'text' => true],
        ];
    }

    public function notes(SetupImportContext $context): array
    {
        return [
            'Kelas di tahun ajaran berjalan'.($context->year === null ? '' : " ({$context->year->name})").'. Kelas & mata pelajaran harus sudah ada (bisa diimpor lebih dulu).',
            'Mapel yang sudah ada di kelas dilewati. Bila pengampunya masih kosong dan kolom pengampu diisi, pengampu diisi. Pengampu yang sudah terisi tidak diganti lewat impor.',
            'Mapel harus berlaku untuk tingkat kelas itu (rentang tingkat di menu Mata pelajaran).',
        ];
    }

    public function reference(SetupImportContext $context): array
    {
        $subjects = [];

        foreach ($this->lookup->subjects($context) as $subject) {
            $range = $subject['min'] === null || $subject['max'] === null ? 'Semua' : "{$subject['min']}–{$subject['max']}";
            $subjects[] = [$subject['name'], $subject['code'] ?? '-', $range];
        }

        return [
            [
                'title' => 'Kelas tahun ajaran berjalan (untuk kolom kelas)',
                'header' => ['Nama kelas', 'Tingkat'],
                'rows' => array_map(fn (array $class): array => [$class['name'], (string) $class['grade']], array_values($this->lookup->classes($context))),
            ],
            [
                'title' => 'Mata pelajaran aktif (untuk kolom mapel)',
                'header' => ['Nama', 'Kode singkat', 'Tingkat'],
                'rows' => $subjects,
            ],
            [
                'title' => 'Pegawai aktif lembaga ini (untuk kolom pengampu)',
                'header' => ['Nama', 'Nomor induk'],
                'rows' => $this->employees->reference($context),
            ],
        ];
    }

    public function prepare(array $values, SetupImportContext $context): SetupImportPlan
    {
        $errors = [];
        $classText = ImportCell::text($values[self::CLASS_NAME] ?? null);
        $subjectText = ImportCell::text($values[self::SUBJECT] ?? null);
        $teacherText = ImportCell::text($values[self::TEACHER] ?? null);
        $class = null;
        $subject = null;
        $teacher = null;

        if ($classText === null) {
            $errors[] = ['label' => 'Kelas', 'message' => 'Wajib diisi.'];
        } else {
            $class = $this->lookup->classes($context)[SetupImportLookup::normalize($classText)] ?? null;

            if ($class === null) {
                $errors[] = ['label' => 'Kelas', 'message' => "Kelas \"{$classText}\" tidak ada di tahun ajaran berjalan lembaga ini."];
            }
        }

        if ($subjectText === null) {
            $errors[] = ['label' => 'Mata pelajaran', 'message' => 'Wajib diisi.'];
        } else {
            $subject = $this->lookup->findSubject($context, $subjectText);

            if ($subject === null) {
                $errors[] = ['label' => 'Mata pelajaran', 'message' => "Mata pelajaran \"{$subjectText}\" tidak ada atau nonaktif di lembaga ini. Isi nama atau kode singkat seperti di menu Mata pelajaran."];
            }
        }

        if ($teacherText !== null) {
            $found = $this->employees->resolve($context, $teacherText);

            if (is_string($found)) {
                $errors[] = ['label' => 'Pengampu', 'message' => $found];
            } else {
                $teacher = $found;
            }
        }

        $cells = [
            self::CLASS_NAME => $class['name'] ?? $classText,
            self::SUBJECT => $subject['name'] ?? $subjectText,
            self::TEACHER => $teacher['name'] ?? $teacherText,
        ];

        // Tanpa kesalahan berarti kelas & mapel ditemukan.
        if ($errors !== []) {
            return new SetupImportPlan($cells, $errors);
        }

        $key = "mapel-kelas:{$class['id']}:{$subject['id']}";
        $existing = DB::table('ac_class_subjects')
            ->where('class_id', $class['id'])
            ->where('subject_id', $subject['id'])
            ->first(['id', 'teacher_employee_id']);

        if ($existing !== null && $context->wasCreated($key)) {
            return new SetupImportPlan($cells, [['label' => 'Mata pelajaran', 'message' => "{$subject['name']} di kelas {$class['name']} sudah ada di baris sebelumnya di file ini."]]);
        }

        if ($existing !== null) {
            $currentTeacher = is_string($existing->teacher_employee_id) ? $existing->teacher_employee_id : null;

            if ($teacher === null || $currentTeacher === $teacher['id']) {
                return new SetupImportPlan($cells, skip: "{$subject['name']} sudah ada di kelas {$class['name']}.");
            }

            if ($currentTeacher !== null) {
                return new SetupImportPlan($cells, skip: "{$subject['name']} sudah ada di kelas {$class['name']} dengan pengampu lain. Ganti pengampu lewat halaman kelas.");
            }

            $rowId = (string) $existing->id;

            return new SetupImportPlan($cells, apply: function () use ($context, $rowId, $teacher, $key): void {
                $this->classSubjects->setTeacherWithGroup($context->tenantId, $rowId, $teacher['id']);
                $context->markCreated($key);
            }, note: 'Mapel sudah ada di kelas ini; pengampu yang masih kosong akan diisi.');
        }

        return new SetupImportPlan($cells, apply: function () use ($context, $class, $subject, $teacher, $key): void {
            $this->classSubjects->add($context->tenantId, $class['id'], [$subject['id']]);

            if ($teacher !== null) {
                $rowId = DB::table('ac_class_subjects')->where('class_id', $class['id'])->where('subject_id', $subject['id'])->value('id');

                if (! is_string($rowId)) {
                    throw ClassException::make('form', 'Mata pelajaran gagal ditambahkan ke kelas.');
                }

                $this->classSubjects->setTeacherWithGroup($context->tenantId, $rowId, $teacher['id']);
            }

            $context->markCreated($key);
        });
    }
}
