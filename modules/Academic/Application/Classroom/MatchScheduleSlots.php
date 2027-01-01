<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\HR\Contracts\TeachingPayRules;
use stdClass;

/**
 * Cocokkan jadwal lama dengan slot (PRD-002 §27.3, AC-14b-2): baris jadwal yang jamnya tepat satu blok slot diisi
 * jumlah JP-nya. Tidak otomatis karena bisa mengubah honor: pengelola melihat JP sebelum/sesudah per guru dulu.
 *
 * - Cakupan: kelas aktif di tahun ajaran yang belum berakhir; jadwal reguler dan periode khusus yang belum selesai.
 * - Hari & jam tidak pernah diubah. Jadwal di luar slot dibiarkan. Catatan presensi mengajar lama tidak disentuh.
 * - Salinan periode khusus juga mendapat JP jadwal reguler asalnya, untuk honor pilihan "Tetap".
 *
 * Hak akses (academic.classes.manage di lembaga itu) dicek pemanggil.
 *
 * @phpstan-type TeacherRow array{name: string, before: int, after: int}
 * @phpstan-type Section array{name: string, filled: int, off_slot: int, teachers: list<TeacherRow>}
 * @phpstan-type Preview array{signature: string, filled: int, off_slot: int, off_classes: list<string>, minutes_per_jp: int, sections: list<Section>}
 * @phpstan-type Change array{id: string, day: int, start: string, end: string, jp: int|null, source_jp: int|null}
 */
