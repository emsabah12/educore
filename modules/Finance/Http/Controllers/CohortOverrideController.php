<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Cohort;
use Modules\Finance\Application\Invoice\ManageCohortOverrides;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Angkatan tarif manual satu santri (PRD-003 §25.3, FN-10a), dari Kasir. Hanya bagi finance.invoices.manage di lembaga
 * itu: lembaga di luar cakupan → 404, tanpa izin kelola → 403.
 */
final class CohortOverrideController
{
    use WorksPerOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function store(Request $request, ManageCohortOverrides $overrides): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'cohort' => ['required', 'integer', 'between:'.Cohort::MIN.','.Cohort::MAX],
            'reason' => ['required', 'string', 'max:'.ManageCohortOverrides::REASON_MAX_LENGTH],
        ], [
            'cohort.required' => 'Pilih angkatan.',
            'cohort.integer' => 'Pilih angkatan.',
            'cohort.between' => 'Pilih angkatan.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.max' => 'Alasan maksimal '.ManageCohortOverrides::REASON_MAX_LENGTH.' karakter.',
        ]);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);
        $enrollmentId = $request->string('enrollment_id')->value();

        $this->attempt(function () use ($overrides, $request, $organizationId, $enrollmentId): bool {
            $overrides->set(
                $this->tenantId(),
                $organizationId,
                $enrollmentId,
                $request->input('cohort'),
                $request->string('reason')->value(),
                $this->tenantContext->require()->membershipId,
            );

            return true;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Angkatan tarif ditetapkan. Berlaku untuk tagihan yang dibuat sesudahnya.']);

        return redirect()->route('finance.cashier.index', ['lembaga' => $organizationId, 'siswa' => $enrollmentId]);
    }

    public function destroy(Request $request, ManageCohortOverrides $overrides): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
        ]);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);
        $enrollmentId = $request->string('enrollment_id')->value();

        $this->attempt(function () use ($overrides, $organizationId, $enrollmentId): bool {
            $overrides->remove($this->tenantId(), $organizationId, $enrollmentId);

            return true;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Angkatan tarif kembali dihitung otomatis.']);

        return redirect()->route('finance.cashier.index', ['lembaga' => $organizationId, 'siswa' => $enrollmentId]);
    }
}
