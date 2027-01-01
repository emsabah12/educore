<?php

namespace Modules\Academic\Application\Import\Setup;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Classroom\LessonSlots;
use Modules\Academic\Application\Classroom\ManageSchedule;
use Modules\Academic\Application\Classroom\ScheduleData;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Core\Support\Import\ImportCell;

/**
 * Impor jadwal pelajaran mingguan (PRD-002 §26, AC-13c) untuk kelas di tahun ajaran berjalan lembaga.
 * Aturan dari ManageSchedule: jam selesai sesudah jam mulai, mapel milik kelas itu, bentrok kelas & guru
 * (seluruh yayasan) ditolak, jadwal gabungan (§25) hanya dengan kelas yang punya mapel & pengampu sama.
 *
 * Jadwal gabungan ditulis sekali di salah satu kelas; kelas lain di kolom gabung_dengan.
 * Lembaga bermetode slot (§27.3, AC-14d): kolom jam diganti nomor jam pelajaran (jam_ke_mulai, jam_ke_selesai)
 * dari paket reguler; jam & jumlah JP dihitung dari slotnya.
 * Jadwal yang persis sama (kelas, mapel, hari, jam) dilewati; jadwal yang sudah ada tidak diubah.
 *
 * @phpstan-import-type FormSlots from LessonSlots
 *
 * @phpstan-type TimeCells array{start: string|null, end: string|null, from: int|null, to: int|null, jp: int|null, errors: list<array{label: string, message: string}>, cells: array<string, string|null>}
 */
final class ScheduleImport implements SetupImportKind
{
    public const CLASS_NAME = 'kelas';

    public const SUBJECT = 'mapel';

    public const DAY = 'hari';

    public const START = 'jam_mulai';

    public const END = 'jam_selesai';

    public const SLOT_FROM = 'jam_ke_mulai';

    public const SLOT_TO = 'jam_ke_selesai';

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

    public function columns(?SetupImportContext $context = null): array
    {
        $times = $context !== null && $this->slotsOf($context) !== null
            ? [
                ['key' => self::SLOT_FROM, 'label' => 'Dari jam ke', 'required' => true, 'hint' => 'Nomor jam pelajaran pertama, mis. 1.', 'text' => true],
                ['key' => self::SLOT_TO, 'label' => 'Sampai jam ke', 'required' => true, 'hint' => 'Nomor jam pelajaran terakhir, mis. 2. Satu jam saja = sama dengan jam_ke_mulai.', 'text' => true],
            ]
            : [
                ['key' => self::START, 'label' => 'Jam mulai', 'required' => true, 'hint' => 'Format JJ:MM, mis. 07:00 (07.00 juga boleh).', 'text' => true],
                ['key' => self::END, 'label' => 'Jam selesai', 'required' => true, 'hint' => 'Format JJ:MM, harus sesudah jam mulai, mis. 08:20.', 'text' => true],
            ];

        return [
            ['key' => self::CLASS_NAME, 'label' => 'Kelas', 'required' => true, 'hint' => 'Nama kelas di tahun ajaran berjalan, mis. VII-A.', 'text' => true],
            ['key' => self::SUBJECT, 'label' => 'Mata pelajaran', 'required' => true, 'hint' => 'Nama atau kode singkat mapel yang sudah ada di kelas itu.', 'text' => true],
            ['key' => self::DAY, 'label' => 'Hari', 'required' => true, 'hint' => 'Senin, Selasa, Rabu, Kamis, Jumat, Sabtu, atau Ahad (Minggu).', 'text' => true],
            ...$times,
            ['key' => self::JOIN, 'label' => 'Gabung dengan', 'required' => false, 'hint' => 'Jadwal gabungan: nama kelas lain yang belajar bersama, pisahkan dengan koma, mis. VII-B, VII-C. Kosongkan untuk jadwal biasa.', 'text' => true],
        ];
    }

    public function notes(SetupImportContext $context): array
    {
        return [
            ...($this->slotsOf($context) === null ? [] : [
                'Lembaga ini memakai metode slot: isi nomor jam pelajaran, bukan jamnya. 1 jam pelajaran = 1 JP. Daftar jam tiap hari ada di bawah.',
                'Pelajaran yang terpotong istirahat ditulis dua baris: sebelum dan sesudah istirahat.',
            ]),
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
            ...$this->slotReference($context),
        ];
    }

    public function prepare(array $values, SetupImportContext $context): SetupImportPlan
    {
        $errors = [];
        $classText = ImportCell::text($values[self::CLASS_NAME] ?? null);
        $subjectText = ImportCell::text($values[self::SUBJECT] ?? null);
        $dayText = ImportCell::text($values[self::DAY] ?? null);
        $slots = $this->slotsOf($context);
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

        $time = $slots === null ? self::readTimes($values) : self::readSlots($values, $slots, $day);
        ['start' => $start, 'end' => $end] = $time;
        $errors = [...$errors, ...$time['errors']];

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
            ...$time['cells'],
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

        $note = [];

        if ($time['jp'] !== null) {
            $note[] = ScheduleEntry::displayTime($start).'–'.ScheduleEntry::displayTime($end).", {$time['jp']} JP.";
        }

        if ($joined !== []) {
            $note[] = 'Jadwal gabungan: '.implode(', ', [$class['name'], ...array_column($joined, 'name')]).'.';
        }

        return new SetupImportPlan($cells, apply: function () use ($context, $class, $subject, $classSubjectId, $day, $start, $end, $time, $joined): void {
            $this->schedule->add($context->tenantId, $class['id'], new ScheduleData($classSubjectId, $day, $start, $end, array_keys($joined), $time['from'], $time['to']));

            foreach ([$class['id'], ...array_keys($joined)] as $classId) {
                $context->markCreated(self::entryKey($classId, $subject['id'], $day, $start, $end));
            }
        }, note: $note === [] ? null : implode(' ', $note));
    }