final class MatchScheduleSlots
{
    public function __construct(
        private readonly LessonSlots $slots,
        private readonly TeachingPayRules $payRules,
        private readonly ActiveEmployees $employees,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return Preview|null null = lembaga ini tidak memakai metode slot
     */
    public function preview(string $tenantId, string $organizationId): ?array
    {
        return $this->compute($tenantId, $organizationId)['preview'] ?? null;
    }

    /**
     * @param  string  $signature  tanda pratinjau yang dilihat pengguna; berbeda = jadwal/slot berubah sesudahnya
     * @return int jumlah jadwal yang diisi
     *
     * @throws ClassException
     */
    public function apply(string $tenantId, string $organizationId, string $signature): int
    {
        return DB::transaction(function () use ($tenantId, $organizationId, $signature): int {
            // Kunci yang sama dengan perubahan paket jam, supaya slotnya tidak berganti di tengah jalan.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ac-lesson-slots:'.$organizationId]);
            $result = $this->compute($tenantId, $organizationId);

            if ($result === null) {
                throw ClassException::make('form', 'Lembaga ini tidak memakai metode slot.');
            }

            if ($result['changes'] === []) {
                throw ClassException::make('form', 'Semua jadwal yang cocok sudah punya jumlah JP.');
            }

            if (! hash_equals($result['preview']['signature'], $signature)) {
                throw ClassException::make('form', 'Jadwal atau jam pelajaran berubah sejak pratinjau dibuka. Periksa pratinjau terbaru, lalu ulangi.');
            }

            foreach ($result['changes'] as $change) {
                $updated = DB::table('ac_schedule_entries')
                    ->where('id', $change['id'])
                    ->where('day_of_week', $change['day'])
                    ->where('start_time', $change['start'])
                    ->where('end_time', $change['end'])
                    ->update(['jp_count' => $change['jp'], 'source_jp_count' => $change['source_jp'], 'updated_at' => now()]);

                if ($updated !== 1) {
                    throw ClassException::make('form', 'Ada jadwal yang sedang diubah orang lain. Muat ulang halaman, lalu ulangi.');
                }
            }

            $set = DB::table('ac_lesson_slot_sets')->where('organization_id', $organizationId)->where('is_regular', true)->first(['id', 'name']);
            $this->audit->record(
                AcademicAuditAction::SCHEDULE_SLOTS_MATCHED,
                AcademicAuditAction::SUBJECT_SLOT_SET,
                (string) $set?->id,
                ['nama' => (string) $set?->name, 'jumlah_jadwal' => count($result['changes'])],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return count($result['changes']);
        });
    }

    /**
     * @return array{preview: Preview, changes: list<Change>}|null
     */
    private function compute(string $tenantId, string $organizationId): ?array
    {
        $regular = $this->slots->forForm($tenantId, $organizationId);

        if ($regular === null) {
            return null;
        }

        $minutesPerJp = $this->payRules->minutesPerJp($tenantId, $organizationId);
        $today = BusinessClock::todayString();
        $periods = SchedulePeriod::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('end_date', '>=', $today)
            ->orderBy('start_date')
            ->get()
            ->keyBy('id');

        $rows = DB::table('ac_schedule_entries as e')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->where('e.tenant_id', $tenantId)
            ->where('e.organization_id', $organizationId)
            ->where('c.is_active', true)
            ->where('y.end_date', '>=', $today)
            ->where(fn ($query) => $query->whereNull('e.schedule_period_id')->orWhereIn('e.schedule_period_id', $periods->keys()->all()))
            ->orderBy('e.id')
            ->get(['e.*', 'c.name as class_name', 'cs.teacher_employee_id'])
            ->groupBy(fn (stdClass $row): string => (string) $row->schedule_period_id);

        $changes = [];
        $sections = [];
        $offClasses = [];

        foreach (['' => null] + $periods->all() as $periodId => $period) {
            $days = $period === null ? $regular['days'] : ($this->slots->forForm($tenantId, $organizationId, $period)['days'] ?? []);
            $filled = 0;
            $off = 0;
            /** @var array<string, array{before: int, after: int, changed: bool}> $teachers */
            $teachers = [];
            $seenGroups = [];

            foreach ($rows->get((string) $periodId, collect()) as $row) {
                $day = (int) $row->day_of_week;
                $current = $row->jp_count === null ? null : (int) $row->jp_count;
                $source = $row->source_jp_count === null ? null : (int) $row->source_jp_count;
                $match = LessonSlots::jpOf($days[$day] ?? [], substr((string) $row->start_time, 0, 5), substr((string) $row->end_time, 0, 5));
                $jp = $match ?? $current;
                $sourceJp = $source ?? ($row->source_start_time === null ? null : LessonSlots::jpOf(
                    $regular['days'][$day] ?? [], substr((string) $row->source_start_time, 0, 5), substr((string) $row->source_end_time, 0, 5),
                ));
                $changed = $jp !== $current || $sourceJp !== $source;

                if ($match === null) {
                    $off++;
                    $offClasses[(string) $row->class_name] = ($offClasses[(string) $row->class_name] ?? 0) + 1;
                }

                if ($changed) {
                    $filled++;
                    $changes[] = [
                        'id' => (string) $row->id, 'day' => $day, 'start' => (string) $row->start_time, 'end' => (string) $row->end_time,
                        'jp' => $jp, 'source_jp' => $sourceJp,
                    ];
                }

                // Gabungan dihitung sekali per guru, sama dengan honor (AC-12).
                if ($row->teacher_employee_id === null || ($row->schedule_group_id !== null && isset($seenGroups[(string) $row->schedule_group_id]))) {
                    continue;
                }

                if ($row->schedule_group_id !== null) {
                    $seenGroups[(string) $row->schedule_group_id] = true;
                }

                $fromDuration = intdiv(intdiv(strtotime('1970-01-01 '.$row->end_time.' UTC') - strtotime('1970-01-01 '.$row->start_time.' UTC'), 60), $minutesPerJp);
                $teacher = $teachers[(string) $row->teacher_employee_id] ?? ['before' => 0, 'after' => 0, 'changed' => false];
                $teachers[(string) $row->teacher_employee_id] = [
                    'before' => $teacher['before'] + ($current ?? $fromDuration),
                    'after' => $teacher['after'] + ($jp ?? $fromDuration),
                    'changed' => $teacher['changed'] || $changed,
                ];
            }

            if ($filled === 0 && $off === 0) {
                continue;
            }

            $sections[] = [
                'name' => $period === null ? 'Jadwal reguler' : $period->name,
                'filled' => $filled,
                'off_slot' => $off,
                'teachers' => $this->teacherRows($tenantId, $teachers),
            ];
        }

        uksort($offClasses, strnatcasecmp(...));

        return [
            'changes' => $changes,
            'preview' => [
                'signature' => hash('sha256', $minutesPerJp.'|'.json_encode($changes, JSON_THROW_ON_ERROR)),
                'filled' => count($changes),
                'off_slot' => array_sum($offClasses),
                'off_classes' => array_map(fn (string|int $name, int $count): string => "{$name} ({$count})", array_keys($offClasses), $offClasses),
                'minutes_per_jp' => $minutesPerJp,
                'sections' => $sections,
            ],
        ];
    }

    /**
     * Guru yang jadwalnya ikut diisi; yang jumlah JP-nya berubah didahulukan.
     *
     * @param  array<string, array{before: int, after: int, changed: bool}>  $teachers
     * @return list<TeacherRow>
     */
    private function teacherRows(string $tenantId, array $teachers): array
    {
        $teachers = array_filter($teachers, fn (array $teacher): bool => $teacher['changed']);
        $names = $this->employees->describe($tenantId, array_map(strval(...), array_keys($teachers)));
        $rows = [];

        foreach ($teachers as $id => $teacher) {
            $rows[] = ['name' => $names[$id]['name'] ?? '–', 'before' => $teacher['before'], 'after' => $teacher['after']];
        }

        usort($rows, fn (array $a, array $b): int => [$a['before'] === $a['after'], mb_strtolower($a['name'])] <=> [$b['before'] === $b['after'], mb_strtolower($b['name'])]);

        return $rows;
    }
}
