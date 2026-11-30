<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Attendance\AttendanceCards;
use Modules\HR\Application\Attendance\AttendanceSheet;
use Modules\HR\Application\Authorization\HrAccess;
use Modules\HR\Application\Employee\EmployeeVisibility;
use Modules\HR\Domain\Attendance\Exceptions\AttendanceException;
use Modules\HR\Domain\Employee\Exceptions\EmployeeException;
use Modules\HR\Http\Controllers\Concerns\PicksAttendanceOrganization;

/**
 * Kartu presensi pegawai (PRD-001 §22.1, HR-11a).
 *
 * - `/pegawai/presensi/kartu?lembaga=&tanpa=1`: pegawai berpenempatan utama di lembaga itu hari ini + kartu aktifnya,
 *   untuk mendaftarkan banyak pegawai berurutan. Izin `hr.attendance.manage` (Admin SDM/Admin Yayasan semua lembaga;
 *   Kepala Lembaga & Petugas Presensi di lembaganya).
 * - Daftarkan / cabut: `hr.attendance.manage` atas pegawai itu (cakupan penempatannya). Terlihat tapi tanpa izin → 403;
 *   tidak terlihat → 404.
 * - Nomor chip dikirim sebagai `card_uid` dan tidak pernah disimpan ke sesi (lihat `dontFlash` di bootstrap/app.php).
 */
final class AttendanceCardController
{
    use PicksAttendanceOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
        private readonly EmployeeVisibility $visibility,
    ) {}

    public function index(Request $request, AttendanceSheet $sheet, AttendanceCards $cards): Response
    {
        [$organizations, $organization] = $this->organization($request->string('lembaga')->value());
        $employees = $sheet->employees($this->tenantContext->require()->tenantId, $organization['value'], BusinessClock::todayString());
        $active = $cards->activeFor(array_keys($employees));
        $withoutOnly = $request->boolean('tanpa');
        $rows = [];
        $withCard = 0;

        foreach ($employees as $id => $employee) {
            $employeeCards = $active[$id] ?? [];
            $withCard += $employeeCards === [] ? 0 : 1;

            if ($withoutOnly && $employeeCards !== []) {
                continue;
            }

            $rows[] = ['employee_id' => (string) $id, 'name' => $employee['name'], 'employee_number' => $employee['number'], 'cards' => $employeeCards];
        }

        return Inertia::render('hr/attendance/cards', [
            'organizations' => $organizations,
            'organization' => $organization,
            'withoutOnly' => $withoutOnly,
            'rows' => $rows,
            'counts' => ['total' => count($employees), 'with' => $withCard, 'without' => count($employees) - $withCard],
            'kinds' => self::kindOptions(),
            'max' => AttendanceCards::MAX_ACTIVE,
        ]);
    }

    public function store(Request $request, string $employee, AttendanceCards $cards): RedirectResponse
    {
        $this->authorizeEmployee($employee);

        $request->validate([
            'card_uid' => ['required', 'string', 'max:64'],
            'kind' => ['required', 'string', 'max:10'],
        ], [
            'card_uid.required' => 'Klik kotak isian lalu tempelkan kartu ke pembaca.',
            'card_uid.max' => 'Nomor kartu tidak terbaca. Coba tempelkan kartu sekali lagi.',
            'kind.required' => 'Pilih jenis kartu.',
        ]);

        $context = $this->tenantContext->require();
        $this->attempt(fn () => $cards->register($context->tenantId, $employee, $request->string('card_uid')->value(), $request->string('kind')->value(), $context->membershipId));

        $hint = collect($cards->forEmployee($employee))->firstWhere('status', 'AKTIF');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kartu didaftarkan'.(is_array($hint) ? " ({$hint['kind_label']} ••••{$hint['hint']})." : '.')]);

        return back();
    }

    public function revoke(string $employee, string $card, AttendanceCards $cards): RedirectResponse
    {
        $this->authorizeEmployee($employee);
        $context = $this->tenantContext->require();
        $this->attempt(fn () => $cards->revoke($context->tenantId, $employee, $card, $context->membershipId));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kartu dicabut. Kartu itu tidak bisa dipakai absen lagi.']);

        return back();
    }

    /**
     * Data kartu untuk detail pegawai (tab Cuti & presensi), hanya bagi pengelola presensi pegawai itu.
     *
     * @return array{cards: list<array<string, mixed>>, kinds: list<array{value: string, label: string}>, max: int}|null
     */
    public static function forProfile(EmployeeVisibility $visibility, AttendanceCards $cards, string $employee): ?array
    {
        if (! $visibility->canSee($employee, HrAccess::ATTENDANCE_MANAGE)) {
            return null;
        }

        return ['cards' => $cards->forEmployee($employee), 'kinds' => self::kindOptions(), 'max' => AttendanceCards::MAX_ACTIVE];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function kindOptions(): array
    {
        $options = [];

        foreach (AttendanceCards::KINDS as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    private function authorizeEmployee(string $employee): void
    {
        if ($this->visibility->canSee($employee, HrAccess::ATTENDANCE_MANAGE)) {
            return;
        }

        abort($this->visibility->canSee($employee, HrAccess::EMPLOYEES_VIEW) ? 403 : 404);
    }

    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (AttendanceException $exception) {
            throw ValidationException::withMessages([$exception->field === 'uid' ? 'card_uid' : $exception->field => $exception->getMessage()]);
        } catch (EmployeeException $exception) {
            throw ValidationException::withMessages(['card_uid' => $exception->getMessage()]);
        }
    }
}
