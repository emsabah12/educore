<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Laundry\Application\Participant\ParticipantDirectory;
use Modules\Partner\Contracts\CurrentPartner;

/**
 * Usaha saya → Peserta laundry (PRD-014 §9): mitra & pegawainya melihat pesertanya sendiri, tanpa bisa mengubah.
 * Id mitra selalu dari akun yang login (CurrentPartner), tidak pernah dari alamat.
 */
final class MyParticipantController
{
    public function __invoke(Request $request, TenantContext $tenantContext, CurrentPartner $current, ParticipantDirectory $directory): Response
    {
        $context = $tenantContext->require();
        $partner = $current->of($context->tenantId, $context->membershipId) ?? abort(404);
        $status = $request->query('status');
        $status = is_string($status) && in_array($status, ParticipantDirectory::STATUSES, true) ? $status : ParticipantDirectory::STATUS_CURRENT;
        $search = $request->query('cari');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';
        $page = ParticipantDirectory::page(
            ParticipantDirectory::search($directory->forPartner($context->tenantId, $partner['id'], $status), $search),
            (int) $request->integer('halaman', 1),
        );
        $organizations = Organization::query()->whereIn('id', array_column($page['rows'], 'organization_id'))->pluck('name', 'id');

        return Inertia::render('laundry/my-participants', [
            'businessName' => $partner['name'],
            'filters' => ['status' => $status, 'search' => $search],
            // Hanya kolom yang diizinkan §9: nama, NIS, kelas, tanggal. Alasan berhenti dan NISN tidak dikirim.
            'participants' => [...$page, 'rows' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'student_number' => $row['student_number'],
                'classes' => array_values(array_filter(array_map(fn (array $school): ?string => $school['class'] === null ? null : "{$school['name']} · {$school['class']}", $row['schools']))),
                'organization' => (string) ($organizations[$row['organization_id']] ?? ''),
                'start_on' => $row['start_on'],
                'end_on' => $row['end_on'],
                'status_label' => $row['status_label'],
            ], $page['rows'])],
        ]);
    }
}
