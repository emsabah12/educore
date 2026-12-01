<?php

namespace Modules\HR\Application\Attendance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Domain\Attendance\Exceptions\AttendanceException;

/**
 * Penangan tap kartu pegawai di kios mode SEKOLAH (PRD-001 §22.2 HR-11b, didaftarkan ke registri Core PRD-009).
 * Bukan urusan HR (null) bila: kios mode asrama, orang itu bukan pegawai aktif, atau tidak punya penempatan berjalan
 * di lembaga kios / lembaga di bawahnya — penangan lain (mis. siswa) masih bisa menerimanya.
 *
 * @phpstan-import-type Kiosk from AttendanceKiosks
 * @phpstan-import-type TapResult from AttendanceKiosks
 */
final class EmployeeKioskTap
{
    public function __construct(
        private readonly ManageAttendance $attendance,
    ) {}

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult|null
     */
    public function __invoke(array $kiosk, string $membershipId, string $name): ?array
    {
        if ($kiosk['mode'] !== AttendanceKiosks::MODE_SCHOOL) {
            return null;
        }

        $employeeId = DB::table('hr_employees')
            ->where('tenant_id', $kiosk['tenant_id'])
            ->where('membership_id', $membershipId)
            ->where('status', 'AKTIF')
            ->value('id');

        if ($employeeId === null || ! $this->worksUnder((string) $employeeId, $kiosk['organization_id'])) {
            return null;
        }

        try {
            $tap = $this->attendance->kioskTap($kiosk['tenant_id'], (string) $employeeId, $kiosk['organization_id'], $kiosk['name']);
        } catch (AttendanceException $exception) {
            return AttendanceKiosks::result('DITOLAK', $name, $exception->getMessage());
        }

        return [
            'result' => $tap['result'],
            'name' => $name,
            'time' => ManageAttendance::display($tap['time']),
            'late' => $tap['late'],
            'early' => $tap['early'],
            'message' => $tap['message'],
        ];
    }

    /**
     * Pegawai punya penempatan berjalan di lembaga kios atau lembaga di bawahnya [ASUMSI HR-11b].
     */
    private function worksUnder(string $employeeId, string $organizationId): bool
    {
        $today = BusinessClock::todayString();

        return DB::table('hr_placements as pl')
            ->join('organization_closure as c', 'c.descendant_id', '=', 'pl.organization_id')
            ->where('pl.employee_id', $employeeId)
            ->where('c.ancestor_id', $organizationId)
            ->where('pl.start_date', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('pl.end_date')->orWhere('pl.end_date', '>=', $today))
            ->exists();
    }
}
