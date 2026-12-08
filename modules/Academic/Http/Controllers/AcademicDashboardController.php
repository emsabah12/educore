<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Calendar\AgendaQuery;
use Modules\Academic\Application\Dashboard\AcademicDashboard;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;

/**
 * Dashboard Akademik (PRD-002 §23, AC-10a/10b). Terbuka bagi pemilik izin lihat siswa; angka hanya dari
 * lembaga yang terlihat di lembaga kerja aktif (cakupan sama dengan daftar siswa, §5.3).
 */
final class AcademicDashboardController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
    ) {}

    /** Agenda di dashboard: 14 hari ke depan, maks. 5 (PRD-002 §24.4). */
    public const AGENDA_DAYS = 14;

    public const AGENDA_LIMIT = 5;

    public function index(Request $request, StudentVisibility $visibility, AcademicDashboard $dashboard, AgendaQuery $agenda): Response
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        $tenantId = $this->tenantContext->require()->tenantId;
        $organizations = $this->organizations($visibility);
        $chosen = $request->query('lembaga');
        $chosen = is_string($chosen) && in_array($chosen, array_column($organizations, 'id'), true) ? $chosen : null;
        $counted = $chosen === null
            ? $organizations
            : array_values(array_filter($organizations, fn (array $organization): bool => $organization['id'] === $chosen));

        $today = BusinessClock::todayString();
        $data = $dashboard->build($tenantId, $counted, $today);

        return Inertia::render('academic/dashboard', [
            'filters' => ['lembaga' => $chosen],
            'options' => [
                'organizations' => array_map(
                    fn (array $organization): array => ['value' => $organization['id'], 'label' => $organization['name']],
                    $organizations,
                ),
            ],
            'today' => $today,
            'rows' => $data['rows'],
            'summary' => $data['summary'],
            'followUps' => $data['follow_ups'],
            'agenda' => $agenda->upcoming($tenantId, array_column($counted, 'id'), $today, self::AGENDA_DAYS, self::AGENDA_LIMIT),
            'canCreate' => $this->authorization->allows(AcademicAccess::STUDENTS_MANAGE),
        ]);
    }

    /**
     * Lembaga aktif (bukan unit/biro) yang terlihat dengan izin lihat siswa, urut nama.
     *
     * @return list<array{id: string, name: string}>
     */
    private function organizations(StudentVisibility $visibility): array
    {
        $query = Organization::query()
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name');
        $nodeIds = $visibility->nodeIds(AcademicAccess::STUDENTS_VIEW);

        if ($nodeIds !== null) {
            $query->whereIn('id', $nodeIds);
        }

        $list = [];

        foreach ($query->get() as $organization) {
            $list[] = ['id' => (string) $organization->id, 'name' => (string) $organization->name];
        }

        return $list;
    }
}
