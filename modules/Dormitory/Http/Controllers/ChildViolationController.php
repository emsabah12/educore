<?php

namespace Modules\Dormitory\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Dormitory\Application\Violation\ViolationDirectory;

/**
 * Pelanggaran & poin anak di portal orang tua/wali (PRD-010 DM-11, OD-DA-15): per tahun ajaran total poin, tanda
 * sanksi, daftar tanggal/jenis/poin — tanpa kronologi & nama pencatat; catatan batal tidak ditampilkan.
 * Akses dari tautan orang tua/wali (bukan role); bukan anaknya → 404.
 */
final class ChildViolationController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly GuardianChildren $children,
    ) {}

    public function index(string $student, ViolationDirectory $directory): Response
    {
        $context = $this->tenantContext->require();
        $child = $this->children->child($context->tenantId, $context->membershipId, $student) ?? abort(404);

        return Inertia::render('dormitory/child-violations', [
            'child' => ['id' => $child['id'], 'name' => $child['name']],
            'years' => $directory->forChild($context->tenantId, $child['membership_id']),
        ]);
    }
}
