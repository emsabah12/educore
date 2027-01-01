<?php

namespace Modules\Academic\Application\Import\Setup;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Classroom\LessonSlots;
use Modules\Academic\Application\Classroom\ManageSchedule;
use Modules\Academic\Application\Classroom\ScheduleData;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Core\Support\Import\ImportCell;

/**
 * Impor jadwal pelajaran mingguan (PRD-002 §26, AC-13c) untuk kelas di tahun ajaran berjalan lembaga.
 * Aturan dari ManageSchedule: jam selesai sesudah jam mulai, mapel milik kelas itu, bentrok kelas & guru
 * (seluruh yayasan) ditolak, jadwal gabungan (§25) hanya dengan kelas yang punya mapel & pengampu sama.
 *
 * Jadwal gabungan ditulis sekali di salah satu kelas; kelas lain di kolom gabung_dengan.
 * Lembaga bermetode slot (§27.3, AC-14b): jam harus tepat satu blok jam pelajaran, supaya JP-nya terisi.
 * Jadwal yang persis sama (kelas, mapel, hari, jam) dilewati; jadwal yang sudah ada tidak diubah.
 */
final class ScheduleImport implements SetupImportKind
{
    public const CLASS_NAME = 'kelas';

    public const SUBJECT = 'mapel';

    public const DAY = 'hari';

    public const START = 'jam_mulai';

    public const END = 'jam_selesai';

    public const JOIN = 'gabung_dengan';

    /** Nama hari yang dikenali → 1 Senin … 7 Ahad ("Minggu" & angka 1–7 juga diterima). */
    private const DAY_ALIASES = [
        'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6, 'ahad' => 7, 'minggu' => 7,
    ];

    public function __construct(
        private readonly ManageSchedule $schedule,
        private readonly SetupImportLookup $lookup,
        private readonly LessonSlots $slots,
    ) {}

    public function key(): string
    {
        return 'jadwal';
    }

    public function title(): string
    {
        return 'Impor jadwal pelajaran';
    }

    public function noun(): string
    {
        return 'jadwal';
    }

    public function sheetName(): string
    {
        return 'Jadwal';
    }

    public function needsYear(): bool
    {
        return true;
    }

    public function backUrl(SetupImportContext $context): string
    {
        return '/kelas?lembaga='.$context->organization->id;
    }

    public function columns(): array
    {
        return [
            ['key' => self::CLASS_NAME, 'label' => 'Kelas', 'required' => true, 'hint' => 'Nama kelas di tahun ajaran berjalan, mis. VII-A.', 'text' => true],
            ['key' => self::SUBJECT, 'label' => 'Mata pelajaran', 'required' => true, 'hint' => 'Nama atau kode singkat mapel yang sudah ada di kelas itu.', 'text' => true],
            ['key' => self::DAY, 'label' => 'Hari', 'required' => true, 'hint' => 'Senin, Selasa, Rabu, Kamis, Jumat, Sabtu, atau Ahad (Minggu).', 'text' => true],
            ['key' => self::START, 'label' => 'Jam mulai', 'required' => true, 'hint' => 'Format JJ:MM, mis. 07:00 (07.00 juga boleh).', 'text' => true],
            ['key' => self::END, 'label' => 'Jam selesai', 'required' => true, 'hint' => 'Format JJ:MM, harus sesudah jam mulai, mis. 08:20.', 'text' => true],
            ['key' => self::JOIN, 'label' => 'Gabung dengan', 'required' => false, 'hint' => 'Jadwal gabungan: nama kelas lain yang belajar bersama, pisahkan dengan koma, mis. VII-B, VII-C. Kosongkan untuk jadwal biasa.', 'text' => true],
        ];
    }

    public function notes(SetupImportContext $context): array
    {
        return [
            'Satu baris = satu jam pelajaran di satu kelas, tahun ajaran berjalan'.($context->year === null ? '' : " ({$context->year->name})").'. Mapel harus sudah ada di kelas itu (bisa lewat Impor mapel kelas).',
            'Jadwal gabungan cukup ditulis sekali di salah satu kelas; kelas lain ditulis di kolom gabung_dengan. Kelas gabungan harus punya mapel yang sama dengan pengampu yang sama.',
            'Jadwal yang bentrok (kelas atau guru, termasuk dengan baris lain di file ini) ditandai salah. Jadwal yang persis sama dengan yang sudah ada dilewati; jadwal yang sudah ada tidak diubah.',
        ];
    }

