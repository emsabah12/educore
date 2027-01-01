<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\LessonSlotSet;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Core\Application\Audit\AuditLogger;

/**
 * Paket jam pelajaran sebuah lembaga dan slotnya per hari (PRD-002 §27.3, AC-14a).
 *
 * - Paket pertama otomatis menjadi paket reguler; selalu tepat satu paket reguler selama lembaga punya paket.
 * - Slot disimpan per hari sekaligus: isi lama hari itu diganti. Nomornya mengikuti urutan jam. Isian yang sama
 *   bisa disimpan ke beberapa hari.
 * - Mengubah paket tidak mengubah jadwal yang sudah tersimpan (jadwal menyimpan jamnya sendiri).
 *
 * Hak akses (academic.classes.manage di lembaga paket) dicek pemanggil.
 *
 * @phpstan-type Slot array{start: string, end: string}
 * @phpstan-type SetRow array{id: string, name: string, is_regular: bool, days: array<int, list<array{no: int, start: string, end: string}>>}
 */
final class ManageLessonSlots
{
    public const NAME_MAX_LENGTH = 60;

    public const MAX_PER_DAY = 20;

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string|null  $copyFromId  salin slot dari paket lain di lembaga yang sama
     *
     * @throws ClassException
     */
    public function create(string $tenantId, string $organizationId, string $name, ?string $copyFromId): LessonSlotSet
    {
        $name = $this->cleanName($name);

        return DB::transaction(function () use ($tenantId, $organizationId, $name, $copyFromId): LessonSlotSet {
            $this->lockOrganization($organizationId);
            $this->assertNameFree($organizationId, $name, null);

            $source = $copyFromId === null ? null : $this->lock($tenantId, $copyFromId);

            if ($source !== null && $source->organization_id !== $organizationId) {
                throw ClassException::make('copy_from', 'Paket yang disalin harus milik lembaga yang sama.');
            }

            $set = new LessonSlotSet;
            $set->fill([
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'name' => $name,
                'is_regular' => ! $this->sets($organizationId)->exists(),
            ]);
            $set->save();

            if ($source !== null) {
                foreach (DB::table('ac_lesson_slots')->where('slot_set_id', $source->id)->get() as $slot) {
                    DB::table('ac_lesson_slots')->insert(['id' => (string) Str::uuid7(), 'slot_set_id' => $set->id] + (array) $slot);
                }
            }

            $this->record(AcademicAuditAction::SLOT_SET_ADDED, $set, $source === null ? [] : ['disalin_dari' => $source->name]);

            return $set;
        });
    }

    /**
     * Ganti nama dan/atau jadikan paket reguler. Tanda reguler tidak bisa dilepas, hanya dipindah.
     *
     * @return bool true bila berubah
     *
     * @throws ClassException
     */
    public function update(string $tenantId, string $setId, string $name, bool $makeRegular): bool
    {
        $name = $this->cleanName($name);

        return DB::transaction(function () use ($tenantId, $setId, $name, $makeRegular): bool {
            $set = $this->lock($tenantId, $setId);
            $becomesRegular = $makeRegular && ! $set->is_regular;

            if ($set->name === $name && ! $becomesRegular) {
                return false;
            }

            $this->assertNameFree($set->organization_id, $name, $set->id);

            if ($becomesRegular) {
                $this->sets($set->organization_id)->where('is_regular', true)->update(['is_regular' => false]);
                $set->is_regular = true;
            }

            $set->name = $name;
            $set->save();
            $this->record(AcademicAuditAction::SLOT_SET_UPDATED, $set);

            return true;
        });
    }

    /**
     * @throws ClassException
     */
    public function delete(string $tenantId, string $setId): string
    {
        return DB::transaction(function () use ($tenantId, $setId): string {
            $set = $this->lock($tenantId, $setId);

            if ($set->is_regular && $this->sets($set->organization_id)->where('id', '<>', $set->id)->exists()) {
                throw ClassException::make('form', 'Paket reguler tidak bisa dihapus selama ada paket lain. Jadikan paket lain sebagai reguler dulu.');
            }

            $period = DB::table('ac_schedule_periods')->where('slot_set_id', $set->id)->value('name');

            if (is_string($period)) {
                throw ClassException::make('form', "Paket ini dipakai jadwal khusus {$period}. Ganti dulu paket jam periode itu.");
            }

            $set->delete();
            $this->record(AcademicAuditAction::SLOT_SET_REMOVED, $set);

            return $set->name;
        });
    }

