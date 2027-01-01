<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\ClassSubject;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;

/**
 * Jadwal pelajaran mingguan per kelas (PRD-002 §16 AC-3c): tambah, ubah, hapus baris jadwal.
 *
 * Aturan [OWNER, 2026-10-21]:
 * - Jam bebas per baris: hari (Senin–Ahad), jam mulai–selesai (selesai sesudah mulai), mapel kelas itu.
 * - Bentrok kelas dan bentrok guru (seluruh yayasan) ditolak; lihat ScheduleConflicts.
 * - Kelas tahun ajaran yang sudah lewat hanya bisa dilihat.
 *
 * Jadwal gabungan (PRD-002 §25, AC-12a): satu baris bisa digabung dengan kelas lain di lembaga & tahun
 * ajaran yang sama yang punya mapel yang sama dengan pengampu yang sama. Semua anggota disimpan sekaligus
 * (satu baris per kelas, `schedule_group_id` sama); ubah hari/jam berlaku untuk seluruh gabungan; kelas
 * yang dilepas dari gabungan kehilangan baris itu; gabungan yang tinggal satu kelas jadi jadwal biasa.
 *
 * Periode jadwal khusus (PRD-002 §27.2, AC-14c-2): baris bisa milik periode, mis. Ramadan. Di periode draf bentrok
 * guru dibiarkan (halaman periode menampilkannya sebagai peringatan, aktivasi memeriksanya); bentrok kelas tetap
 * ditolak. Di periode aktif semua bentrok ditolak. Isi periode yang sudah selesai tidak bisa diubah.
 *
 * Metode slot (PRD-002 §27.3, AC-14b): isian bisa berupa jam ke- pertama & terakhir; yang disimpan tetap jam
 * mulai–selesai, ditambah jumlah JP-nya. Isian jam (jam bebas, impor) di lembaga bermetode slot ikut mendapat
 * JP bila tepat satu blok slot. Di lembaga jam bebas JP yang sudah tersimpan bertahan selama jamnya tidak diubah.
 *
 * Hak akses (academic.classes.manage di lembaga kelas) dicek pemanggil lewat Gate.
 */
