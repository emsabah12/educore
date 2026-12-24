<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Damage\DamageDirectory;
use Modules\Inventory\Application\Damage\DamagePhotoStore;
use Modules\Inventory\Application\Damage\DecideDamage;
use Modules\Inventory\Application\Maintenance\MaintenanceDirectory;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Sarpras → Kerusakan & perawatan (PRD-013 §10.3–10.4, IV-6a): antrean laporan masuk & riwayat (izin lihat atau PIC
 * ruangan), detail berfoto, terima/tolak (izin kelola di lembaga pemilik; di luar cakupan 404, tanpa izin 403).
 * Tab Dalam perbaikan & riwayat perawatan: IV-6b.
 */
final class DamageReportController
{
    use HandlesInventoryActions;

    /** Laporan masuk · Dalam perbaikan (IV-6b) · Riwayat. */
    private const TABS = ['masuk', 'perbaikan', 'riwayat'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly DamageDirectory $directory,
    ) {}

    public function index(Request $request, MaintenanceDirectory $maintenance): Response
    {
        if (! $this->directory->canBrowse()) {
            abort(403);
        }

        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'masuk';
        $lembaga = $request->query('lembaga');
        $filters = [
            'tab' => $tab,
            // Riwayat: laporan (bawaan) atau perawatan (IV-6b).
            'jenis' => $request->query('jenis') === 'perawatan' ? 'perawatan' : 'laporan',
            'q' => mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100),
            'lembaga' => is_string($lembaga) && Str::isUuid($lembaga) ? $lembaga : null,
        ];
        $page = (int) $request->query('page', '1');
        $maintenances = $tab === 'perbaikan' || ($tab === 'riwayat' && $filters['jenis'] === 'perawatan');
        $reportFilters = ['tab' => $tab === 'riwayat' ? 'riwayat' : 'masuk', 'q' => $filters['q'], 'lembaga' => $filters['lembaga']];
        $reports = $this->directory->list($this->tenantId(), $reportFilters, $maintenances ? 1 : $page);
        $repairs = $maintenance->list($this->tenantId(), ['running' => $tab === 'perbaikan', 'q' => $filters['q'], 'lembaga' => $filters['lembaga']], $maintenances ? $page : 1);

        return Inertia::render('inventory/damage/index', [
            'filters' => $filters,
            'reports' => $maintenances ? [] : $reports['rows'],
            'maintenances' => $maintenances ? $repairs['rows'] : [],
            'page' => $maintenances ? $repairs['page'] : $reports['page'],
            'pending' => $reports['pending'],
            'running' => $repairs['running'],
            'organizations' => $this->viewableOrganizations(),
        ]);
    }

    public function show(string $report): Response
    {
        $target = $this->find($report);

        if (! $this->directory->canView($target, $this->actorId())) {
            abort(404);
        }

        $maintenanceId = app(MaintenanceDirectory::class)->forReport($target->id);

        return Inertia::render('inventory/damage/show', $this->directory->show($target) + [
            // IV-6b: perawatan yang menindaklanjuti laporan ini, atau tombol Mulai perawatan (petugas, laporan Diterima).
            'maintenanceId' => $maintenanceId,
            'canStartMaintenance' => $target->status === DamageStatus::Accepted && $maintenanceId === null
                && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            'canDecide' => $target->status === DamageStatus::Reported && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            'canCancel' => $target->status === DamageStatus::Reported && $target->reporter_id === $this->actorId(),
            'severities' => array_values(array_filter(AssetCondition::options(), fn (array $option): bool => $option['value'] !== AssetCondition::Good->value)),
        ]);
    }

    public function accept(Request $request, string $report, DecideDamage $decide): RedirectResponse
    {
        $target = $this->find($report);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): DamageReport => $decide->accept($target, self::optional($request->input('severity')), self::optional($request->input('quantity')), $this->actorId()), 'accept');

        return $this->done('Laporan diterima; kondisi aset diperbarui.');
    }

    public function reject(Request $request, string $report, DecideDamage $decide): RedirectResponse
    {
        $target = $this->find($report);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): DamageReport => $decide->reject($target, $request->input('reason'), $this->actorId()), 'reject');

        return $this->done('Laporan kerusakan ditolak.');
    }

    /**
     * Foto laporan: hanya bagi yang boleh melihat laporannya (pelapor, izin lihat, PIC ruangan). Selain itu 404.
     */
    public function photo(string $report, string $photo, DamagePhotoStore $store): HttpResponse
    {
        $target = $this->find($report);

        if (! $this->directory->canView($target, $this->actorId())) {
            abort(404);
        }

        $row = Str::isUuid($photo) ? $this->directory->photo($target->id, $photo) : null;
        $response = $row === null ? null : $store->response($row->path, $row->mime);

        return $response ?? abort(404);
    }

    private function find(string $id): DamageReport
    {
        $report = Str::isUuid($id) ? DamageReport::query()->find($id) : null;

        if (! $report instanceof DamageReport) {
            abort(404);
        }

        return $report;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function viewableOrganizations(): array
    {
        $ids = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $result = [];

        foreach (DB::table('inv_damage_reports as r')->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->where('r.tenant_id', $this->tenantId())->whereIn('r.organization_id', $ids)
            ->distinct()->orderBy('o.name')->get(['o.id', 'o.name']) as $row) {
            $result[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $result;
    }
}
