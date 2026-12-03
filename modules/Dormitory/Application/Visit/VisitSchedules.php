<?php

namespace Modules\Dormitory\Application\Visit;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Domain\Visit\VisitException;

/**
 * Jadwal kunjungan opsional per asrama (PRD-010 DM-10, OD-DA-11): baris hari (1 = Senin … 7 = Ahad) + jam mulai–selesai
 * menurut zona waktu yayasan. Asrama tanpa jadwal = kunjungan kapan saja. Di luar jadwal kunjungan tetap bisa dicatat
 * dengan tanda "Di luar jadwal". Hak mengatur diperiksa controller (`dormitory.facilities.manage`).
 *
 * @phpstan-type ScheduleRow array{id: string, weekday: int, day: string, start: string, end: string, label: string}
 */
final class VisitSchedules
{
    public const MAX_ROWS = 14;

    private const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function dayOptions(): array
    {
        $options = [];

        foreach (self::DAYS as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * @return list<ScheduleRow>
     */
    public function forDormitory(string $tenantId, string $dormitoryId): array
    {
        return $this->many($tenantId, [$dormitoryId])[$dormitoryId] ?? [];
    }

    /**
     * @param  list<string>  $dormitoryIds
     * @return array<string, list<ScheduleRow>>
     */
    public function many(string $tenantId, array $dormitoryIds): array
    {
        if ($dormitoryIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('dm_visit_schedules')->where('tenant_id', $tenantId)->whereIn('dormitory_id', $dormitoryIds)
            ->orderBy('weekday')->orderBy('start_time')->get() as $row) {
            $weekday = (int) $row->weekday;
            $start = substr((string) $row->start_time, 0, 5);
            $end = substr((string) $row->end_time, 0, 5);
            $result[(string) $row->dormitory_id][] = [
                'id' => (string) $row->id,
                'weekday' => $weekday,
                'day' => self::DAYS[$weekday] ?? '?',
                'start' => $start,
                'end' => $end,
                'label' => (self::DAYS[$weekday] ?? '?').' '.str_replace(':', '.', $start).'–'.str_replace(':', '.', $end),
            ];
        }

        return $result;
    }

    /**
     * Apakah saat $now termasuk jadwal kunjungan asrama itu? Null bila asrama tidak punya jadwal (kapan saja).
     *
     * @param  list<ScheduleRow>|null  $rows  jadwal yang sudah dibaca (hemat query)
     */
    public function isOpen(string $tenantId, string $dormitoryId, CarbonImmutable $now, ?array $rows = null): ?bool
    {
        $rows ??= $this->forDormitory($tenantId, $dormitoryId);

        if ($rows === []) {
            return null;
        }

        $local = $now->setTimezone(BusinessClock::timezone());
        $weekday = (int) $local->format('N');
        $clock = $local->format('H:i');

        foreach ($rows as $row) {
            if ($row['weekday'] === $weekday && $clock >= $row['start'] && $clock < $row['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Keadaan jadwal per asrama saat ini untuk peringatan di pop-up: true = dalam jadwal, false = di luar jadwal,
     * null = asrama tanpa jadwal. Penentu akhirnya tetap server saat menyimpan.
     *
     * @param  array<string, list<ScheduleRow>>  $byDormitory
     * @param  list<string>  $dormitoryIds
     * @return array<string, bool|null>
     */
    public function openStates(string $tenantId, array $byDormitory, array $dormitoryIds, CarbonImmutable $now): array
    {
        $states = [];

        foreach ($dormitoryIds as $dormitoryId) {
            $states[$dormitoryId] = $this->isOpen($tenantId, $dormitoryId, $now, $byDormitory[$dormitoryId] ?? []);
        }

        return $states;
    }

    /**
     * @throws VisitException
     */
    public function add(string $tenantId, string $organizationId, string $dormitoryId, string $weekday, string $start, string $end): void
    {
        $day = (int) $weekday;

        if (! isset(self::DAYS[$day]) || (string) $day !== trim($weekday)) {
            throw VisitException::make('weekday', 'Pilih hari.');
        }

        $start = self::clock($start, 'start');
        $end = self::clock($end, 'end');

        if ($end <= $start) {
            throw VisitException::make('end', 'Jam selesai harus sesudah jam mulai.');
        }

        DB::transaction(function () use ($tenantId, $organizationId, $dormitoryId, $day, $start, $end): void {
            // Kunci baris asrama agar batas jumlah & cek bertumpuk aman saat dua petugas menyimpan bersamaan.
            DB::table('dm_dormitories')->where('tenant_id', $tenantId)->where('id', $dormitoryId)->lockForUpdate()->first();
            $rows = $this->forDormitory($tenantId, $dormitoryId);

            if (count($rows) >= self::MAX_ROWS) {
                throw VisitException::make('weekday', 'Jadwal kunjungan paling banyak '.self::MAX_ROWS.' baris per asrama.');
            }

            foreach ($rows as $row) {
                if ($row['weekday'] === $day && $start < $row['end'] && $end > $row['start']) {
                    throw VisitException::make('start', 'Bertumpuk dengan jadwal '.$row['label'].'.');
                }
            }

            DB::table('dm_visit_schedules')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'dormitory_id' => $dormitoryId,
                'weekday' => $day,
                'start_time' => $start,
                'end_time' => $end,
                'created_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

            $this->record($tenantId, $organizationId, $dormitoryId, 'tambah', self::DAYS[$day].' '.$start.'–'.$end);
        });
    }

    /**
     * @throws VisitException
     */
    public function remove(string $tenantId, string $dormitoryId, string $scheduleId): void
    {
        $row = Str::isUuid($scheduleId)
            ? DB::table('dm_visit_schedules')->where('tenant_id', $tenantId)->where('dormitory_id', $dormitoryId)->where('id', $scheduleId)->first()
            : null;

        if ($row === null) {
            throw VisitException::make('form', 'Jadwal tidak ditemukan. Muat ulang halaman.');
        }

        DB::table('dm_visit_schedules')->where('id', $row->id)->delete();
        $this->record($tenantId, (string) $row->organization_id, $dormitoryId, 'hapus', (self::DAYS[(int) $row->weekday] ?? '?').' '.substr((string) $row->start_time, 0, 5).'–'.substr((string) $row->end_time, 0, 5));
    }

    /**
     * @throws VisitException
     */
    private static function clock(string $value, string $field): string
    {
        $value = trim($value);

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            throw VisitException::make($field, 'Isi jam dengan format JJ:MM.');
        }

        return $value;
    }

    private function record(string $tenantId, string $organizationId, string $dormitoryId, string $change, string $slot): void
    {
        $this->audit->record(
            DormitoryAuditAction::VISIT_SCHEDULE_CHANGED,
            DormitoryAuditAction::SUBJECT_DORMITORY,
            $dormitoryId,
            ['perubahan' => $change, 'jadwal' => $slot],
            organizationId: $organizationId,
            tenantId: $tenantId,
        );
    }
}
