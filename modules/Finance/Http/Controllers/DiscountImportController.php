<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Discount\Import\DiscountImportColumns;
use Modules\Finance\Application\Discount\Import\DiscountImporter;
use Modules\Finance\Application\Discount\Import\DiscountImportHistory;
use Modules\Finance\Application\Discount\Import\DiscountImportReader;
use Modules\Finance\Application\Discount\Import\DiscountImportTemplate;
use Modules\Finance\Application\Discount\Import\PendingDiscountImport;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor potongan massal (PRD-003 §27, FN-12): pilih lembaga & tahun ajaran → unduh template → unggah → pratinjau
 * Siap/Peringatan/Salah → simpan (semua atau tidak, centang Terapkan opsional) / batal. Pola impor tunggakan awal.
 *
 * Butuh `finance.invoices.manage` di lembaga itu: lembaga di luar cakupan lihat tagihan → 404; terlihat tetapi tanpa izin
 * kelola tagihan → 403.
 */
final class DiscountImportController
{
    use WorksPerOrganization;

    public const MAX_KILOBYTES = 2048;

    private const TIME_LIMIT_SECONDS = 300;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
        private readonly PendingDiscountImport $store,
        private readonly AcademicYears $years,
    ) {}

    public function index(Request $request, DiscountImportReader $reader, DiscountImporter $importer, DiscountImportHistory $history): Response
    {
        $organizations = array_values(array_filter(
            $this->organizations(),
            fn (array $option): bool => $this->authorization->allows(FinanceAccess::INVOICES_MANAGE, $option['value']),
        ));

        if ($organizations === []) {
            abort(403);
        }

        $pending = $this->store->current($request->session(), $this->tenantId());
        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'), $pending['organization_id'] ?? null);
        $organization = $this->organization($organizationId);
        $pendingHere = $pending !== null && $pending['organization_id'] === $organization->id ? $pending : null;
        [$yearOptions, $yearId] = $this->yearOptions($this->years, $organization->id, $pendingHere['academic_year_id'] ?? $request->query('tahun'));
        $pendingProps = null;
        $preview = null;

        // File milik lembaga lain di session tidak ditampilkan di sini (tetap tersimpan sampai diganti/kedaluwarsa).
        if ($pendingHere !== null) {
            $year = $this->year($organization->id, $pendingHere['academic_year_id']);

            try {
                ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);
                // Selalu diperiksa ulang: data bisa berubah sejak diunggah (mis. potongan diubah lewat form).
                $preview = $importer->preview($this->tenantId(), $organization->id, $year, $reader->read($pendingHere['path'], $pendingHere['extension']));
                $pendingProps = ['name' => $pendingHere['name'], 'year' => $year['name']];
            } catch (ImportFileException) {
                $this->store->forget($request->session());
            }
        }

        return Inertia::render('finance/discount-import', [
            'organizations' => $organizations,
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'code' => $organization->code],
            'years' => array_map(fn (array $year): array => ['value' => $year['value'], 'label' => $year['label']], $yearOptions),
            'yearId' => $yearId,
            'pending' => $pendingProps,
            'preview' => $preview,
            'history' => $history->recent($this->tenantId(), $organization->id),
            'columns' => array_map(fn (array $column): array => ['key' => $column['key'], 'label' => $column['label'], 'required' => $column['required'], 'hint' => $column['hint']], DiscountImportColumns::all()),
            'limits' => ['rows' => DiscountImportReader::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
        ]);
    }

    public function template(Request $request, DiscountImportTemplate $template): BinaryFileResponse
    {
        $organization = $this->organization($request->query('lembaga'));
        $year = $this->year($organization->id, $request->query('tahun'));
        $path = tempnam(sys_get_temp_dir(), 'educore-template-');

        if ($path === false) {
            abort(500, 'Template tidak bisa dibuat.');
        }

        $template->write($this->tenantId(), $organization, $year, $path);

        return response()
            ->download($path, DiscountImportTemplate::fileName($organization, $year), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function upload(Request $request, DiscountImportReader $reader): RedirectResponse
    {
        $organization = $this->organization($request->input('organization_id'));
        $year = $this->year($organization->id, $request->input('academic_year_id'));

        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:xlsx,csv'],
        ], [
            'file.required' => 'Pilih file .xlsx atau .csv.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
            'file.extensions' => 'File harus berformat .xlsx atau .csv.',
            'file.uploaded' => 'File gagal diunggah. Coba lagi; ukuran maksimal 2 MB.',
        ]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Pilih satu file .xlsx atau .csv.']);
        }

        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        // File yang tidak bisa dibaca sama sekali langsung ditolak dan tidak disimpan.
        try {
            $reader->read($file->getRealPath() ?: $file->getPathname(), $extension);
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $this->store->put($request->session(), $file, $this->tenantId(), $organization->id, $year['id']);

        return redirect()->route('finance.discount-import.index', ['lembaga' => $organization->id]);
    }

    public function save(Request $request, DiscountImportReader $reader, DiscountImporter $importer): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor. Unggah file terlebih dahulu.']);
        }

        $organization = $this->organization($pending['organization_id']);
        $year = $this->year($organization->id, $pending['academic_year_id']);
        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        try {
            $saved = $importer->save(
                $this->tenantId(),
                $organization->id,
                $year,
                $reader->read($pending['path'], $pending['extension']),
                $pending['name'],
                $this->tenantContext->require()->membershipId,
                $request->boolean('confirm_warnings'),
                $request->boolean('apply'),
            );
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        if ($saved['failure'] !== null) {
            throw ValidationException::withMessages(['save' => $saved['failure']]);
        }

        $this->store->forget($request->session());
        $result = $saved['result'];
        $message = "{$result['ready']} potongan ({$result['created']} baru, {$result['replaced']} diganti) diimpor untuk {$organization->name}, {$year['name']}.";

        if ($request->boolean('apply')) {
            $message .= " {$saved['applied']} tagihan disesuaikan".($saved['skipped'] > 0 ? ", {$saved['skipped']} dilewati." : '.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('finance.discount-import.index', ['lembaga' => $organization->id, 'tahun' => $year['id']]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());
        $this->store->forget($request->session());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impor dibatalkan. File sudah dihapus.']);

        return redirect()->route('finance.discount-import.index', $pending === null ? [] : ['lembaga' => $pending['organization_id'], 'tahun' => $pending['academic_year_id']]);
    }

    /**
     * Tahun ajaran kalender lembaga ini; selain itu 404.
     *
     * @return array{id: string, name: string, start_date: string, end_date: string}
     */
    private function year(string $organizationId, mixed $yearId): array
    {
        foreach ($this->years->forOrganization($this->tenantId(), $organizationId) as $year) {
            if (is_string($yearId) && $year['id'] === $yearId) {
                return ['id' => $year['id'], 'name' => $year['name'], 'start_date' => $year['start_date'], 'end_date' => $year['end_date']];
            }
        }

        abort(404);
    }

    /**
     * Lembaga tempat pengguna boleh mengelola tagihan: hanya node LEMBAGA aktif.
     */
    private function organization(mixed $id): Organization
    {
        $organization = is_string($id) && Str::isUuid($id)
            ? Organization::query()
                ->whereKey($id)
                ->where('type', OrganizationType::Lembaga->value)
                ->where('status', OrganizationStatus::Active->value)
                ->first()
            : null;

        if (! $organization instanceof Organization) {
            abort(404);
        }

        $this->authorizeAt($organization->id, FinanceAccess::INVOICES_MANAGE);

        return $organization;
    }
}