    /**
     * Simpan slot yang sama untuk satu atau beberapa hari. Daftar kosong = hari itu tanpa jam pelajaran.
     *
     * @param  list<int>  $days  1 Senin … 7 Ahad
     * @param  list<Slot>  $slots  jam "HH:MM"
     *
     * @throws ClassException
     */
    public function saveDays(string $tenantId, string $setId, array $days, array $slots): void
    {
        $days = array_values(array_unique($days));
        sort($days);

        if ($days === [] || $days[0] < 1 || end($days) > 7) {
            throw ClassException::make('days', 'Pilih hari.');
        }

        $slots = $this->checkSlots($slots);

        DB::transaction(function () use ($tenantId, $setId, $days, $slots): void {
            $set = $this->lock($tenantId, $setId);
            DB::table('ac_lesson_slots')->where('slot_set_id', $set->id)->whereIn('day_of_week', $days)->delete();

            $rows = [];

            foreach ($days as $day) {
                foreach ($slots as $index => $slot) {
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'slot_set_id' => $set->id,
                        'day_of_week' => $day,
                        'slot_no' => $index + 1,
                        'start_time' => $slot['start'],
                        'end_time' => $slot['end'],
                    ];
                }
            }

            DB::table('ac_lesson_slots')->insert($rows);
            $this->record(AcademicAuditAction::SLOTS_SAVED, $set, [
                'hari' => implode(', ', array_map(ScheduleEntry::dayName(...), $days)),
                'jumlah_slot' => count($slots),
            ]);
        });
    }

    /**
     * Paket jam lembaga beserta slotnya: reguler dulu, lalu urut nama.
     *
     * @return list<SetRow>
     */
    public function list(string $organizationId): array
    {
        $models = $this->sets($organizationId)->orderByDesc('is_regular')->orderByRaw('lower(name)')->get();
        $days = [];

        foreach (DB::table('ac_lesson_slots')->whereIn('slot_set_id', $models->modelKeys())->orderBy('day_of_week')->orderBy('slot_no')->get() as $slot) {
            $days[(string) $slot->slot_set_id][(int) $slot->day_of_week][] = [
                'no' => (int) $slot->slot_no,
                'start' => substr((string) $slot->start_time, 0, 5),
                'end' => substr((string) $slot->end_time, 0, 5),
            ];
        }

        $sets = [];

        foreach ($models as $set) {
            $sets[] = ['id' => $set->id, 'name' => $set->name, 'is_regular' => $set->is_regular, 'days' => $days[$set->id] ?? []];
        }

        return $sets;
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    /**
     * @param  list<Slot>  $slots
     * @return list<Slot> urut jam mulai
     */
    private function checkSlots(array $slots): array
    {
        if (count($slots) > self::MAX_PER_DAY) {
            throw ClassException::make('slots', 'Paling banyak '.self::MAX_PER_DAY.' jam pelajaran dalam sehari.');
        }

        usort($slots, fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

        foreach ($slots as $index => $slot) {
            $label = self::range($slot);

            if ($slot['end'] <= $slot['start']) {
                throw ClassException::make('slots', "{$label}: jam selesai harus sesudah jam mulai.");
            }

            if ($index > 0 && $slot['start'] < $slots[$index - 1]['end']) {
                throw ClassException::make('slots', self::range($slots[$index - 1])." dan {$label} beririsan.");
            }
        }

        return $slots;
    }

    /**
     * @param  Slot  $slot
     */
    private static function range(array $slot): string
    {
        return ScheduleEntry::displayTime($slot['start']).'–'.ScheduleEntry::displayTime($slot['end']);
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '') {
            throw ClassException::make('name', 'Nama paket wajib diisi, mis. Reguler.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw ClassException::make('name', 'Nama paket maksimal '.self::NAME_MAX_LENGTH.' karakter.');
        }

        return $name;
    }

    private function assertNameFree(string $organizationId, string $name, ?string $exceptId): void
    {
        if ($this->sets($organizationId)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->exists()) {
            throw ClassException::make('name', "Paket {$name} sudah ada di lembaga ini.");
        }
    }

    /**
     * @return Builder<LessonSlotSet>
     */
    private function sets(string $organizationId): Builder
    {
        return LessonSlotSet::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId);
    }

    private function lock(string $tenantId, string $setId): LessonSlotSet
    {
        $find = fn (): ?LessonSlotSet => Str::isUuid($setId)
            ? LessonSlotSet::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($setId)->first()
            : null;

        $set = $find();

        if ($set instanceof LessonSlotSet) {
            $this->lockOrganization($set->organization_id);
            $set = $find();
        }

        if (! $set instanceof LessonSlotSet) {
            throw ClassException::make('form', 'Paket jam ini sudah tidak ada. Muat ulang halaman.');
        }

        return $set;
    }

    /** Perubahan paket jam satu lembaga berjalan bergiliran. */
    private function lockOrganization(string $organizationId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ac-lesson-slots:'.$organizationId]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, LessonSlotSet $set, array $extra = []): void
    {
        $this->audit->record(
            $action,
            AcademicAuditAction::SUBJECT_SLOT_SET,
            $set->id,
            ['nama' => $set->name, 'reguler' => $set->is_regular] + $extra,
            organizationId: $set->organization_id,
            tenantId: $set->tenant_id,
        );
    }
}
