<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Import\PaymentImportColumns;
use Modules\Finance\Application\Import\PaymentImporter;
use Modules\Finance\Application\Import\PaymentImportHistory;
use Modules\Finance\Application\Import\PaymentImportReader;
use Modules\Finance\Application\Import\PaymentImportTemplate;
use Modules\Finance\Application\Import\PendingPaymentImport;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor pembayaran dari template (PRD-003 §22.1, FN-8a): pilih lembaga → unduh template → unggah → pratinjau
 * Siap/Peringatan/Salah → simpan (semua atau tidak) / batal. Pola impor aset (PRD-013 §6.6).
 *
 * Butuh `finance.payments.manage` di lembaga itu (Bendahara, Admin Keuangan, Admin Yayasan): lembaga di luar cakupan
 * lihat tagihan → 404; terlihat tetapi tanpa izin kelola pembayaran → 403.
 */
final class PaymentImportController
{
    use WorksPerOrganization;

    public const MAX_KILOBYTES = 2048;

    /** Seribu baris diperiksa & disimpan lewat jalur Kasir (kuitansi, buku kas, jurnal); lebih lama dari batas bawaan PHP. */
    private const TIME_LIMIT_SECONDS = 300;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
        private readonly PendingPaymentImport $store,
    ) {}

    public function index(Request $request, PaymentImportReader $reader, PaymentImporter $importer, PaymentImportHistory $history): Response
    {
        $organizations = array_values(array_filter(
            $this->organizations(),
            fn (array $option): bool => $this->authorization->allows(FinanceAccess::PAYMENTS_MANAGE, $option['value']),
        ));

        if ($organizations === []) {
            abort(403);
        }

        $pending = $this->store->current($request->session(), $this->tenantId());
        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'), $pending['organization_id'] ?? null);
        $organization = $this->organization($organizationId);
        $pendingProps = null;
        $preview = null;

        // File milik lembaga lain di session tidak ditampilkan di sini (tetap tersimpan sampai diganti/kedaluwarsa).
        if ($pending !== null && $pending['organization_id'] === $organization->id) {
            try {
                ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);
                // Selalu diperiksa ulang: tagihan bisa berubah sejak diunggah (mis. dibayar di Kasir).
                $preview = $importer->preview($this->tenantId(), $organization->id, $reader->read($pending['path'], $pending['extension']));
                $pendingProps = ['name' => $pending['name']];
            } catch (ImportFileException) {
                $this->store->forget($request->session());
            }
        }

        return Inertia::render('finance/payment-import', [
            'organizations' => $organizations,
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'code' => $organization->code],
            'pending' => $pendingProps,
            'preview' => $preview,
            'history' => $history->recent($this->tenantId(), $organization->id),
            'columns' => PaymentImportColumns::all(),
            'limits' => ['rows' => PaymentImportReader::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
        ]);
    }

    public function template(Request $request, PaymentImportTemplate $template): BinaryFileResponse
    {
        $organization = $this->organization($request->query('lembaga'));
        $path = tempnam(sys_get_temp_dir(), 'educore-template-');

        if ($path === false) {
            abort(500, 'Template tidak bisa dibuat.');
        }

        $template->write($this->tenantId(), $organization, $path);

        return response()
            ->download($path, PaymentImportTemplate::fileName($organization), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function upload(Request $request, PaymentImportReader $reader): RedirectResponse
    {
        $organization = $this->organization($request->input('organization_id'));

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

        $this->store->put($request->session(), $file, $this->tenantId(), $organization->id);

        return redirect()->route('finance.payment-import.index', ['lembaga' => $organization->id]);
    }

    public function save(Request $request, PaymentImportReader $reader, PaymentImporter $importer): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor. Unggah file terlebih dahulu.']);
        }

        $organization = $this->organization($pending['organization_id']);
        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        try {
            $saved = $importer->save(
                $this->tenantId(),
                $organization->id,
                $reader->read($pending['path'], $pending['extension']),
                $pending['name'],
                $this->tenantContext->require()->membershipId,
                $request->boolean('confirm_warnings'),
            );
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        if ($saved['failure'] !== null) {
            throw ValidationException::withMessages(['save' => $saved['failure']]);
        }

        $this->store->forget($request->session());
        $result = $saved['result'];
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$result['ready']} pembayaran ({$this->rupiah($result['total'])}) berhasil diimpor untuk {$organization->name}."]);

        return redirect()->route('finance.payment-import.index', ['lembaga' => $organization->id]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());
        $this->store->forget($request->session());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impor dibatalkan. File sudah dihapus.']);

        return redirect()->route('finance.payment-import.index', $pending === null ? [] : ['lembaga' => $pending['organization_id']]);
    }

    /**
     * Lembaga tempat pengguna boleh mencatat pembayaran: di luar cakupan lihat → 404, tanpa izin kelola → 403.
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

        $this->authorizeAt($organization->id, FinanceAccess::PAYMENTS_MANAGE);

        return $organization;
    }

    private function rupiah(int $amount): string
    {
        return Rupiah::format($amount);
    }
}
