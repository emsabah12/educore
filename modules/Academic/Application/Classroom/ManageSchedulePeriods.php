<?php

namespace Modules\Academic\Application\Classroom;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Application\Calendar\AcademicCalendarResolver;
use Modules\Academic\Application\Student\StudentInput;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use stdClass;

/**
 * Periode jadwal khusus sebuah lembaga, mis. "Ramadan 1448" (PRD-002 §27.2, AC-14c-1b).
 *
 * - Dibuat sebagai DRAF; tahun ajarannya ditentukan dari tanggalnya. Periode satu lembaga tidak tumpang tindih.
 * - Cara "Dipendekkan": jadwal reguler disalin dengan jam baru dari tabel "jam lama → jam baru"; menyalin
 *   ulang mengganti seluruh isi periode. Jadwal reguler tidak pernah diubah.
 * - Mengaktifkan (boleh beberapa lembaga sekaligus) memeriksa semua bentrok guru: semua atau tidak sama sekali.
 * - Ditolak bila presensi/penunjukan pengganti dari jadwal yang akan berhenti berlaku sudah ada di rentangnya,
 *   supaya tidak ada catatan yang kehilangan pertemuannya.
 *
 * Hak akses (academic.classes.manage di lembaga periode) dicek pemanggil.
 *
 * @phpstan-import-type Period from EffectiveSchedule
 *
 * @phpstan-type Copied array{start: string, end: string, jp: int|null}
 * @phpstan-type TimeMap array<string, array{start: string, end: string}|null>
 */
final class ManageSchedulePeriods
{
    public const NAME_MAX_LENGTH = 100;

    /** Paling banyak bentrok yang disebut dalam satu pesan. */
    private const LISTED_CLASHES = 5;

