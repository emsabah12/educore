<?php

namespace Modules\Inventory\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Report\ActivityReport;
use Modules\Inventory\Application\Report\AssetReports;
use Modules\Inventory\Application\Report\AssetSummaryExport;
use Modules\Inventory\Application\Report\ReportPeriod;
use Modules\Inventory\Application\Report\ReportWorkbook;
use Modules\Inventory\Application\Report\SupplyReport;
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

    /** Rekap barang habis pakai per periode (PRD-013 §13.6). */
    public function supplies(Request $request, SupplyReport $report): Response
    {
        $this->assertCanView();

        [$filters, $organizations, $period] = $this->supplyInput($request);

        return Inertia::render('inventory/reports/supplies', [
            'filters' => $filters,
            'period' => $period->toArray(),
            'options' => [
                'organizations' => $this->reports->organizationOptions($this->tenantId()),
                'warehouses' => $report->warehouseOptions($this->tenantId(), $organizations),
                'categories' => $report->categoryOptions($this->tenantId()),
            ],
            'report' => $report->build($this->tenantId(), $organizations, $filters, $period),
            'screenLimit' => SupplyReport::SCREEN_MOVEMENTS,
        ]);
    }

    public function suppliesExport(Request $request, SupplyReport $report, ReportWorkbook $workbook, AuditLogger $audit): BinaryFileResponse
    {
        $this->assertCanView();

        [$filters, $organizations, $period] = $this->supplyInput($request);
        $data = $report->build($this->tenantId(), $organizations, $filters, $period, null);

        return $this->download($workbook, $audit, 'rekap-habis-pakai', 'rekap_habis_pakai', count($data['rows']), [
            ['name' => 'Rekap', 'headings' => ['Lembaga', 'Gudang', 'Barang', 'Kategori', 'Satuan', 'Saldo awal', 'Masuk', 'Keluar', 'Penyesuaian', 'Saldo akhir', 'Minimum', 'Menipis'],
                'rows' => array_map(fn (array $row): array => [$row['organization'], $row['warehouse'], $row['supply'], $row['category'], $row['unit'], $row['opening'], $row['in'], $row['out'], $row['adjust'], $row['closing'], $row['minimum'], $row['low'] ? 'Ya' : ''], $data['rows'])],
            ['name' => 'Pemakaian', 'headings' => ['Lembaga', 'Penerima', 'Barang', 'Satuan', 'Jumlah keluar', 'Kali keluar'],
                'rows' => array_map(fn (array $row): array => [$row['organization'], $row['recipient'], $row['supply'], $row['unit'], $row['quantity'], $row['issues']], $data['usage'])],
            ['name' => 'Rincian', 'headings' => ['Tanggal', 'Lembaga', 'Gudang', 'Barang', 'Satuan', 'Jenis', 'Jumlah', 'Saldo sesudahnya', 'Dokumen'],
                'rows' => array_map(fn (array $row): array => [CarbonImmutable::parse($row['date'])->format('d/m/Y'), $row['organization'], $row['warehouse'], $row['supply'], $row['unit'], $row['type'], $row['quantity'], $row['balance_after'], $row['document']], $data['movements'])],
            ['name' => 'Keterangan', 'headings' => ['Keterangan', 'Isi'], 'rows' => [
                ['Laporan', 'Rekap barang habis pakai'],
                ['Periode', $period->label()],
                ['Masuk', 'Penerimaan dikurangi batal masuk dalam periode.'],
                ['Keluar', 'Barang keluar dan permintaan diserahkan, dikurangi yang dibatalkan, dalam periode.'],
                ['Penyesuaian', 'Penyesuaian opname dari sesi hitung stok yang ditutup dalam periode (+ lebih, − kurang).'],
                ['Menipis', 'Saldo akhir sama dengan atau di bawah stok minimum yang berlaku sekarang.'],
                ['Tanggal unduh', BusinessClock::today()->format('d/m/Y')],
            ]],
        ]);
    }

    /** Rekap kegiatan aset per periode (PRD-013 §13.7). */
    public function activity(Request $request, ActivityReport $report): Response
    {
        $this->assertCanView();

        $selected = $this->selectedOrganization($request);
        $period = ReportPeriod::fromQuery($request->query('bulan'), $request->query('dari'), $request->query('sampai'));

        return Inertia::render('inventory/reports/activity', [
            'filters' => ['lembaga' => $selected],
            'period' => $period->toArray(),
            'organizations' => $this->reports->organizationOptions($this->tenantId()),
            'sections' => $report->build($this->tenantId(), $this->reports->organizations($selected), $period),
            'screenLimit' => ActivityReport::SCREEN_ROWS,
        ]);
    }

    public function activityExport(Request $request, ActivityReport $report, ReportWorkbook $workbook, AuditLogger $audit): BinaryFileResponse
    {
        $this->assertCanView();

        $selected = $this->selectedOrganization($request);
        $period = ReportPeriod::fromQuery($request->query('bulan'), $request->query('dari'), $request->query('sampai'));
        $sections = $report->build($this->tenantId(), $this->reports->organizations($selected), $period, null);
        $summary = [['Periode', $period->label()]];

        foreach ($sections as $section) {
            foreach ($section['summary'] as $item) {
                $summary[] = [$section['title'].' — '.$item['label'], $item['value']];
            }
        }

        $summary[] = ['Tanggal unduh', BusinessClock::today()->format('d/m/Y')];
        $sheets = [['name' => 'Ringkasan', 'headings' => ['Keterangan', 'Jumlah'], 'rows' => $summary]];

        foreach ($sections as $section) {
            $sheets[] = ['name' => $section['title'], 'headings' => $section['columns'], 'rows' => $section['rows']];
        }

        return $this->download($workbook, $audit, 'rekap-kegiatan-aset', 'rekap_kegiatan_aset', array_sum(array_column($sections, 'total_rows')), $sheets);
    }

    /**
     * @param  list<array{name: string, headings: list<string>, rows: iterable<list<string|int|null>>}>  $sheets
     */
    private function download(ReportWorkbook $workbook, AuditLogger $audit, string $file, string $kind, int $rows, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'educore-rekap-');

        if ($path === false) {
            abort(500, 'File rekap tidak bisa dibuat.');
        }

        $workbook->write($path, $sheets);
        $audit->record(InventoryAuditAction::REPORT_EXPORTED, InventoryAuditAction::SUBJECT_REPORT, null, ['laporan' => $kind, 'baris' => $rows], tenantId: $this->tenantId());

        return response()
            ->download($path, $file.'-'.BusinessClock::today()->toDateString().'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /**
     * @return array{0: array{lembaga: string|null, gudang: string|null, kategori: string|null}, 1: list<string>, 2: ReportPeriod}
     */
    private function supplyInput(Request $request): array
    {
        $uuid = fn (string $key): ?string => is_string($request->query($key)) && Str::isUuid((string) $request->query($key)) ? (string) $request->query($key) : null;
        $filters = ['lembaga' => $this->selectedOrganization($request), 'gudang' => $uuid('gudang'), 'kategori' => $uuid('kategori')];

        return [$filters, $this->reports->organizations($filters['lembaga']), ReportPeriod::fromQuery($request->query('bulan'), $request->query('dari'), $request->query('sampai'))];
    }

    /**
     * Jumlah barang inventaris per tahun perolehan (PRD-013 §21.5, IV-17b): satu lembaga (wajib), kategori, rentang tahun.
     */
    public function yearRecap(Request $request): Response
    {
        $this->assertCanView();
        [$filters, $recap] = $this->yearRecapData($request);

        return Inertia::render('inventory/reports/year-recap', [
            'filters' => $filters,
            'recap' => $recap,
            'options' => [
                'organizations' => $this->reports->organizationOptions($this->tenantId()),
                'categories' => $filters['lembaga'] === null ? [] : $this->reports->categoryOptions($this->tenantId(), [$filters['lembaga']]),
            ],
            'maxYears' => AssetReports::YEAR_RECAP_MAX_YEARS,
        ]);
    }

    public function yearRecapExport(Request $request, AuditLogger $audit): BinaryFileResponse
    {
        $this->assertCanView();
        [$filters, $recap] = $this->yearRecapData($request);

        if ($filters['lembaga'] === null || $recap === null) {
            abort(404);
        }

        $organization = (string) DB::table('organizations')->where('id', $filters['lembaga'])->value('name');
        $rows = [];

        foreach ($recap['groups'] as $group) {
            $rows[] = [$group['category'], null, ...array_fill(0, count($recap['years']) + 1, null)];

            foreach ($group['rows'] as $index => $row) {
                $rows[] = [$index + 1, $row['name'], ...array_values($row['counts']), $row['total']];
            }

            $rows[] = [null, 'Jumlah '.$group['category'], ...array_values($group['totals']), $group['total']];
        }

        $rows[] = [null, 'JUMLAH SELURUHNYA', ...array_values($recap['totals']), $recap['total']];
        $years = array_values(array_map(fn (int $year): string => (string) $year, $recap['years']));

        return $this->download(app(ReportWorkbook::class), $audit, 'jumlah-barang-per-tahun', 'per_tahun_perolehan', count($rows), [
            ['name' => 'Rekap', 'headings' => ['No.', "Jumlah Barang Inventaris {$organization} — nama barang", ...$years, 'Jumlah'], 'rows' => $rows],
            ['name' => 'Keterangan', 'headings' => ['Keterangan'], 'rows' => [
                ["Lembaga pemilik: {$organization}"],
                ['Isi: aset dimiliki (tidak termasuk yang sudah dihapus atau dipindah), dihitung per tahun masuk.'],
                ['Dicetak: '.BusinessClock::todayString()],
            ]],
        ]);
    }

    /**
     * @return array{0: array{lembaga: string|null, kategori: string|null, dari: int|null, sampai: int|null}, 1: array<string, mixed>|null}
     */
    private function yearRecapData(Request $request): array
    {
        $uuid = fn (string $key): ?string => is_string($request->query($key)) && Str::isUuid((string) $request->query($key)) ? (string) $request->query($key) : null;
        $year = fn (string $key): ?int => is_string($request->query($key)) && preg_match('/^\d{4}$/', (string) $request->query($key)) === 1 ? (int) $request->query($key) : null;
        $filters = ['lembaga' => $this->selectedOrganization($request), 'kategori' => $uuid('kategori'), 'dari' => $year('dari'), 'sampai' => $year('sampai')];

        return [$filters, $filters['lembaga'] === null ? null : $this->reports->yearRecap($this->tenantId(), $filters['lembaga'], $filters['kategori'], $filters['dari'], $filters['sampai'])];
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