    /**
     * Jam pelajaran paket reguler lembaga bermetode slot; null = jam bebas.
     *
     * @return FormSlots|null
     */
    private function slotsOf(SetupImportContext $context): ?array
    {
        if (! array_key_exists('lesson_slots', $context->cache)) {
            $context->cache['lesson_slots'] = $this->slots->forForm($context->tenantId, $context->organization->id);
        }

        /** @var FormSlots|null $slots */
        $slots = $context->cache['lesson_slots'];

        return $slots;
    }

    /**
     * @return list<array{title: string, header: list<string>, rows: list<list<string>>}>
     */
    private function slotReference(SetupImportContext $context): array
    {
        $slots = $this->slotsOf($context);

        if ($slots === null) {
            return [];
        }

        $rows = [];

        foreach ($slots['days'] as $day => $list) {
            foreach ($list as $slot) {
                $rows[] = [ScheduleEntry::dayName($day), (string) $slot['no'], ScheduleEntry::displayTime($slot['start']).'–'.ScheduleEntry::displayTime($slot['end'])];
            }
        }

        return [[
            'title' => 'Jam pelajaran'.($slots['set'] === null ? '' : " paket {$slots['set']}").' (untuk kolom jam_ke_mulai & jam_ke_selesai)',
            'header' => ['Hari', 'Jam ke', 'Waktu'],
            'rows' => $rows,
        ]];
    }

    /**
     * Kolom jam_mulai & jam_selesai (jam bebas).
     *
     * @param  array<string, mixed>  $values
     * @return TimeCells
     */
    private static function readTimes(array $values): array
    {
        $errors = [];
        $times = [self::START => null, self::END => null];

        foreach ([self::START => ['Jam mulai', '07:00'], self::END => ['Jam selesai', '08:20']] as $key => [$label, $example]) {
            $raw = $values[$key] ?? null;
            $times[$key] = self::parseTime($raw);

            if (ImportCell::isEmpty($raw)) {
                $errors[] = ['label' => $label, 'message' => 'Wajib diisi.'];
            } elseif ($times[$key] === null) {
                $errors[] = ['label' => $label, 'message' => "Format jam tidak dikenali. Tulis JJ:MM, mis. {$example}."];
            }
        }

        [$start, $end] = [$times[self::START], $times[self::END]];

        if ($start !== null && $end !== null && $end <= $start) {
            $errors[] = ['label' => 'Jam selesai', 'message' => 'Jam selesai harus sesudah jam mulai.'];
        }

        return [
            'start' => $start, 'end' => $end, 'from' => null, 'to' => null, 'jp' => null, 'errors' => $errors,
            'cells' => [self::START => $start ?? ImportCell::text($values[self::START] ?? null), self::END => $end ?? ImportCell::text($values[self::END] ?? null)],
        ];
    }

    /**
     * Kolom jam_ke_mulai & jam_ke_selesai (metode slot).
     *
     * @param  array<string, mixed>  $values
     * @param  FormSlots  $slots
     * @param  int|null  $day  null = hari belum terbaca, nomornya belum bisa dicocokkan
     * @return TimeCells
     */
    private static function readSlots(array $values, array $slots, ?int $day): array
    {
        $errors = [];
        $numbers = [];
        $list = $day === null ? [] : ($slots['days'][$day] ?? []);

        foreach ([self::SLOT_FROM => 'Dari jam ke', self::SLOT_TO => 'Sampai jam ke'] as $key => $label) {
            $text = ImportCell::text($values[$key] ?? null);
            $numbers[$key] = $text !== null && preg_match('/^[1-9]\d?$/', $text) === 1 ? (int) $text : null;

            if ($text === null) {
                $errors[] = ['label' => $label, 'message' => 'Wajib diisi.'];
            } elseif ($numbers[$key] === null) {
                $errors[] = ['label' => $label, 'message' => 'Isi nomor jam pelajaran, mis. 1 (bukan jam seperti 07:00).'];
            } elseif ($list !== [] && ! in_array($numbers[$key], array_column($list, 'no'), true)) {
                $errors[] = ['label' => $label, 'message' => "Jam ke-{$text} tidak ada pada hari ".ScheduleEntry::dayName((int) $day).' (terakhir jam ke-'.count($list).').'];
            }
        }

        [$from, $to] = [$numbers[self::SLOT_FROM], $numbers[self::SLOT_TO]];
        $result = [
            'start' => null, 'end' => null, 'from' => $from, 'to' => $to, 'jp' => null, 'errors' => $errors,
            'cells' => [self::SLOT_FROM => ImportCell::text($values[self::SLOT_FROM] ?? null), self::SLOT_TO => ImportCell::text($values[self::SLOT_TO] ?? null)],
        ];

        if ($errors !== [] || $day === null || $from === null || $to === null) {
            return $result;
        }

        try {
            return [...$result, ...LessonSlots::pick($list, $day, $from, $to)];
        } catch (ClassException $exception) {
            return [...$result, 'errors' => [['label' => 'Jam ke', 'message' => $exception->getMessage()]]];
        }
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