    public function __construct(
        private readonly AcademicCalendarResolver $calendars,
        private readonly EffectiveSchedule $effective,
        private readonly ScheduleConflicts $conflicts,
        private readonly PeriodClashes $clashes,
        private readonly ScheduleGroups $groups,
        private readonly LessonSlots $slots,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ClassException
     */
    public function create(string $tenantId, string $organizationId, string $name, string $start, string $end): SchedulePeriod
    {
        $name = $this->cleanName($name);
        $this->assertDates($start, $end);

        return DB::transaction(function () use ($tenantId, $organizationId, $name, $start, $end): SchedulePeriod {
            $this->lockOrganizations([$organizationId]);
            $year = $this->yearFor($tenantId, $organizationId, $start, $end);
            $this->assertNoOverlap($organizationId, $start, $end, null);

            $period = new SchedulePeriod;
            $period->fill([
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'academic_year_id' => $year->id,
                'name' => $name,
                'start_date' => $start,
                'end_date' => $end,
                'status' => SchedulePeriod::DRAFT,
            ]);
            $period->save();
            $this->record(AcademicAuditAction::SCHEDULE_PERIOD_ADDED, $period);

            return $period;
        });
    }

    /**
     * Draf: nama & tanggal bebas. Aktif: nama dan tanggal selesai saja (tidak sebelum hari ini).
     *
     * @return bool true bila berubah
     *
     * @throws ClassException
     */
    public function update(string $tenantId, string $periodId, string $name, string $start, string $end): bool
    {
        $name = $this->cleanName($name);

        return DB::transaction(function () use ($tenantId, $periodId, $name, $start, $end): bool {
            $period = $this->lock($tenantId, $periodId);
            $oldStart = $period->start_date->toDateString();
            $oldEnd = $period->end_date->toDateString();

            if ($period->name === $name && $oldStart === $start && $oldEnd === $end) {
                return false;
            }

            if ($oldStart !== $start || $oldEnd !== $end) {
                if ($period->status === SchedulePeriod::ACTIVE) {
                    if ($oldEnd < BusinessClock::todayString()) {
                        throw ClassException::make('end_date', 'Periode ini sudah selesai, tanggalnya tidak bisa diubah.');
                    }

                    if ($oldStart !== $start) {
                        throw ClassException::make('start_date', 'Tanggal mulai periode aktif tidak bisa diubah. Kembalikan ke draf dulu.');
                    }
                }

                $this->assertDates($start, $end);
                $year = $this->yearFor($tenantId, $period->organization_id, $start, $end);
                $this->assertNoOverlap($period->organization_id, $start, $end, $period->id);

                if ($year->id !== $period->academic_year_id) {
                    if (ScheduleEntry::query()->withoutGlobalScope('tenant')->where('schedule_period_id', $period->id)->exists()) {
                        throw ClassException::make('start_date', 'Periode yang sudah berisi jadwal tidak bisa dipindah ke tahun ajaran lain. Hapus lalu buat yang baru.');
                    }

                    $period->academic_year_id = $year->id;
                }
            }

            if ($period->status === SchedulePeriod::ACTIVE && $oldEnd !== $end) {
                // Dipendekkan: jadwal reguler kembali berlaku lebih cepat. Diperpanjang: kebalikannya.
                $end < $oldEnd
                    ? $this->assertNoRecords($period, self::nextDay($end), $oldEnd, ofPeriod: true)
                    : $this->assertNoRecords($period, self::nextDay($oldEnd), $end, ofPeriod: false);

                $periods = array_map(
                    fn (array $item): array => $item['id'] === $period->id ? [...$item, 'end' => $end] : $item,
                    $this->effective->periods($tenantId),
                );
                $this->assertNoClash($tenantId, [$period->organization_id], $periods, 'end_date');
            }

            $period->fill(['name' => $name, 'start_date' => $start, 'end_date' => $end]);
            $period->save();
            $this->record(AcademicAuditAction::SCHEDULE_PERIOD_UPDATED, $period);

            return true;
        });
    }

    /**
     * Paket jam yang dipakai form jadwal periode ini (metode slot, AC-14b). Jadwal yang sudah tersimpan tidak berubah.
     *
     * @param  string|null  $slotSetId  null = paket reguler
     * @return bool true bila berubah
     *
     * @throws ClassException
     */
    public function useSlotSet(string $tenantId, string $periodId, ?string $slotSetId): bool
    {
        return DB::transaction(function () use ($tenantId, $periodId, $slotSetId): bool {
            $period = $this->lock($tenantId, $periodId);

            if ($period->end_date->toDateString() < BusinessClock::todayString()) {
                throw ClassException::make('slot_set_id', 'Periode ini sudah selesai, paket jamnya tidak bisa diubah.');
            }

            $name = null;

            if ($slotSetId !== null) {
                $name = Str::isUuid($slotSetId)
                    ? DB::table('ac_lesson_slot_sets')->where('organization_id', $period->organization_id)->where('id', $slotSetId)->lockForUpdate()->value('name')
                    : null;

                if (! is_string($name)) {
                    throw ClassException::make('slot_set_id', 'Pilih paket jam milik lembaga ini.');
                }
            }

            if ($period->slot_set_id === $slotSetId) {
                return false;
            }

            $period->slot_set_id = $slotSetId;
            $period->save();
            $this->record(AcademicAuditAction::SCHEDULE_PERIOD_UPDATED, $period, ['paket_jam' => $name ?? 'Reguler']);

            return true;
        });
    }

    /**
     * Hapus draf beserta isinya.
     *
     * @throws ClassException
     */
    public function delete(string $tenantId, string $periodId): string
    {
        return DB::transaction(function () use ($tenantId, $periodId): string {
            $period = $this->lock($tenantId, $periodId);
            $this->assertDraft($period);
            $period->delete();
            $this->record(AcademicAuditAction::SCHEDULE_PERIOD_REMOVED, $period);

            return $period->name;
        });
    }

    /**
     * Isi periode dari jadwal reguler dengan jam baru ("Dipendekkan"). Isi lama diganti seluruhnya.
     *
     * @param  TimeMap  $map  "07:00-08:20" → jam baru, atau null = tidak disalin. Semua jam reguler wajib ada.
     * @return int jumlah baris jadwal
     *
     * @throws ClassException
     */
    public function copyRegular(string $tenantId, string $periodId, array $map): int
    {
        return DB::transaction(function () use ($tenantId, $periodId, $map): int {
            $period = $this->lock($tenantId, $periodId);
            $this->assertDraft($period);

            $rows = $this->regularRows($period);

            if ($rows === []) {
                throw ClassException::make('times', 'Lembaga ini belum punya jadwal reguler di kelas aktif, jadi belum ada yang bisa disalin.');
            }

            $this->assertMap($rows, $map);

            // JP menurut paket jam periode ini (metode slot, AC-14b); jam di luar slot tanpa JP.
            $slotDays = $this->slots->forForm($tenantId, $period->organization_id, $period)['days'] ?? [];
            $copies = [];

            foreach ($rows as $row) {
                $times = $map[self::timeKey((string) $row->start_time, (string) $row->end_time)] ?? null;

                if ($times !== null) {
                    $copies[] = [$row, $times + ['jp' => LessonSlots::jpOf($slotDays[(int) $row->day_of_week] ?? [], $times['start'], $times['end'])]];
                }
            }

            if ($copies === []) {
                throw ClassException::make('times', 'Semua jam dilewati, jadi tidak ada jadwal yang disalin.');
            }

            return $this->fill($period, $copies);
        });
    }

    /**
     * Isi periode dari jadwal reguler menurut nomor jam pelajaran (metode slot, AC-14b-2): jam ke-1–2 reguler menjadi
     * jam ke-1–2 di paket jam periode pada hari yang sama. Isi lama diganti seluruhnya.
     *
     * @param  bool  $skipProblems  true = jadwal bermasalah (lihat slotPlan) sengaja dilewati
     * @return int jumlah baris jadwal
     *
     * @throws ClassException
     */
    public function copyBySlot(string $tenantId, string $periodId, bool $skipProblems): int
    {
        return DB::transaction(function () use ($tenantId, $periodId, $skipProblems): int {
            $period = $this->lock($tenantId, $periodId);
            $this->assertDraft($period);
            $plan = $this->slotPlan($period);

            if ($plan === null) {
                throw ClassException::make('form', 'Lembaga ini tidak memakai metode slot.');
            }

            if ($plan['problems'] !== [] && ! $skipProblems) {
                throw ClassException::make('skip_problems', count($plan['problems']).' jadwal tidak bisa disalin. Perbaiki dulu, atau centang untuk melewatinya.');
            }

            if ($plan['copies'] === []) {
                throw ClassException::make('form', 'Tidak ada jadwal reguler yang bisa disalin menurut nomor jam.');
            }

            return $this->fill($period, $plan['copies']);
        });
    }

    /**
     * Rencana salin menurut nomor jam: yang siap disalin dan yang bermasalah beserta alasannya.
     *
     * @return array{copies: list<array{0: stdClass, 1: Copied}>, problems: list<array{class: string, subject: string, day: int, time: string, reason: string}>}|null
     *                                                                                                                                                                null = lembaga ini tidak memakai metode slot
     */
    public function slotPlan(SchedulePeriod $period): ?array
    {
        $regular = $this->slots->forForm($period->tenant_id, $period->organization_id);
        $target = $this->slots->forForm($period->tenant_id, $period->organization_id, $period);

        if ($regular === null || $target === null) {
            return null;
        }

        $copies = [];
        $problems = [];

        foreach ($this->regularRows($period) as $row) {
            $day = (int) $row->day_of_week;
            $slots = $target['days'][$day] ?? [];
            $block = LessonSlots::blockOf($regular['days'][$day] ?? [], substr((string) $row->start_time, 0, 5), substr((string) $row->end_time, 0, 5));
            $reason = match (true) {
                $block === null => 'Di luar slot',
                ($slots === [] ? 0 : $slots[count($slots) - 1]['no']) < $block['to'] => self::slotLabel($block)." tidak ada di paket {$target['set']}",
                default => null,
            };

            if ($block !== null && $reason === null) {
                try {
                    $copies[] = [$row, LessonSlots::pick($slots, $day, $block['from'], $block['to'])];
                } catch (ClassException) {
                    $reason = self::slotLabel($block)." terpotong istirahat di paket {$target['set']}";
                }
            }

            if ($reason !== null) {
                $problems[] = [
                    'class' => (string) $row->class_name,
                    'subject' => (string) $row->subject,
                    'day' => $day,
                    'time' => self::timeKey((string) $row->start_time, (string) $row->end_time),
                    'reason' => $reason,
                ];
            }
        }

        usort($problems, fn (array $a, array $b): int => strnatcasecmp($a['class'], $b['class']) ?: [$a['day'], $a['time']] <=> [$b['day'], $b['time']]);

        return ['copies' => $copies, 'problems' => $problems];
    }

    /**
     * Aktifkan satu atau beberapa periode draf sekaligus.
     *
     * @param  list<string>  $periodIds
     * @return list<string> nama periode
     *
     * @throws ClassException
     */
    public function activate(string $tenantId, array $periodIds): array
    {
        $periodIds = array_values(array_unique($periodIds));
        sort($periodIds);

        if ($periodIds === []) {
            throw ClassException::make('period_ids', 'Pilih periode yang akan diaktifkan.');
        }

        return DB::transaction(function () use ($tenantId, $periodIds): array {
            $periods = array_map(fn (string $id): SchedulePeriod => $this->lock($tenantId, $id), $periodIds);

            foreach ($periods as $period) {
                if ($period->status !== SchedulePeriod::DRAFT) {
                    throw ClassException::make('period_ids', "Periode {$this->label($period)} sudah aktif.");
                }

                if ($period->end_date->toDateString() < BusinessClock::todayString()) {
                    throw ClassException::make('period_ids', "Tanggal selesai periode {$this->label($period)} sudah lewat.");
                }

                if (! ScheduleEntry::query()->withoutGlobalScope('tenant')->where('schedule_period_id', $period->id)->exists()) {
                    throw ClassException::make('period_ids', "Periode {$this->label($period)} belum berisi jadwal. Salin dulu dari jadwal reguler.");
                }

                $this->assertNoRecords($period, $period->start_date->toDateString(), $period->end_date->toDateString(), ofPeriod: false);
            }

            $organizationIds = array_values(array_unique(array_map(fn (SchedulePeriod $period): string => $period->organization_id, $periods)));
            $this->assertNoClash($tenantId, $organizationIds, $this->effective->periods($tenantId, $periodIds), 'period_ids');

            foreach ($periods as $period) {
                $period->status = SchedulePeriod::ACTIVE;
                $period->save();
                $this->record(AcademicAuditAction::SCHEDULE_PERIOD_ACTIVATED, $period);
            }

            return array_map(fn (SchedulePeriod $period): string => $period->name, $periods);
        });
    }

    /**
     * Kembalikan periode aktif yang belum mulai ke draf.
     *
     * @throws ClassException
     */
    public function backToDraft(string $tenantId, string $periodId): string
    {
        return DB::transaction(function () use ($tenantId, $periodId): string {
            $period = $this->lock($tenantId, $periodId);

            if ($period->status !== SchedulePeriod::ACTIVE) {
                throw ClassException::make('form', 'Periode ini masih draf.');
            }

            if ($period->start_date->toDateString() <= BusinessClock::todayString()) {
                throw ClassException::make('form', 'Periode ini sudah berjalan, jadi tidak bisa dikembalikan ke draf. Majukan tanggal selesainya bila ingin berhenti lebih cepat.');
            }

            $this->assertNoRecords($period, $period->start_date->toDateString(), $period->end_date->toDateString(), ofPeriod: true);

            // Jadwal reguler lembaga ini berlaku lagi di rentang itu: bisa bentrok dengan periode lembaga lain.
            $remaining = array_values(array_filter($this->effective->periods($tenantId), fn (array $item): bool => $item['id'] !== $period->id));
            $this->assertNoClash($tenantId, [$period->organization_id], $remaining, 'form');

            $period->status = SchedulePeriod::DRAFT;
            $period->save();
            $this->record(AcademicAuditAction::SCHEDULE_PERIOD_DEACTIVATED, $period);

            return $period->name;
        });
    }

    /**
     * Baris reguler yang disalin: kelas aktif di lembaga & tahun ajaran periode.
     *
     * @return list<stdClass>
     */
    public function regularRows(SchedulePeriod $period): array
    {
        return array_values(EffectiveSchedule::regular(DB::table('ac_schedule_entries as e'))
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->join('ac_class_subjects as cs', 'cs.id', '=', 'e.class_subject_id')
            ->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->where('e.tenant_id', $period->tenant_id)
            ->where('e.organization_id', $period->organization_id)
            ->where('e.academic_year_id', $period->academic_year_id)
            ->where('c.is_active', true)
            ->orderBy('e.start_time')
            ->orderBy('e.end_time')
            ->orderBy('e.id')
            ->get(['e.class_id', 'c.name as class_name', 's.name as subject', 'e.class_subject_id', 'e.schedule_group_id', 'e.day_of_week', 'e.start_time', 'e.end_time', 'e.jp_count'])
            ->all());
    }

    /** "07:00:00", "08:20:00" → "07:00-08:20". */
    public static function timeKey(string $start, string $end): string
    {
        return substr($start, 0, 5).'-'.substr($end, 0, 5);
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    /**
     * Ganti seluruh isi draf dengan salinan jadwal reguler.
     *
     * @param  non-empty-list<array{0: stdClass, 1: Copied}>  $copies  baris reguler + jam barunya
     * @return int jumlah baris jadwal
     */
    private function fill(SchedulePeriod $period, array $copies): int
    {
        ScheduleEntry::query()->withoutGlobalScope('tenant')->where('schedule_period_id', $period->id)->delete();

        /** @var array<string, string> $groups gabungan reguler → gabungan baru */
        $groups = [];

        foreach ($copies as [$row, $times]) {
            $entry = new ScheduleEntry;
            $entry->fill([
                'tenant_id' => $period->tenant_id,
                'organization_id' => $period->organization_id,
                'academic_year_id' => $period->academic_year_id,
                'class_id' => (string) $row->class_id,
                'class_subject_id' => (string) $row->class_subject_id,
                'schedule_group_id' => $row->schedule_group_id === null ? null : ($groups[(string) $row->schedule_group_id] ??= (string) Str::uuid()),
                'schedule_period_id' => $period->id,
                'day_of_week' => (int) $row->day_of_week,
                'start_time' => $times['start'],
                'end_time' => $times['end'],
                'source_start_time' => (string) $row->start_time,
                'source_end_time' => (string) $row->end_time,
                'source_jp_count' => $row->jp_count === null ? null : (int) $row->jp_count,
                'jp_count' => $times['jp'],
            ]);
            $entry->save();
        }

        // Gabungan yang anggotanya tinggal satu kelas aktif menjadi jadwal biasa (AC-12).
        $this->groups->dissolveSingles($period->tenant_id);
        $this->record(AcademicAuditAction::SCHEDULE_PERIOD_FILLED, $period, ['jumlah_jadwal' => count($copies)]);

        return count($copies);
    }

    /**
     * @param  array{from: int, to: int}  $block
     */
    private static function slotLabel(array $block): string
    {
        return 'Jam ke-'.$block['from'].($block['to'] > $block['from'] ? '–'.$block['to'] : '');
    }

    /**
     * Semua jam reguler punya pasangan sah, dan tidak ada kelas yang jamnya jadi beririsan.
     *
     * @param  list<stdClass>  $rows
     * @param  TimeMap  $map
     */
    private function assertMap(array $rows, array $map): void
    {
        /** @var array<string, list<array{start: string, end: string, from: string, class: string}>> $slots kelas|hari → jam baru */
        $slots = [];

        foreach ($rows as $row) {
            $key = self::timeKey((string) $row->start_time, (string) $row->end_time);
            $label = str_replace([':', '-'], ['.', '–'], $key);

            if (! array_key_exists($key, $map)) {
                throw ClassException::make('times', "Jam baru untuk {$label} belum diisi. Muat ulang halaman bila jam ini tidak tampil.");
            }

            $times = $map[$key];

            if ($times === null) {
                continue;
            }

            if ($times['end'] <= $times['start']) {
                throw ClassException::make('times', "Jam baru untuk {$label}: jam selesai harus sesudah jam mulai.");
            }

            $slots[$row->class_id.'|'.$row->day_of_week][] = $times + ['from' => $label, 'class' => (string) $row->class_name];
        }

        foreach ($slots as $list) {
            usort($list, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

            for ($i = 1; $i < count($list); $i++) {
                if ($list[$i]['start'] < $list[$i - 1]['end']) {
                    throw ClassException::make('times', "Jam baru untuk {$list[$i - 1]['from']} dan {$list[$i]['from']} beririsan di kelas {$list[$i]['class']}.");
                }
            }
        }
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '') {
            throw ClassException::make('name', 'Nama periode wajib diisi, mis. Ramadan 1448.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw ClassException::make('name', 'Nama periode maksimal '.self::NAME_MAX_LENGTH.' karakter.');
        }

        return $name;
    }

    private function assertDates(string $start, string $end): void
    {
        if (! StudentInput::isDate($start)) {
            throw ClassException::make('start_date', 'Tanggal mulai tidak valid.');
        }

        if (! StudentInput::isDate($end)) {
            throw ClassException::make('end_date', 'Tanggal selesai tidak valid.');
        }

        if ($end < $start) {
            throw ClassException::make('end_date', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        if ($end < BusinessClock::todayString()) {
            throw ClassException::make('end_date', 'Tanggal selesai tidak boleh sebelum hari ini.');
        }
    }

    /**
     * Tahun ajaran di kalender lembaga yang memuat seluruh rentang.
     */
    private function yearFor(string $tenantId, string $organizationId, string $start, string $end): AcademicYear
    {
        $calendar = $this->calendars->calendarFor($tenantId, $organizationId);
        $year = $calendar === null ? null : AcademicYear::query()->withoutGlobalScope('tenant')
            ->where('calendar_id', $calendar->id)
            ->where('start_date', '<=', $start)
            ->where('end_date', '>=', $end)
            ->first();

        if (! $year instanceof AcademicYear) {
            throw ClassException::make('start_date', 'Tanggal periode harus seluruhnya di dalam satu tahun ajaran lembaga ini.');
        }

        return $year;
    }

    private function assertNoOverlap(string $organizationId, string $start, string $end, ?string $exceptId): void
    {
        $other = SchedulePeriod::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organizationId)
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->first();

        if ($other instanceof SchedulePeriod) {
            throw ClassException::make('start_date', "Tanggalnya tumpang tindih dengan periode {$other->name} (".self::range($other).').');
        }
    }

    private function assertDraft(SchedulePeriod $period): void
    {
        if ($period->status !== SchedulePeriod::DRAFT) {
            throw ClassException::make('form', 'Periode ini sudah aktif. Kembalikan ke draf dulu.');
        }
    }

    /**
     * Tolak bila presensi per pertemuan atau presensi mengajar (termasuk penunjukan pengganti) sudah tercatat
     * di rentang ini dari jadwal yang akan berhenti berlaku.
     *
     * @param  bool  $ofPeriod  true = catatan dari baris periode ini; false = dari jadwal selain periode ini
     */
    private function assertNoRecords(SchedulePeriod $period, string $from, string $until, bool $ofPeriod): void
    {
        $dates = [];

        foreach (['ac_teaching_records', 'ac_attendance_sessions'] as $table) {
            $query = DB::table($table.' as r')
                ->join('ac_schedule_entries as e', 'e.id', '=', 'r.schedule_entry_id')
                ->where('r.tenant_id', $period->tenant_id)
                ->where('e.organization_id', $period->organization_id)
                ->where('e.academic_year_id', $period->academic_year_id)
                ->whereBetween('r.date', [$from, $until]);

            $ofPeriod
                ? $query->where('e.schedule_period_id', $period->id)
                : $query->whereRaw('e.schedule_period_id IS DISTINCT FROM ?', [$period->id]);

            foreach ($query->distinct()->orderBy('r.date')->limit(5)->pluck('r.date') as $date) {
                $dates[substr((string) $date, 0, 10)] = true;
            }
        }

        if ($dates === []) {
            return;
        }

        $dates = array_keys($dates);
        sort($dates);

        throw ClassException::make('form', "Periode {$this->label($period)}: sudah ada presensi atau penunjukan guru pengganti pada "
            .implode(', ', array_map(self::date(...), array_slice($dates, 0, 5)))
            .' dari jadwal yang akan berhenti berlaku. Batalkan penunjukan penggantinya, atau pilih tanggal lain.');
    }

    /**
     * @param  list<string>  $organizationIds
     * @param  list<Period>  $periods
     */
    private function assertNoClash(string $tenantId, array $organizationIds, array $periods, string $field): void
    {
        foreach ($this->clashes->teacherIds($tenantId, $organizationIds) as $teacherId) {
            $this->conflicts->lockTeacher($teacherId);
        }

        $messages = $this->clashes->find($tenantId, $organizationIds, $periods);

        if ($messages === []) {
            return;
        }

        $more = count($messages) - self::LISTED_CLASHES;

        throw ClassException::make($field, implode("\n", array_slice($messages, 0, self::LISTED_CLASHES)).($more > 0 ? "\nDan {$more} bentrok lainnya." : ''));
    }

    private function lock(string $tenantId, string $periodId): SchedulePeriod
    {
        $find = fn (bool $lock): ?SchedulePeriod => Str::isUuid($periodId)
            ? SchedulePeriod::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($periodId)->when($lock, fn ($query) => $query->lockForUpdate())->first()
            : null;

        $period = $find(false);

        if ($period instanceof SchedulePeriod) {
            $this->lockOrganizations([$period->organization_id]);
            $period = $find(true);
        }

        if (! $period instanceof SchedulePeriod) {
            throw ClassException::make('form', 'Periode ini sudah tidak ada. Muat ulang halaman.');
        }

        return $period;
    }

    /**
     * Perubahan periode satu lembaga berjalan bergiliran (tumpang tindih tanggal tidak bisa lolos).
     *
     * @param  list<string>  $organizationIds
     */
    private function lockOrganizations(array $organizationIds): void
    {
        foreach ($organizationIds as $organizationId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ac-schedule-period:'.$organizationId]);
        }
    }

    private function label(SchedulePeriod $period): string
    {
        return $period->name.' ('.(string) DB::table('organizations')->where('id', $period->organization_id)->value('name').')';
    }

    private static function range(SchedulePeriod $period): string
    {
        return self::date($period->start_date->toDateString()).' – '.self::date($period->end_date->toDateString());
    }

    private static function date(string $date): string
    {
        return CarbonImmutable::parse($date)->settings(['locale' => 'id'])->translatedFormat('j F Y');
    }

    private static function nextDay(string $date): string
    {
        return CarbonImmutable::parse($date)->addDay()->toDateString();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, SchedulePeriod $period, array $extra = []): void
    {
        $this->audit->record(
            $action,
            AcademicAuditAction::SUBJECT_SCHEDULE_PERIOD,
            $period->id,
            ['nama' => $period->name, 'mulai' => $period->start_date->toDateString(), 'selesai' => $period->end_date->toDateString()] + $extra,
            organizationId: $period->organization_id,
            tenantId: $period->tenant_id,
        );
    }
}
