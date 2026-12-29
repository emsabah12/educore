<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Application\Report\LaundryReport;
use Modules\Laundry\Application\Report\LaundryReportExport;
use Modules\Laundry\Application\Report\SchoolYearMonths;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laundry → Laporan laundry (PRD-014 §10, LD-3): `laundry.participants.view`, per lembaga dalam cakupan.
 */
final class ReportController
{
    use WorksWithLaundry;

    public function __construct(
        private readonly LaundryReport $report,
        private readonly SchoolYearMonths $years,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize(LaundryAccess::VIEW);
        $organizations = $this->organizations();
        $organizationId = $this->choose(array_column($organizations, 'value'), $request->query('lembaga'), $organizations[0]['value'] ?? null);
        $years = $organizationId === null ? ['options' => [], 'current' => null] : $this->years->options($this->tenantId(), $organizationId);
        $yearId = $this->choose(array_column($years['options'], 'value'), $request->query('tahun'), $years['current']);
        $year = $organizationId === null || $yearId === null ? null : $this->years->find($this->tenantId(), $organizationId, $yearId);
        $months = $year['months'] ?? [];
        $month = $this->choose($months, $request->query('bulan'));

        return Inertia::render('laundry/reports', [
            'filters' => ['organization' => $organizationId, 'year' => $yearId, 'month' => $month],
            'options' => [
                'organizations' => $organizations,
                'years' => $years['options'],
                'months' => array_map(fn (string $value): array => ['value' => $value, 'label' => SchoolYearMonths::label($value)], $months),
            ],
            'report' => $organizationId === null || $year === null ? null : $this->report->build($this->tenantId(), $organizationId, $month === null ? $months : [$month]),
            'today' => BusinessClock::todayString(),
        ]);
    }

    public function export(Request $request, LaundryReportExport $export): BinaryFileResponse
    {
        Gate::authorize(LaundryAccess::VIEW);
        $organizationId = $this->choose(array_column($this->organizations(), 'value'), $request->query('lembaga')) ?? abort(404);
        $yearId = $request->query('tahun');
        $year = is_string($yearId) ? $this->years->find($this->tenantId(), $organizationId, $yearId) : null;
        $year ?? abort(404);
        $month = $this->choose($year['months'], $request->query('bulan'));
        $organization = Organization::query()->findOrFail($organizationId);
        $today = BusinessClock::todayString();
        $path = tempnam(sys_get_temp_dir(), 'educore-laundry-');

        if ($path === false) {
            abort(500, 'File laporan tidak bisa dibuat.');
        }

        $title = "Laporan laundry {$organization->name} — ".($month === null ? "tahun ajaran {$year['name']}" : SchoolYearMonths::label($month))." — per {$today}";
        $export->write($this->report->build($this->tenantId(), $organizationId, $month === null ? $year['months'] : [$month]), $title, $path);
        $code = strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $organization->code) ?? 'lembaga');

        return response()->download($path, "laporan-laundry-{$code}-{$today}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
