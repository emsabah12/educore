<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Person\PersonPhotos;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Person\Exceptions\PersonPhotoException;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Authorization\HrAccess;
use Modules\HR\Application\Employee\EmployeeVisibility;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto pegawai (PRD-012 KT-1): lihat, unggah/ganti, hapus, dan halaman unggah foto massal.
 *
 * - Lihat: `hr.employees.view_personal` atas pegawai itu; selain itu 404.
 * - Ubah: `hr.employees.manage` (Admin SDM / Admin Yayasan), sama dengan ubah data pribadi pegawai.
 * - Unggah massal: pegawai aktif berpenempatan aktif di lembaga terpilih; dikirim satu per satu ke `store`.
 */
final class EmployeePhotoController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
        private readonly EmployeeVisibility $visibility,
        private readonly PersonPhotos $photos,
    ) {}

    public static function url(string $employeeId, ?string $version): ?string
    {
        return $version === null ? null : "/pegawai/{$employeeId}/foto?v={$version}";
    }

    public function show(string $employee): Response
    {
        Gate::authorize(HrAccess::EMPLOYEES_VIEW);

        if (! $this->visibility->canSee($employee, HrAccess::EMPLOYEES_VIEW_PERSONAL)) {
            abort(404);
        }

        $response = $this->photos->response($this->tenantId(), $this->membershipId($employee));

        if ($response === null) {
            abort(404);
        }

        return $response;
    }

    public function store(Request $request, string $employee): RedirectResponse|JsonResponse
    {
        $membershipId = $this->authorizeEdit($employee);

        $request->validate(['photo' => ['required', 'file', 'max:'.PersonPhotos::MAX_KILOBYTES]], [
            'photo.required' => 'Pilih foto dulu.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        try {
            $file = $request->file('photo');
            assert($file instanceof UploadedFile);
            $this->photos->store($this->tenantId(), $membershipId, $file);
        } catch (PersonPhotoException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['photo' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['url' => self::url($employee, $this->photos->version($this->tenantId(), $membershipId))]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto disimpan.']);

        return back();
    }

    public function destroy(string $employee): RedirectResponse
    {
        $membershipId = $this->authorizeEdit($employee);
        $this->photos->remove($this->tenantId(), $membershipId);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto dihapus.']);

        return back();
    }

    public function bulk(Request $request): InertiaResponse
    {
        $this->authorization->inspectTarget(HrAccess::EMPLOYEES_MANAGE, null, null)->authorize();

        $organizations = $this->organizationOptions();
        $selected = is_string($request->query('lembaga')) ? $request->query('lembaga') : null;
        $organizationIds = array_column($organizations, 'value');

        if ($selected === null || ! in_array($selected, $organizationIds, true)) {
            $selected = $organizationIds[0] ?? null;
        }

        $people = [];

        if ($selected !== null) {
            $today = BusinessClock::todayString();
            $rows = DB::table('hr_employees as e')
                ->join('memberships as m', 'm.id', '=', 'e.membership_id')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->where('e.tenant_id', $this->tenantId())
                ->where('e.status', 'AKTIF')
                ->whereExists(fn ($query) => $query->selectRaw('1')
                    ->from('hr_placements as pl')
                    ->whereColumn('pl.employee_id', 'e.id')
                    ->where('pl.organization_id', $selected)
                    ->where(fn ($open) => $open->whereNull('pl.end_date')->orWhere('pl.end_date', '>=', $today)))
                ->orderBy('p.name')
                ->get(['e.id', 'p.name', 'e.employee_number', 'p.photo_path']);

            foreach ($rows as $row) {
                $number = is_string($row->employee_number) ? $row->employee_number : null;
                $people[] = [
                    'id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'number' => $number,
                    'keys' => $number === null ? [] : [$number],
                    'hasPhoto' => is_string($row->photo_path),
                ];
            }
        }

        return Inertia::render('core/photo-bulk', [
            'kind' => 'pegawai',
            'title' => 'Unggah foto pegawai massal',
            'keyLabel' => 'nomor induk pegawai',
            'backUrl' => '/pegawai',
            'backLabel' => 'Pegawai',
            'organizations' => $organizations,
            'organizationId' => $selected,
            'people' => $people,
            'uploadUrl' => '/pegawai/{id}/foto',
            'maxFiles' => 1000,
        ]);
    }

    private function authorizeEdit(string $employee): string
    {
        $this->authorization->inspectTarget(HrAccess::EMPLOYEES_MANAGE, null, null)->authorize();

        return $this->membershipId($employee);
    }

    private function membershipId(string $employee): string
    {
        $membershipId = DB::table('hr_employees')->where('tenant_id', $this->tenantId())->where('id', $employee)->value('membership_id');

        if (! is_string($membershipId)) {
            abort(404);
        }

        return $membershipId;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $organizations = Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(HrAccess::EMPLOYEES_MANAGE))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get();

        $options = [];

        foreach ($organizations as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
    }
}
