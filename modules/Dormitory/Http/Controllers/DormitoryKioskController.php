<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Domain\Facility\Dormitory;

/**
 * Perangkat kios presensi mode ASRAMA (PRD-009 KR-3), di tab Pengaturan detail asrama oleh pemilik
 * `dormitory.facilities.manage` [OWNER 2026-12-01]. Perangkatnya milik Core (`attendance_kiosks`, satu asrama per kios).
 * Kode aktivasi dikirim sekali lewat flash Inertia `kioskActivation`. Di luar cakupan 404, tanpa izin 403.
 */
final class DormitoryKioskController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AttendanceKiosks $kiosks,
    ) {}

    public function store(Request $request, string $dormitory): RedirectResponse
    {
        $target = $this->dormitory($dormitory);
        $context = $this->tenantContext->require();
        $name = $request->string('name')->value();
        $issued = $this->attempt(fn (): array => $this->kiosks->create($context->tenantId, $target->organization_id, $name, $context->membershipId, AttendanceKiosks::MODE_DORMITORY, $target->id));

        Inertia::flash('kioskActivation', ['name' => trim($name), 'code' => $issued['code'], 'expires_at' => $issued['expires_at']]);

        return back();
    }

    public function reissue(string $kiosk): RedirectResponse
    {
        $context = $this->tenantContext->require();
        $target = $this->kiosk($kiosk);
        $issued = $this->attempt(fn (): array => $this->kiosks->reissue($context->tenantId, $target['id'], $context->membershipId));

        Inertia::flash('kioskActivation', ['name' => $target['name'], 'code' => $issued['code'], 'expires_at' => $issued['expires_at']]);

        return back();
    }

    public function revoke(string $kiosk): RedirectResponse
    {
        $target = $this->kiosk($kiosk);
        $this->attempt(fn () => $this->kiosks->revoke($this->tenantContext->require()->tenantId, $target['id']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perangkat dicabut. Kios itu tidak bisa menerima tap kartu lagi.']);

        return back();
    }

    private function dormitory(string $id): Dormitory
    {
        $dormitory = Str::isUuid($id) ? Dormitory::query()->find($id) : null;

        if (! $dormitory instanceof Dormitory) {
            abort(404);
        }

        Gate::authorize(DormitoryAccess::FACILITIES_MANAGE, $dormitory);

        return $dormitory;
    }

    /**
     * @return array{id: string, organization_id: string, mode: string, dormitory_id: string|null, name: string}
     */
    private function kiosk(string $id): array
    {
        $kiosk = $this->kiosks->describe($this->tenantContext->require()->tenantId, $id);

        if ($kiosk === null || $kiosk['mode'] !== AttendanceKiosks::MODE_DORMITORY || $kiosk['dormitory_id'] === null) {
            abort(404);
        }

        $this->dormitory($kiosk['dormitory_id']);

        return $kiosk;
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
