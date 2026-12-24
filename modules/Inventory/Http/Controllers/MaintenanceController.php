<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Damage\ReportDamage;
use Modules\Inventory\Application\Maintenance\MaintenanceDirectory;
use Modules\Inventory\Application\Maintenance\ManageMaintenance;
use Modules\Inventory\Application\Receipt\ReceiptFileStore;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\Maintenance\Maintenance;
use Modules\Inventory\Domain\Maintenance\MaintenanceHandler;
use Modules\Inventory\Domain\Maintenance\MaintenanceKind;
use Modules\Inventory\Domain\Maintenance\MaintenanceStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Perawatan aset (PRD-013 §10.2–10.4, IV-6b): mulai (dari detail aset atau laporan kerusakan Diterima), detail,
 * selesai (hasil per kondisi, biaya, nota), batalkan. Kelola: `inventory.items.manage` di lembaga pemilik (di luar
 * cakupan 404, tanpa izin 403). Lihat: izin lihat atau PIC ruangan; biaya & nota hanya untuk izin lihat.
 */
final class MaintenanceController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly MaintenanceDirectory $directory,
        private readonly AuthorizationService $authorization,
    ) {}

    public function create(Request $request, AssetDirectory $assets): Response
    {
        $report = $this->reportFromQuery($request->query('laporan'));
        $asset = $report !== null ? Asset::query()->find($report->asset_id) : $this->assetFromQuery($request->query('aset'));

        if (! $asset instanceof Asset) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $asset);

        return Inertia::render('inventory/maintenance/create', [
            'asset' => [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'tracking' => $asset->tracking->value,
                'location' => $assets->path($asset->location_id),
                'status' => $asset->status->value,
                'status_label' => $asset->status->label(),
                'condition' => ReportDamage::unitCondition($asset)->value,
                'free' => ['good' => $asset->freeGood(), 'minor' => $asset->qty_minor - $asset->qty_repair_minor, 'major' => $asset->qty_major - $asset->qty_repair_major],
            ],
            'report' => $report === null ? null : [
                'id' => $report->id,
                'severity' => $report->accepted_severity?->value,
                'severity_label' => $report->accepted_severity?->label(),
                'quantity' => $report->accepted_quantity,
            ],
            'kinds' => MaintenanceKind::options(),
            'handlers' => MaintenanceHandler::options(),
            'today' => BusinessClock::todayString(),
            'backdateDays' => ManageMaintenance::BACKDATE_DAYS,
        ]);
    }

    public function store(Request $request, ManageMaintenance $manage): RedirectResponse
    {
        $id = $request->input('asset_id');
        $asset = is_string($id) && Str::isUuid($id) ? Asset::query()->find($id) : null;

        if (! $asset instanceof Asset) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $asset);

        $created = $this->attempt(fn (): Maintenance => $manage->start($asset, $request->only([
            'kind', 'report_id', 'qty_good', 'qty_minor', 'qty_major', 'handled_by', 'vendor_name', 'started_on', 'note',
        ]), $this->actorId()), 'maintenance');

        return redirect()->route('inventory.maintenance.show', $created->id)->with('success', 'Perawatan dimulai; barang ditandai sedang diperbaiki.');
    }

    public function show(string $maintenance): Response
    {
        $target = $this->find($maintenance);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        $canManage = $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id);

        return Inertia::render('inventory/maintenance/show', [
            'maintenance' => $this->directory->show($target, $this->directory->canSeeCost($target)),
            'canManage' => $canManage && $target->status === MaintenanceStatus::Running,
            'canSeeCost' => $this->directory->canSeeCost($target),
            'today' => BusinessClock::todayString(),
        ]);
    }

    public function finish(Request $request, string $maintenance, ManageMaintenance $manage): RedirectResponse
    {
        $target = $this->find($maintenance);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $invoice = $request->file('invoice');

        $this->attempt(fn (): Maintenance => $manage->finish($target, $request->only([
            'finished_on', 'result_good', 'result_minor', 'result_major', 'cost', 'document_number', 'note',
        ]), $invoice instanceof UploadedFile ? $invoice : null, $this->actorId()), 'finish');

        return $this->done('Perawatan selesai; kondisi aset diperbarui.');
    }

    public function cancel(Request $request, string $maintenance, ManageMaintenance $manage): RedirectResponse
    {
        $target = $this->find($maintenance);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): Maintenance => $manage->cancel($target, $request->input('reason'), $this->actorId()), 'cancel');

        return $this->done('Perawatan dibatalkan.');
    }

    /** Nota perawatan: hanya pemegang izin lihat di lembaga pemilik (PIC tidak). */
    public function invoice(string $maintenance, ReceiptFileStore $files): BinaryFileResponse
    {
        $target = $this->find($maintenance);
        Gate::authorize(InventoryAccess::VIEW, $target);

        if ($target->invoice_path === null || ! $files->exists($target->invoice_path)) {
            abort(404);
        }

        return response()->download($files->absolutePath($target->invoice_path), $target->invoice_name ?? 'nota-perawatan');
    }

    private function find(string $id): Maintenance
    {
        $found = Str::isUuid($id) ? Maintenance::query()->find($id) : null;

        if (! $found instanceof Maintenance) {
            abort(404);
        }

        return $found;
    }

    private function assetFromQuery(mixed $id): ?Asset
    {
        return is_string($id) && Str::isUuid($id) ? Asset::query()->find($id) : null;
    }

    /** Laporan Diterima dari `?laporan=`; laporan lain/tak dikenal → 404. */
    private function reportFromQuery(mixed $id): ?DamageReport
    {
        if ($id === null || $id === '') {
            return null;
        }

        $report = is_string($id) && Str::isUuid($id) ? DamageReport::query()->find($id) : null;

        if (! $report instanceof DamageReport || $report->status !== DamageStatus::Accepted) {
            abort(404);
        }

        return $report;
    }
}
