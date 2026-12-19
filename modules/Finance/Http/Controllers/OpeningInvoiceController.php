<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Invoice\ManageOpeningInvoices;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Tambah tunggakan awal per siswa (PRD-003 §23, FN-9a), dari Kasir. Hanya bagi finance.invoices.manage di lembaga itu
 * (Bendahara lembaganya, Admin Keuangan, Admin Yayasan): lembaga di luar cakupan → 404, tanpa izin kelola → 403.
 */
final class OpeningInvoiceController
{
    use WorksPerOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function store(Request $request, ManageOpeningInvoices $openings): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'fee_type_id' => ['required', 'uuid'],
            'description' => ['required', 'string', 'max:'.ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH],
            'amount' => ['required', 'string', 'max:30'],
            'billed_on' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'enrollment_id.required' => 'Pilih siswa.',
            'fee_type_id.required' => 'Pilih jenis biaya.',
            'fee_type_id.uuid' => 'Pilih jenis biaya.',
            'description.required' => 'Isi keterangan, mis. "SPP Jan–Jun 2026 (sebelum EduCore)".',
            'description.max' => 'Keterangan maksimal '.ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH.' karakter.',
            'amount.required' => 'Isi nominal tunggakan.',
            'billed_on.required' => 'Isi tanggal tagihan.',
            'billed_on.date_format' => 'Isi tanggal tagihan yang benar.',
            'due_date.date_format' => 'Isi jatuh tempo yang benar.',
        ]);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);
        $enrollmentId = $request->string('enrollment_id')->value();

        $this->attempt(fn (): string => $openings->create(
            $this->tenantId(),
            $organizationId,
            $enrollmentId,
            $request->string('fee_type_id')->value(),
            $request->string('description')->value(),
            Rupiah::parse($request->input('amount'), 'amount', 'Nominal', 1, ManageOpeningInvoices::MAX_AMOUNT),
            $request->string('billed_on')->value(),
            $request->filled('due_date') ? $request->string('due_date')->value() : null,
            $request->boolean('confirm_duplicate'),
            $this->tenantContext->require()->membershipId,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tunggakan awal dicatat. Bisa langsung dibayar di Kasir.']);

        return redirect()->route('finance.cashier.index', ['lembaga' => $organizationId, 'siswa' => $enrollmentId]);
    }
}
