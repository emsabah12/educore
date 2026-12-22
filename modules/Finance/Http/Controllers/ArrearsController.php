<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Invoice\ScopeFilter;
use Modules\Finance\Application\Invoice\StudentBillingAccess;
use Modules\Finance\Application\Report\Arrears;
use Modules\Finance\Application\Report\ArrearsExport;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tunggakan siswa (PRD-003 §6, FN-4a §17): ringkasan per lembaga dalam cakupan, lalu per kelas & per siswa
 * untuk lembaga terpilih, unduh .xlsx. Butuh `finance.billing.view`; lembaga di luar cakupan → 404.
 */
final class ArrearsController
{
    use WorksPerOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, Arrears $arrears, StudentBillingAccess $access): Response
    {
        // Lembaga dengan izin lihat tagihan, ditambah lembaga penagih tagihan santri lembaga/asrama saya (FN-10c).
        $organizations = $access->organizations($this->tenantId());

        if ($organizations === []) {
            abort(403);
        }

        $today = BusinessClock::todayString();
        $organizationIds = array_column($organizations, 'value');
        $organizationId = $this->pick($organizationIds, $request->query('lembaga'));
        $names = array_column($organizations, 'label', 'value');

        $summary = [];
        $full = [];
        $limited = [];
        $within = null;

        foreach ($organizationIds as $id) {
            $limit = $access->within($id);

            if ($limit === null) {
                $full[] = $id;
            } else {
                $limited[] = $id;
                $within = $limit;
            }
        }

        foreach (array_merge(
            $arrears->byOrganization($this->tenantId(), $full, $today),
            $arrears->byOrganization($this->tenantId(), $limited, $today, $within ?? []),
        ) as $row) {
            $summary[] = $row + ['name' => $names[$row['organization_id']] ?? ''];
        }

        usort($summary, fn (array $a, array $b): int => $b['total'] <=> $a['total'] ?: strcmp($a['organization_id'], $b['organization_id']));

        $data = null;
        $classOptions = [];
        $class = null;
        $scopeOptions = ['schools' => [], 'dormitories' => []];
        $scope = new ScopeFilter;
        $restricted = false;

        if ($organizationId !== null) {
            // Pilihan kelas & lingkup dari seluruh tunggakan lembaga (yang boleh dilihat, FN-10c); data yang
            // ditampilkan mengikuti saringan.
            $limit = $access->within($organizationId);
            $restricted = $limit !== null;
            $data = $arrears->forOrganization($this->tenantId(), $organizationId, $today, null, new ScopeFilter(within: $limit));
            $classOptions = Arrears::classOptions($data['classes']);
            $class = $this->pick(array_column($classOptions, 'value'), $request->query('kelas'), '') ?: null;
            $scopeOptions = $arrears->scopeOptions($this->tenantId(), $organizationId, $today, $limit);
            $scope = $this->scope($request, $scopeOptions, $limit);

            if ($class !== null || ! $scope->isEmpty()) {
                $data = $arrears->forOrganization($this->tenantId(), $organizationId, $today, $class, $scope);
            }
        }

        $students = $data['students'] ?? [];
        $lastPage = max(1, (int) ceil(count($students) / Arrears::PER_PAGE));
        $page = min(max(1, $request->integer('halaman', 1)), $lastPage);

        return Inertia::render('finance/arrears', [
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'today' => $today,
            'summary' => $summary,
            'classOptions' => $classOptions,
            'classFilter' => $class,
            'scope' => ['school' => $scope->school, 'class' => $scope->class, 'dormitory' => $scope->dormitory, 'building' => $scope->building, 'room' => $scope->room],
            'scopeOptions' => $scopeOptions,
            // Hanya tagihan santri lembaga/asrama pengguna; Kasir tidak bisa dibuka (FN-10c).
            'restricted' => $restricted,
            'arrears' => $data === null ? null : [
                'total' => $data['total'],
                'student_count' => count($students),
                'invoice_count' => count($data['invoices']),
                'classes' => $data['classes'],
                'students' => array_slice($students, ($page - 1) * Arrears::PER_PAGE, Arrears::PER_PAGE),
                'page' => $page,
                'last_page' => $lastPage,
            ],
        ]);
    }

    public function export(Request $request, ArrearsExport $export, Arrears $arrears, StudentBillingAccess $access): BinaryFileResponse
    {
        $organizationId = $request->query('lembaga');

        if (! is_string($organizationId) || ! in_array($organizationId, array_column($access->organizations($this->tenantId()), 'value'), true)) {
            abort(404);
        }

        $limit = $access->within($organizationId);
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();
        $today = BusinessClock::todayString();

        $requested = $request->query('kelas');
        $class = null;

        if (is_string($requested) && $requested !== '') {
            $options = Arrears::classOptions($arrears->forOrganization($this->tenantId(), $organizationId, $today, null, new ScopeFilter(within: $limit))['classes']);
            $class = $this->pick(array_column($options, 'value'), $requested, '') ?: null;
        }

        $scopeOptions = $arrears->scopeOptions($this->tenantId(), $organizationId, $today, $limit);
        $scope = $this->scope($request, $scopeOptions, $limit);

        $path = tempnam(sys_get_temp_dir(), 'educore-tunggakan-');

        if ($path === false) {
            abort(500, 'File tunggakan tidak bisa dibuat.');
        }

        $export->write($this->tenantId(), $organizationId, $organization->name, $today, $class, $path, $scope, $scope->describe($scopeOptions));

        return response()
            ->download($path, ArrearsExport::fileName($organization->code, $today), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    /**
     * Saringan Sekolah/Kelas & Asrama/Gedung/Kamar (FN-10b-2). Isian: sekolah, kelas_sekolah, asrama, gedung, kamar
     * (`kelas` sudah dipakai untuk kelas berjalan di lembaga penagih).
     *
     * @param  array{schools: list<array{value: string, label: string, classes: list<array{value: string, label: string}>}>, dormitories: list<array{value: string, label: string, buildings: list<array{value: string, label: string, rooms: list<array{value: string, label: string}>}>}>}  $options
     * @param  list<string>|null  $within
     */
    private function scope(Request $request, array $options, ?array $within): ScopeFilter
    {
        return ScopeFilter::pick($options, $request->query('sekolah'), $request->query('kelas_sekolah'), $request->query('asrama'), $request->query('gedung'), $request->query('kamar'), $within);
    }
}
