<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Dormitory\Application\Visit\VisitDirectory;

/**
 * Riwayat kunjungan anak di portal orang tua/wali "Anak saya" (PRD-010 DM-10, OD-DA-12). Hanya baca: tanggal, jam
 * datang–pulang, pengunjung, hubungan, jumlah orang — tanpa catatan & nama petugas.
 *
 * Akses TIDAK memakai izin/role: cukup tautan orang tua/wali (kontrak Academic GuardianChildren) antara membership
 * yang login dan siswa itu, sama dengan Tagihan & Tabungan. Bukan anaknya → 404.
 */
final class ChildVisitController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly GuardianChildren $children,
    ) {}

    public function index(Request $request, string $student, VisitDirectory $directory): Response
    {
        $context = $this->tenantContext->require();
        $child = $this->children->child($context->tenantId, $context->membershipId, $student) ?? abort(404);

        return Inertia::render('dormitory/child-visits', [
            'child' => ['id' => $child['id'], 'name' => $child['name']],
            'visits' => $directory->forChild($context->tenantId, $child['membership_id'], max(1, $request->integer('halaman', 1))),
        ]);
    }
}