    public function reference(SetupImportContext $context): array
    {
        $subjects = [];

        foreach ($this->lookup->subjects($context) as $subject) {
            $subjects[] = [$subject['name'], $subject['code'] ?? '-'];
        }

        return [
            [
                'title' => 'Kelas tahun ajaran berjalan (untuk kolom kelas & gabung_dengan)',
                'header' => ['Nama kelas', 'Tingkat'],
                'rows' => array_map(fn (array $class): array => [$class['name'], (string) $class['grade']], array_values($this->lookup->classes($context))),
            ],
            [
                'title' => 'Mata pelajaran aktif (untuk kolom mapel)',
                'header' => ['Nama', 'Kode singkat'],
                'rows' => $subjects,
            ],
            [
                'title' => 'Hari (untuk kolom hari)',
                'header' => ['Hari'],
                'rows' => array_map(fn (string $day): array => [$day], array_values(ScheduleEntry::DAYS)),
            ],
        ];
    }

    public function prepare(array $values, SetupImportContext $context): SetupImportPlan
    {
        $errors = [];
        $classText = ImportCell::text($values[self::CLASS_NAME] ?? null);
        $subjectText = ImportCell::text($values[self::SUBJECT] ?? null);
        $dayText = ImportCell::text($values[self::DAY] ?? null);
        $startRaw = $values[self::START] ?? null;
        $endRaw = $values[self::END] ?? null;
        $joinText = ImportCell::text($values[self::JOIN] ?? null);
        $classes = $this->lookup->classes($context);
        $class = null;
        $subject = null;
        $day = null;
        $joined = [];

        if ($classText === null) {
            $errors[] = ['label' => 'Kelas', 'message' => 'Wajib diisi.'];
        } else {
            $class = $classes[SetupImportLookup::normalize($classText)] ?? null;

            if ($class === null) {
                $errors[] = ['label' => 'Kelas', 'message' => "Kelas \"{$classText}\" tidak ada di tahun ajaran berjalan lembaga ini."];
            }
        }

        if ($subjectText === null) {
            $errors[] = ['label' => 'Mata pelajaran', 'message' => 'Wajib diisi.'];
        } else {
            $subject = $this->lookup->findSubject($context, $subjectText);

            if ($subject === null) {
                $errors[] = ['label' => 'Mata pelajaran', 'message' => "Mata pelajaran \"{$subjectText}\" tidak ada atau nonaktif di lembaga ini."];
            }
        }

        if ($dayText === null) {
            $errors[] = ['label' => 'Hari', 'message' => 'Wajib diisi.'];
        } else {
            $day = self::parseDay($dayText);

            if ($day === null) {
                $errors[] = ['label' => 'Hari', 'message' => 'Isi Senin, Selasa, Rabu, Kamis, Jumat, Sabtu, atau Ahad.'];
            }
        }

        $start = self::parseTime($startRaw);
        $end = self::parseTime($endRaw);

        foreach ([['Jam mulai', $startRaw, $start, '07:00'], ['Jam selesai', $endRaw, $end, '08:20']] as [$label, $raw, $time, $example]) {
            if (ImportCell::isEmpty($raw)) {
                $errors[] = ['label' => $label, 'message' => 'Wajib diisi.'];
            } elseif ($time === null) {
                $errors[] = ['label' => $label, 'message' => "Format jam tidak dikenali. Tulis JJ:MM, mis. {$example}."];
            }
        }

        if ($start !== null && $end !== null && $end <= $start) {
            $errors[] = ['label' => 'Jam selesai', 'message' => 'Jam selesai harus sesudah jam mulai.'];
        }

        if ($joinText !== null) {
            foreach (preg_split('/[,;]+/', $joinText) ?: [] as $name) {
                $name = trim($name);

                if ($name === '') {
                    continue;
                }

                $other = $classes[SetupImportLookup::normalize($name)] ?? null;

                if ($other === null) {
                    $errors[] = ['label' => 'Gabung dengan', 'message' => "Kelas \"{$name}\" tidak ada di tahun ajaran berjalan lembaga ini."];
                } elseif ($class === null || $other['id'] !== $class['id']) {
                    $joined[$other['id']] = $other;
                }
            }
        }

        $cells = [
            self::CLASS_NAME => $class['name'] ?? $classText,
            self::SUBJECT => $subject['name'] ?? $subjectText,
            self::DAY => $day === null ? $dayText : ScheduleEntry::dayName($day),
            self::START => $start ?? ImportCell::text($startRaw),
            self::END => $end ?? ImportCell::text($endRaw),
            self::JOIN => $joined === [] ? $joinText : implode(', ', array_column($joined, 'name')),
        ];

        // Tanpa kesalahan berarti kelas, mapel, hari & jam terbaca.
        if ($errors !== [] || $subject === null || $day === null || $start === null || $end === null) {
            return new SetupImportPlan($cells, $errors);
        }

        $classSubjectId = DB::table('ac_class_subjects')->where('class_id', $class['id'])->where('subject_id', $subject['id'])->value('id');

        if (! is_string($classSubjectId)) {
            return new SetupImportPlan($cells, [['label' => 'Mata pelajaran', 'message' => "Kelas {$class['name']} belum punya mata pelajaran {$subject['name']}. Tambahkan dulu (bisa lewat Impor mapel kelas)."]]);
        }

        $key = self::entryKey($class['id'], $subject['id'], $day, $start, $end);
        $exists = DB::table('ac_schedule_entries')
            ->where('class_id', $class['id'])
            ->where('class_subject_id', $classSubjectId)
            ->whereNull('schedule_period_id')
            ->where('day_of_week', $day)
            ->where('start_time', $start.':00')
            ->where('end_time', $end.':00')
            ->exists();

        if ($exists && $context->wasCreated($key)) {
            return new SetupImportPlan($cells, [['label' => 'Kelas', 'message' => 'Jadwal ini sudah dibuat oleh baris sebelumnya di file ini (termasuk lewat gabung_dengan). Tulis jadwal gabungan sekali saja.']]);
        }

        if ($exists) {
            return new SetupImportPlan($cells, skip: "Jadwal {$subject['name']} {$class['name']} hari ".ScheduleEntry::dayName($day)." {$start}–{$end} sudah ada.");
        }

        $slots = $this->slots->forForm($context->tenantId, $context->organization->id);

        if ($slots !== null && LessonSlots::jpOf($slots['days'][$day] ?? [], $start, $end) === null) {
            return new SetupImportPlan($cells, [['label' => 'Jam mulai', 'message' => "{$start}–{$end} tidak cocok dengan jam pelajaran hari ".ScheduleEntry::dayName($day).' di lembaga ini (metode slot). Sesuaikan dengan menu Jam pelajaran; pelajaran yang terpotong istirahat ditulis dua baris.']]);
        }

        return new SetupImportPlan($cells, apply: function () use ($context, $class, $subject, $classSubjectId, $day, $start, $end, $joined): void {
            $this->schedule->add($context->tenantId, $class['id'], new ScheduleData($classSubjectId, $day, $start, $end, array_keys($joined)));

            foreach ([$class['id'], ...array_keys($joined)] as $classId) {
                $context->markCreated(self::entryKey($classId, $subject['id'], $day, $start, $end));
            }
        }, note: $joined === [] ? null : 'Jadwal gabungan: '.implode(', ', [$class['name'], ...array_column($joined, 'name')]).'.');
    }

