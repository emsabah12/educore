<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;

/**
 * Membaca jam pelajaran untuk mengisi jadwal (PRD-002 §27.3, AC-14b-1). Paket yang dipakai: paket milik periode
 * jadwal khusus bila dipilih, selain itu paket reguler lembaga.
 *
 * - resolve: "jam ke 1 – jam ke 2" → jam mulai–selesai + jumlah JP (1 slot = 1 JP, OD-AC-42). Blok yang melewati
 *   istirahat (jeda antar-slot) ditolak (OD-AC-43).
 * - blockOf/pick: nomor slot ↔ jam pada satu hari, dipakai menyalin jadwal ke paket lain (AC-14b-2).
 * - match: kebalikannya, jam mulai–selesai → jumlah JP; null bila tidak tepat satu blok slot ("Di luar slot").
 *
 * @phpstan-type Slot array{no: int, start: string, end: string}
 * @phpstan-type FormSlots array{organization_id: string, set: string|null, days: array<int, list<Slot>>}
 */
final class LessonSlots
{
    public function __construct(
        private readonly ScheduleModeSetting $mode,
    ) {}

    /**
     * Bahan form jadwal; null = lembaga ini memakai jam bebas.
     *
     * @return FormSlots|null
     */
    public function forForm(string $tenantId, string $organizationId, ?SchedulePeriod $period = null): ?array
    {
        if (! $this->mode->isSlot($tenantId, $organizationId)) {
            return null;
        }

        $set = $this->set($organizationId, $period);

        return [
            'organization_id' => $organizationId,
            'set' => $set['name'] ?? null,
            'days' => $set === null ? [] : $this->days($set['id']),
        ];
    }

    /**
     * @return array{start: string, end: string, jp: int}
     *
     * @throws ClassException
     */
    public function resolve(string $organizationId, ?SchedulePeriod $period, int $day, int $from, int $to): array
    {
        $set = $this->set($organizationId, $period);

        return self::pick($set === null ? [] : ($this->days($set['id'])[$day] ?? []), $day, $from, $to);
    }

    /**
     * @param  list<Slot>  $slots  slot hari itu, urut nomor
     * @return array{start: string, end: string, jp: int}
     *
     * @throws ClassException
     */
    public static function pick(array $slots, int $day, int $from, int $to): array
    {
        if ($slots === []) {
            throw ClassException::make('slot_from', 'Hari '.ScheduleEntry::dayName($day).' belum punya jam pelajaran. Isi dulu di menu Akademik → Jam pelajaran.');
        }

        $block = array_values(array_filter($slots, fn (array $slot): bool => $slot['no'] >= $from && $slot['no'] <= $to));

        if ($from > $to) {
            throw ClassException::make('slot_to', 'Jam terakhir tidak boleh sebelum jam pertama.');
        }

        // Nomor slot urut tanpa bolong, jadi jumlahnya kurang berarti ada nomor yang tidak ada di hari itu.
        if ($block === [] || count($block) !== $to - $from + 1) {
            throw ClassException::make('slot_from', 'Jam pelajaran itu tidak ada pada hari '.ScheduleEntry::dayName($day).'. Muat ulang halaman.');
        }

        for ($i = 1; $i < count($block); $i++) {
            if ($block[$i]['start'] !== $block[$i - 1]['end']) {
                throw ClassException::make('slot_to', "Ada istirahat antara jam ke-{$block[$i - 1]['no']} dan ke-{$block[$i]['no']}. Buat dua jadwal: sebelum dan sesudah istirahat.");
            }
        }

        return ['start' => $block[0]['start'], 'end' => $block[count($block) - 1]['end'], 'jp' => count($block)];
    }

    /**
     * Jumlah JP bila jam ini tepat satu blok slot di lembaga bermetode slot; selain itu null.
     *
     * @param  string  $start  "HH:MM"
     * @param  string  $end  "HH:MM"
     */
    public function match(string $tenantId, string $organizationId, ?SchedulePeriod $period, int $day, string $start, string $end): ?int
    {
        $form = $this->forForm($tenantId, $organizationId, $period);

        return self::jpOf($form['days'][$day] ?? [], $start, $end);
    }

    /**
     * @param  list<Slot>  $slots  slot satu hari, urut nomor
     */
    public static function jpOf(array $slots, string $start, string $end): ?int
    {
        $block = self::blockOf($slots, $start, $end);

        return $block === null ? null : $block['to'] - $block['from'] + 1;
    }

    /**
     * @param  list<Slot>  $slots  slot satu hari, urut nomor
     * @return array{from: int, to: int}|null null bila jam ini bukan tepat satu blok slot
     */
    public static function blockOf(array $slots, string $start, string $end): ?array
    {
        $from = null;
        $expected = $start;

        foreach ($slots as $slot) {
            if ($from === null && $slot['start'] !== $start) {
                continue;
            }

            if ($slot['start'] !== $expected) {
                return null;
            }

            $from ??= $slot['no'];
            $expected = $slot['end'];

            if ($slot['end'] === $end) {
                return ['from' => $from, 'to' => $slot['no']];
            }
        }

        return null;
    }

    /**
     * @return array{id: string, name: string}|null
     */
    private function set(string $organizationId, ?SchedulePeriod $period): ?array
    {
        $query = DB::table('ac_lesson_slot_sets')->where('organization_id', $organizationId);
        $row = ($period?->slot_set_id === null ? $query->where('is_regular', true) : $query->where('id', $period->slot_set_id))->first(['id', 'name']);

        return $row === null ? null : ['id' => (string) $row->id, 'name' => (string) $row->name];
    }

    /**
     * @return array<int, list<Slot>>
     */
    private function days(string $setId): array
    {
        $days = [];

        foreach (DB::table('ac_lesson_slots')->where('slot_set_id', $setId)->orderBy('day_of_week')->orderBy('slot_no')->get() as $slot) {
            $days[(int) $slot->day_of_week][] = [
                'no' => (int) $slot->slot_no,
                'start' => substr((string) $slot->start_time, 0, 5),
                'end' => substr((string) $slot->end_time, 0, 5),
            ];
        }

        return $days;
    }
}
