<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\HR\Application\Authorization\HrAccess;
use Modules\HR\Http\Controllers\Concerns\PicksAttendanceOrganization;

/**
 * Pengelolaan perangkat kios presensi mode SEKOLAH (PRD-001 §22.2, HR-11b; PRD-009): `/pegawai/presensi/kios?lembaga=`.
 * Perangkatnya milik Core (`attendance_kiosks`) dan melayani pegawai & siswa lembaga itu.
 * Izin `hr.attendance.manage` di lembaga kios (Admin SDM/Admin Yayasan semua lembaga; Kepala Lembaga & Petugas
 * Presensi di lembaganya). Kode aktivasi dikirim sekali lewat flash Inertia `kioskActivation` dan tidak disimpan mentah.
 */
final class KioskAdminController
{
    use PicksAttendanceOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, AttendanceKiosks $kiosks): Response
    {
        [$organizations, $organization] = $this->organization($request->string('lembaga')->value());

        return Inertia::render('hr/attendance/kiosks', [
            'organizations' => $organizations,
            'organization' => $organization,
            'kiosks' => $kiosks->forOrganization($this->tenantContext->require()->tenantId, $organization['value']),
            'kioskUrl' => rtrim((string) config('app.url'), '/').'/kios-presensi',
            'nameMax' => AttendanceKiosks::NAME_MAX,
            'codeHours' => AttendanceKiosks::CODE_HOURS,
        ]);
    }

    public function store(Request $request, AttendanceKiosks $kiosks): RedirectResponse
    {
        [, $organization] = $this->organization($request->string('organization_id')->value());
        $context = $this->tenantContext->require();
        $issued = $this->attempt(fn (): array => $kiosks->create($context->tenantId, $organization['value'], $request->string('name')->value(), $context->membershipId));

        Inertia::flash('kioskActivation', ['name' => trim($request->string('name')->value()), 'code' => $issued['code'], 'expires_at' => $issued['expires_at']]);

        return back();
    }

    public function reissue(string $kiosk, AttendanceKiosks $kiosks): RedirectResponse
    {
        $context = $this->tenantContext->require();
        $this->authorizeKiosk($kiosks, $kiosk);
        $issued = $this->attempt(fn (): array => $kiosks->reissue($context->tenantId, $kiosk, $context->membershipId));
        $name = (string) $kiosks->describe($context->tenantId, $kiosk)['name'];

        Inertia::flash('kioskActivation', ['name' => $name, 'code' => $issued['code'], 'expires_at' => $issued['expires_at']]);

        return back();
    }

    public function revoke(string $kiosk, AttendanceKiosks $kiosks): RedirectResponse
    {
        $context = $this->tenantContext->require();
        $this->authorizeKiosk($kiosks, $kiosk);
        $this->attempt(fn () => $kiosks->revoke($context->tenantId, $kiosk));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perangkat dicabut. Kios itu tidak bisa menerima tap kartu lagi.']);

        return back();
    }

    private function authorizeKiosk(AttendanceKiosks $kiosks, string $kiosk): void
    {
        $target = $kiosks->describe($this->tenantContext->require()->tenantId, $kiosk);

        // Kios asrama dikelola dari detail asrama (PRD-009 KR-3), bukan dari Presensi pegawai.
        if ($target === null || $target['mode'] !== AttendanceKiosks::MODE_SCHOOL
            || ! in_array($target['organization_id'], $this->authorization->visibleNodeIds(HrAccess::ATTENDANCE_MANAGE), true)) {
            abort(404);
        }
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
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }
    }
}