    /**
     * "Senin", "jum'at", "Minggu", atau angka 1–7 → 1 Senin … 7 Ahad; selain itu null.
     */
    public static function parseDay(string $text): ?int
    {
        $text = mb_strtolower(trim($text));

        if (preg_match('/^[1-7]$/', $text) === 1) {
            return (int) $text;
        }

        return self::DAY_ALIASES[$text] ?? null;
    }

    /**
     * Sel jam: teks "7:00", "07.00", "07:00:00", sel jam Excel (pecahan hari atau tanggal-jam) → "HH:MM";
     * kosong / tidak dikenali → null.
     */
    public static function parseTime(mixed $raw): ?string
    {
        if ($raw instanceof DateTimeImmutable) {
            return $raw->format('H:i');
        }

        if (is_float($raw) && $raw >= 0 && $raw < 1) {
            $minutes = (int) round($raw * 1440);

            return $minutes >= 1440 ? null : sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }

        if (! is_string($raw) && ! is_int($raw)) {
            return null;
        }

        $text = ImportCell::text($raw);

        return $text === null ? null : ScheduleData::cleanTime(str_replace('.', ':', $text));
    }

    private static function entryKey(string $classId, string $subjectId, int $day, string $start, string $end): string
    {
        return "jadwal:{$classId}:{$subjectId}:{$day}:{$start}:{$end}";
    }
}
