<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Report\AssetReports;
use Modules\Inventory\Application\Report\AssetSummaryExport;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dashboard Sarpras & Ringkasan aset (PRD-013 §13.2–§13.3, IV-9a). Semua pemegang `inventory.items.view` sesuai
 * cakupannya (OD-IV-44); lembaga di luar cakupan pada saringan diabaikan.
 */
final class InventoryReportController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetReports $reports,
    ) {}

    public function dashboard(Request $request): Response
    {
        $this->assertCanView();

        $selected = $this->selectedOrganization($request);

        return Inertia::render('inventory/dashboard', [
            'filters' => ['lembaga' => $selected],
            'organizations' => $this->reports->organizationOptions($this->tenantId()),
            'dashboard' => $this->reports->dashboard($this->tenantId(), $this->reports->organizations($selected)),
            'today' => BusinessClock::todayString(),
        ]);
    }

    public function summary(Request $request): Response
    {
        $this->assertCanView();

        $filters = $this->summaryFilters($request);
        $organizations = $this->reports->organizations($filters['lembaga']);

        return Inertia::render('inventory/reports/summary', [
            'filters' => $filters,
            'groups' => array_map(fn (string $key, string $label): array => ['value' => $key, 'label' => $label], array_keys(AssetReports::GROUPS), AssetReports::GROUPS),
            'options' => [
                'organizations' => $this->reports->organizationOptions($this->tenantId()),
                'categories' => $this->reports->categoryOptions($this->tenantId(), $organizations),
                'buildings' => $this->reports->buildingOptions($this->tenantId(), $organizations),
            ],
            'summary' => $this->reports->summary($this->tenantId(), $organizations, $filters),
            'today' => BusinessClock::todayString(),
        ]);
    }

    public function summaryExport(Request $request, AssetSummaryExport $export, AuditLogger $audit): BinaryFileResponse
    {
        $this->assertCanView();

        $filters = $this->summaryFilters($request);
        $organizations = $this->reports->organizations($filters['lembaga']);
        $summary = $this->reports->summary($this->tenantId(), $organizations, $filters);
        $path = tempnam(sys_get_temp_dir(), 'educore-ringkasan-');

        if ($path === false) {
            abort(500, 'File ringkasan aset tidak bisa dibuat.');
        }

        $label = fn (array $options, ?string $value, string $fallback): string => $value === null ? $fallback : (string) (collect($options)->firstWhere('value', $value)['label'] ?? $fallback);
        $export->write($path, $summary, [
            ['Laporan', 'Ringkasan aset Sarpras'],
            ['Tanggal unduh', BusinessClock::today()->format('d/m/Y')],
            ['Lembaga', $label($this->reports->organizationOptions($this->tenantId()), $filters['lembaga'], 'Semua lembaga dalam cakupan')],
            ['Kategori', $label($this->reports->categoryOptions($this->tenantId(), $organizations), $filters['kategori'], 'Semua kategori')],
            ['Gedung', $label($this->reports->buildingOptions($this->tenantId(), $organizations), $filters['gedung'], 'Semua gedung')],
            ['Aset dihitung', 'Aset dimiliki: berstatus Aktif, Dipinjam, Dalam perbaikan, atau Diajukan dihapus. Dihapuskan, Hilang, dan Dibatalkan tidak dihitung.'],
            ['Kode & jumlah barang', 'Kode = jumlah catatan aset; jumlah barang = jumlah fisik (per unit 1, kolektif sesuai jumlahnya).'],
            ['Nilai perolehan', 'Nilai satuan × jumlah, tanpa penyusutan. Barang tanpa nilai dihitung 0 (lihat kolom Kode tanpa nilai).'],
            ['Keadaan', 'Angka adalah keadaan saat diunduh.'],
        ]);

        $audit->record(InventoryAuditAction::REPORT_EXPORTED, InventoryAuditAction::SUBJECT_REPORT, null, ['laporan' => 'ringkasan_aset', 'baris' => $summary['totals']['codes']], tenantId: $this->tenantId());

        return response()
            ->download($path, AssetSummaryExport::fileName(BusinessClock::today()), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    private function assertCanView(): void
    {
        if (! $this->authorization->allows(InventoryAccess::VIEW)) {
            abort(403);
        }
    }

    private function selectedOrganization(Request $request): ?string
    {
        $value = $request->query('lembaga');

        return is_string($value) && Str::isUuid($value) && in_array($value, $this->reports->scope(), true) ? $value : null;
    }

    /**
     * @return array{lembaga: string|null, kategori: string|null, gedung: string|null}
     */
    private function summaryFilters(Request $request): array
    {
        $uuid = fn (string $key): ?string => is_string($request->query($key)) && Str::isUuid((string) $request->query($key)) ? (string) $request->query($key) : null;

        return ['lembaga' => $this->selectedOrganization($request), 'kategori' => $uuid('kategori'), 'gedung' => $uuid('gedung')];
    }
}