final class ManageSchedule
{
    public function __construct(
        private readonly ScheduleConflicts $conflicts,
        private readonly ScheduleGroups $groups,
        private readonly LessonSlots $slots,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ClassException
     */
    public function add(string $tenantId, string $classId, ScheduleData $data, ?string $periodId = null): ScheduleEntry
    {
        return DB::transaction(function () use ($tenantId, $classId, $data, $periodId): ScheduleEntry {
            $period = $this->lockPeriod($tenantId, $periodId);
            [$class, $year] = $this->lockEditableClass($tenantId, $classId);

            if ($period !== null && ($period->organization_id !== $class->organization_id || $period->academic_year_id !== $class->academic_year_id)) {
                throw ClassException::make('form', 'Kelas ini bukan kelas di lembaga dan tahun ajaran periode jadwal khusus itu.');
            }

            [$start, $end, $jp] = $this->times($class, $period, $data);
            $classSubject = $this->classSubjectOf($class, $data->classSubjectId);
            $targets = [$class->id => [$class, $classSubject], ...$this->joinedClasses($tenantId, $class, $classSubject, $data->joinClassIds)];
            $groupId = count($targets) > 1 ? (string) Str::uuid() : null;

            $this->assertTargetsFree($tenantId, $class, $year, $classSubject, $targets, [], $data->day, $start, $end, null, null, $period);

            $created = null;

            foreach ($targets as [$targetClass, $targetSubject]) {
                $entry = $this->newEntry($tenantId, $targetClass, $targetSubject, $groupId, $data->day, $start, $end, $jp, $period?->id);
                $created ??= $entry;
            }

            $names = $this->classNames($targets);

            foreach ($targets as [$targetClass, $targetSubject]) {
                $this->record(AcademicAuditAction::SCHEDULE_ENTRY_ADDED, $targetClass, $targetSubject, $data->day, $start, $end, $names, $period);
            }

            /** @var ScheduleEntry $created */
            return $created;
        });
    }

    /**
     * @return bool true bila berubah
     *
     * @throws ClassException
     */
    public function update(string $tenantId, string $entryId, ScheduleData $data): bool
    {
        return DB::transaction(function () use ($tenantId, $entryId, $data): bool {
            $period = $this->lockPeriodOf($tenantId, $entryId);
            $entry = $this->lockEntry($tenantId, $entryId);
            [$class, $year] = $this->lockEditableClass($tenantId, $entry->class_id);
            [$start, $end, $jp] = $this->times($class, $period, $data, $entry);
            $groupId = $entry->schedule_group_id;

            if ($groupId !== null && $data->classSubjectId !== $entry->class_subject_id) {
                throw ClassException::make('class_subject_id', 'Mapel jadwal gabungan tidak bisa diganti. Hapus jadwalnya lalu buat yang baru.');
            }

            $classSubject = $this->classSubjectOf($class, $data->classSubjectId);

            /** @var array<string, ScheduleEntry> $current kelas => baris anggota sekarang */
            $current = [$class->id => $entry];

            if ($groupId !== null) {
                foreach (ScheduleEntry::query()->withoutGlobalScope('tenant')->where('schedule_group_id', $groupId)->lockForUpdate()->get() as $member) {
                    $current[$member->class_id] = $member;
                }
            }

            $targets = [$class->id => [$class, $classSubject], ...$this->joinedClasses($tenantId, $class, $classSubject, $data->joinClassIds)];

            $sameMembers = count($targets) === count($current) && array_diff(array_keys($targets), array_keys($current)) === [];
            $unchanged = $sameMembers
                && $entry->class_subject_id === $classSubject->id
                && $entry->day_of_week === $data->day
                && substr($entry->start_time, 0, 5) === $start
                && substr($entry->end_time, 0, 5) === $end
                && $entry->jp_count === $jp;

            if ($unchanged) {
                return false;
            }

            $this->assertTargetsFree($tenantId, $class, $year, $classSubject, $targets, $current, $data->day, $start, $end, $groupId === null ? $entry->id : null, $groupId, $period);

            $newGroupId = count($targets) > 1 ? ($groupId ?? (string) Str::uuid()) : null;
            $names = $this->classNames($targets);

            // Kelas yang dilepas dari gabungan kehilangan baris jadwal ini.
            foreach ($current as $memberClassId => $member) {
                if (! isset($targets[$memberClassId])) {
                    [$memberClass, $memberSubject] = $this->classAndSubjectOf($member);
                    $member->delete();
                    $this->record(AcademicAuditAction::SCHEDULE_ENTRY_REMOVED, $memberClass, $memberSubject, $member->day_of_week, substr($member->start_time, 0, 5), substr($member->end_time, 0, 5), [], $period);
                }
            }

            // Jam reguler asal salinan (honor "Tetap", AC-14c-1c) ikut pelajarannya: tetap walaupun hari/jam digeser,
            // dikosongkan bila mapelnya diganti.
            $source = $entry->class_subject_id === $classSubject->id
                ? ['source_start_time' => $entry->source_start_time, 'source_end_time' => $entry->source_end_time, 'source_jp_count' => $entry->source_jp_count]
                : ['source_start_time' => null, 'source_end_time' => null, 'source_jp_count' => null];

            foreach ($targets as $targetClassId => [$targetClass, $targetSubject]) {
                $member = $current[$targetClassId] ?? null;

                if ($member === null) {
                    $this->newEntry($tenantId, $targetClass, $targetSubject, $newGroupId, $data->day, $start, $end, $jp, $period?->id, $source);
                    $this->record(AcademicAuditAction::SCHEDULE_ENTRY_ADDED, $targetClass, $targetSubject, $data->day, $start, $end, $names, $period);

                    continue;
                }

                $member->fill([
                    'class_subject_id' => $targetSubject->id,
                    'schedule_group_id' => $newGroupId,
                    'day_of_week' => $data->day,
                    'start_time' => $start,
                    'end_time' => $end,
                    'jp_count' => $jp,
                    ...$source,
                ]);
                $member->save();
                $this->record(AcademicAuditAction::SCHEDULE_ENTRY_UPDATED, $targetClass, $targetSubject, $data->day, $start, $end, $names, $period);
            }

            return true;
        });
    }

    /**
     * Hapus baris jadwal di kelas ini saja. Kelas lain dalam gabungan tetap; bila tinggal satu kelas,
     * barisnya menjadi jadwal biasa.
     *
     * @throws ClassException
     */
    public function remove(string $tenantId, string $entryId): void
    {
        DB::transaction(function () use ($tenantId, $entryId): void {
            $period = $this->lockPeriodOf($tenantId, $entryId);
            $entry = $this->lockEntry($tenantId, $entryId);
            [$class] = $this->lockEditableClass($tenantId, $entry->class_id);
            $classSubject = ClassSubject::query()->withoutGlobalScope('tenant')->whereKey($entry->class_subject_id)->firstOrFail();
            $names = $entry->schedule_group_id === null
                ? []
                : array_column($this->groups->members([$entry->schedule_group_id])[$entry->schedule_group_id] ?? [], 'class_name');

            $entry->delete();
            $this->groups->dissolveSingles($tenantId);

            $this->record(
                AcademicAuditAction::SCHEDULE_ENTRY_REMOVED,
                $class,
                $classSubject,
                $entry->day_of_week,
                substr($entry->start_time, 0, 5),
                substr($entry->end_time, 0, 5),
                $names,
                $period,
            );
        });
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    /**
     * Jam mulai, jam selesai, dan jumlah JP dari isian (jam ke- atau jam bebas).
     *
     * @param  ScheduleEntry|null  $entry  baris yang sedang diubah
     * @return array{0: string, 1: string, 2: int|null}
     */
    private function times(SchoolClass $class, ?SchedulePeriod $period, ScheduleData $data, ?ScheduleEntry $entry = null): array
    {
        if ($data->slotFrom !== null && $data->slotTo !== null) {
            $this->assertDay($data->day);
            $block = $this->slots->resolve($class->organization_id, $period, $data->day, $data->slotFrom, $data->slotTo);

            return [$block['start'], $block['end'], $block['jp']];
        }

        [$start, $end] = $this->assertValidInput($data);
        $jp = $this->slots->match($class->tenant_id, $class->organization_id, $period, $data->day, $start, $end);

        // Jam tidak diubah: JP yang sudah tersimpan tetap, mis. lembaga pindah ke jam bebas lalu pengampunya diganti.
        if ($jp === null && $entry !== null && $entry->day_of_week === $data->day
            && substr($entry->start_time, 0, 5) === $start && substr($entry->end_time, 0, 5) === $end) {
            $jp = $entry->jp_count;
        }

        return [$start, $end, $jp];
    }

    private function assertDay(int $day): void
    {
        if ($day < 1 || $day > 7) {
            throw ClassException::make('day_of_week', 'Pilih hari.');
        }
    }

    /**
     * @return array{0: string, 1: string} jam mulai & selesai "HH:MM"
     */
    private function assertValidInput(ScheduleData $data): array
    {
        $this->assertDay($data->day);

        if ($data->start === null) {
            throw ClassException::make('start_time', 'Jam mulai wajib diisi, mis. 07:00.');
        }

        if ($data->end === null) {
            throw ClassException::make('end_time', 'Jam selesai wajib diisi, mis. 08:20.');
        }

        if ($data->end <= $data->start) {
            throw ClassException::make('end_time', 'Jam selesai harus sesudah jam mulai.');
        }

        return [$data->start, $data->end];
    }

    /**
     * Kelas lain yang ikut digabung: kelas aktif di lembaga & tahun ajaran yang sama, punya mapel yang
     * sama dengan pengampu yang sama. Dikunci untuk diubah.
     *
     * @param  list<string>  $classIds
     * @return array<string, array{0: SchoolClass, 1: ClassSubject}>
     */
    private function joinedClasses(string $tenantId, SchoolClass $class, ClassSubject $classSubject, array $classIds): array
    {
        $classIds = array_values(array_unique(array_filter($classIds, fn (string $id): bool => $id !== $class->id)));

        if ($classIds === []) {
            return [];
        }

        if (count($classIds) + 1 > ScheduleGroups::MAX_CLASSES) {
            throw ClassException::make('join_class_ids', 'Satu jadwal gabungan paling banyak '.ScheduleGroups::MAX_CLASSES.' kelas.');
        }

        $subjectName = (string) DB::table('ac_subjects')->where('id', $classSubject->subject_id)->value('name');
        $joined = [];

        sort($classIds);

        foreach ($classIds as $classId) {
            $other = Str::isUuid($classId)
                ? SchoolClass::query()->withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->where('organization_id', $class->organization_id)
                    ->where('academic_year_id', $class->academic_year_id)
                    ->whereKey($classId)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $other instanceof SchoolClass) {
                throw ClassException::make('join_class_ids', 'Kelas gabungan harus kelas di lembaga dan tahun ajaran yang sama.');
            }

            if (! $other->is_active) {
                throw ClassException::make('join_class_ids', "Kelas {$other->name} sudah nonaktif, jadi tidak bisa digabung.");
            }

            $otherSubject = ClassSubject::query()->withoutGlobalScope('tenant')
                ->where('class_id', $other->id)
                ->where('subject_id', $classSubject->subject_id)
                ->lockForUpdate()
                ->first();

            if (! $otherSubject instanceof ClassSubject) {
                throw ClassException::make('join_class_ids', "Kelas {$other->name} belum punya mata pelajaran {$subjectName}. Tambahkan dulu di kelas itu.");
            }

            if ($otherSubject->teacher_employee_id !== $classSubject->teacher_employee_id) {
                throw ClassException::make('join_class_ids', "Pengampu {$subjectName} di kelas {$other->name} berbeda. Samakan pengampunya dulu.");
            }

            $joined[$other->id] = [$other, $otherSubject];
        }

        return $joined;
    }

    /**
     * Bentrok kelas diperiksa per kelas anggota; bentrok guru sekali, tanpa menghitung baris gabungan
     * yang sedang diubah.
     *
     * @param  array<string, array{0: SchoolClass, 1: ClassSubject}>  $targets
     * @param  array<string, ScheduleEntry>  $current  baris anggota sekarang (ubah), per kelas
     */
    private function assertTargetsFree(
        string $tenantId,
        SchoolClass $class,
        AcademicYear $year,
        ClassSubject $classSubject,
        array $targets,
        array $current,
        int $day,
        string $start,
        string $end,
        ?string $exceptEntryId,
        ?string $exceptGroupId,
        ?SchedulePeriod $period,
    ): void {
        foreach ($targets as $targetClassId => [$targetClass]) {
            $classClash = $this->conflicts->classClash($targetClassId, $day, $start, $end, ($current[$targetClassId] ?? null)?->id, $period?->id);

            if ($classClash !== null) {
                throw ClassException::make('start_time', $targetClassId === $class->id ? $classClash : "Kelas {$targetClass->name}: ".lcfirst($classClash));
            }
        }

        // Draf: bentrok guru hanya peringatan (PeriodClashes), diperiksa penuh saat periodenya diaktifkan.
        if ($classSubject->teacher_employee_id === null || $period?->status === SchedulePeriod::DRAFT) {
            return;
        }

        $this->conflicts->lockTeacher($classSubject->teacher_employee_id);
        $teacherClash = $this->conflicts->teacherClash(
            $tenantId, $class->organization_id, $classSubject->teacher_employee_id, $year, $day, $start, $end, $exceptEntryId, [], $exceptGroupId,
            $period?->id,
        );

        if ($teacherClash !== null) {
            throw ClassException::make('start_time', $teacherClash);
        }
    }

    /**
     * Periode milik baris jadwal ini, dikunci lebih dulu daripada barisnya (urutan yang sama dengan
     * ManageSchedulePeriods, supaya tidak saling menunggu).
     */
    private function lockPeriodOf(string $tenantId, string $entryId): ?SchedulePeriod
    {
        $periodId = Str::isUuid($entryId)
            ? DB::table('ac_schedule_entries')->where('tenant_id', $tenantId)->where('id', $entryId)->value('schedule_period_id')
            : null;

        return $this->lockPeriod($tenantId, $periodId === null ? null : (string) $periodId);
    }

    private function lockPeriod(string $tenantId, ?string $periodId): ?SchedulePeriod
    {
        if ($periodId === null) {
            return null;
        }

        $period = Str::isUuid($periodId)
            ? SchedulePeriod::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($periodId)->lockForUpdate()->first()
            : null;

        if (! $period instanceof SchedulePeriod) {
            throw ClassException::make('form', 'Periode jadwal khusus ini sudah tidak ada. Muat ulang halaman.');
        }

        if ($period->end_date->toDateString() < BusinessClock::todayString()) {
            throw ClassException::make('form', 'Periode ini sudah selesai, jadwalnya tidak bisa diubah.');
        }

        return $period;
    }

    /**
     * @param  array{source_start_time?: string|null, source_end_time?: string|null, source_jp_count?: int|null}  $source
     */
    private function newEntry(string $tenantId, SchoolClass $class, ClassSubject $classSubject, ?string $groupId, int $day, string $start, string $end, ?int $jp, ?string $periodId = null, array $source = []): ScheduleEntry
    {
        $entry = new ScheduleEntry;
        $entry->fill([
            'tenant_id' => $tenantId,
            'organization_id' => $class->organization_id,
            'academic_year_id' => $class->academic_year_id,
            'class_id' => $class->id,
            'class_subject_id' => $classSubject->id,
            'schedule_group_id' => $groupId,
            'schedule_period_id' => $periodId,
            'day_of_week' => $day,
            'start_time' => $start,
            'end_time' => $end,
            'jp_count' => $jp,
            ...$source,
        ]);
        $entry->save();

        return $entry;
    }

    /**
     * @return array{0: SchoolClass, 1: ClassSubject}
     */
    private function classAndSubjectOf(ScheduleEntry $entry): array
    {
        return [
            SchoolClass::query()->withoutGlobalScope('tenant')->whereKey($entry->class_id)->firstOrFail(),
            ClassSubject::query()->withoutGlobalScope('tenant')->whereKey($entry->class_subject_id)->firstOrFail(),
        ];
    }

    /**
     * Nama kelas anggota gabungan (kosong bila hanya satu kelas).
     *
     * @param  array<string, array{0: SchoolClass, 1: ClassSubject}>  $targets
     * @return list<string>
     */
    private function classNames(array $targets): array
    {
        if (count($targets) < 2) {
            return [];
        }

        $names = array_map(fn (array $target): string => $target[0]->name, array_values($targets));
        natcasesort($names);

        return array_values($names);
    }

    private function classSubjectOf(SchoolClass $class, string $classSubjectId): ClassSubject
    {
        $classSubject = Str::isUuid($classSubjectId)
            ? ClassSubject::query()->withoutGlobalScope('tenant')->where('class_id', $class->id)->whereKey($classSubjectId)->first()
            : null;

        if (! $classSubject instanceof ClassSubject) {
            throw ClassException::make('class_subject_id', 'Pilih mata pelajaran dari kelas ini.');
        }

        return $classSubject;
    }

    /**
     * @return array{0: SchoolClass, 1: AcademicYear}
     */
    private function lockEditableClass(string $tenantId, string $classId): array
    {
        $class = Str::isUuid($classId)
            ? SchoolClass::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($classId)->lockForUpdate()->first()
            : null;

        if (! $class instanceof SchoolClass) {
            throw ClassException::make('form', 'Kelas tidak ditemukan di yayasan ini.');
        }

        $year = AcademicYear::query()->withoutGlobalScope('tenant')->whereKey($class->academic_year_id)->firstOrFail();

        if (ManageClasses::isPastYear($year)) {
            throw ClassException::pastYear();
        }

        return [$class, $year];
    }

    private function lockEntry(string $tenantId, string $entryId): ScheduleEntry
    {
        $entry = Str::isUuid($entryId)
            ? ScheduleEntry::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($entryId)->lockForUpdate()->first()
            : null;

        if (! $entry instanceof ScheduleEntry) {
            throw ClassException::make('form', 'Jadwal ini sudah tidak ada. Muat ulang halaman.');
        }

        return $entry;
    }

    /**
     * @param  list<string>  $groupNames  kelas anggota gabungan (kosong = jadwal biasa)
     */
    private function record(string $action, SchoolClass $class, ClassSubject $classSubject, int $day, string $start, string $end, array $groupNames, ?SchedulePeriod $period = null): void
    {
        $subject = (string) DB::table('ac_subjects')->where('id', $classSubject->subject_id)->value('name');
        $data = [
            'kelas' => $class->name,
            'mapel' => $subject,
            'hari' => ScheduleEntry::dayName($day),
            'jam' => "{$start}–{$end}",
        ];

        if ($period !== null) {
            $data['periode'] = $period->name;
        }

        if ($groupNames !== []) {
            $data['gabungan'] = implode(', ', $groupNames);
        }

        $this->audit->record(
            $action,
            AcademicAuditAction::SUBJECT_CLASS,
            $class->id,
            $data,
            organizationId: $class->organization_id,
            tenantId: $class->tenant_id,
        );
    }
}
