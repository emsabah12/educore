<?php

namespace Modules\HR\Application\Attendance;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Attendance\AttendanceCards as CoreCards;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\HR\Application\Employee\EmployeeGuard;
use Modules\HR\Domain\Attendance\Exceptions\AttendanceException;

/**
 * Kartu presensi pegawai (PRD-001 §22.1, HR-11a) di atas registri kartu Core (PRD-009 KR-1): HR memeriksa bahwa
 * pemiliknya pegawai aktif, lalu kartu disimpan atas keanggotaan pegawai itu. Antarmuka tetap per pegawai.
 *
 * @phpstan-import-type CardRow from CoreCards
 */
final class AttendanceCards
{
    public const MAX_ACTIVE = CoreCards::MAX_ACTIVE;

    public const KINDS = CoreCards::KINDS;

    public function __construct(
        private readonly CoreCards $cards,
        private readonly EmployeeGuard $guard,
    ) {}

    public function register(string $tenantId, string $employeeId, string $uid, string $kind, ?string $membershipId): string
    {
        return DB::transaction(function () use ($tenantId, $employeeId, $uid, $kind, $membershipId): string {
            $employee = $this->guard->lockEmployee($tenantId, $employeeId);
            $this->guard->assertActive($employee);

            return $this->attempt(fn (): string => $this->cards->register($tenantId, (string) $employee->membership_id, $uid, $kind, $membershipId));
        });
    }

    public function revoke(string $tenantId, string $employeeId, string $cardId, ?string $membershipId): void
    {
        DB::transaction(function () use ($tenantId, $employeeId, $cardId, $membershipId): void {
            $employee = $this->guard->lockEmployee($tenantId, $employeeId);
            $this->attempt(fn () => $this->cards->revoke($tenantId, (string) $employee->membership_id, $cardId, $membershipId));
        });
    }

    /**
     * @return list<CardRow>
     */
    public function forEmployee(string $employeeId): array
    {
        $membershipId = DB::table('hr_employees')->where('id', $employeeId)->value('membership_id');

        return $membershipId === null ? [] : $this->cards->forMembership((string) $membershipId);
    }

    /**
     * Kartu AKTIF per pegawai.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, list<CardRow>>
     */
    public function activeFor(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $memberships = DB::table('hr_employees')->whereIn('id', $employeeIds)->pluck('membership_id', 'id');
        $cards = $this->cards->activeFor(array_values(array_map('strval', $memberships->all())));
        $result = [];

        foreach ($memberships as $employeeId => $membershipId) {
            $result[(string) $employeeId] = $cards[(string) $membershipId] ?? [];
        }

        return $result;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (AttendanceCardException $exception) {
            throw AttendanceException::make($exception->field, $exception->getMessage());
        }
    }
}
