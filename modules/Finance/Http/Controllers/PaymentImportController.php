<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Import\Mutation\MutationFileReader;
use Modules\Finance\Application\Import\Mutation\MutationImporter;
use Modules\Finance\Application\Import\Mutation\PaymentSourceAliases;
use Modules\Finance\Application\Import\PaymentImportColumns;
use Modules\Finance\Application\Import\PaymentImporter;
use Modules\Finance\Application\Import\PaymentImportHistory;
use Modules\Finance\Application\Import\PaymentImportReader;
use Modules\Finance\Application\Import\PaymentImportTemplate;
use Modules\Finance\Application\Import\PendingPaymentImport;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor pembayaran dari template (PRD-003 §22.1, FN-8a): pilih lembaga → unduh template → unggah → pratinjau
 * Siap/Peringatan/Salah → simpan (semua atau tidak) / batal. Pola impor aset (PRD-013 §6.6).
 *
 * Impor mutasi Bank BJB / Sitrendi (PRD-003 §22.2, FN-8b-1): unggah file mutasi + jenis biaya tujuan → pratinjau →
 * bendahara memilih siswa untuk baris yang belum dikenali (bisa "diingat" sebagai pemetaan) → simpan.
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

    public function index(Request $request, PaymentImportReader $reader, PaymentImporter $importer, PaymentImportHistory $history, MutationFileReader $mutationReader, MutationImporter $mutations, PaymentSourceAliases $aliases): Response
    {
        $organizations = array_values(array_filter(
            $this->organizations(),
            fn (array $option): bool => $this->authorization->allows(FinanceAccess::PAYMENTS_MANAGE, $option['value']) && ! $this->cashierOnly($option['value']),
        ));

        if ($organizations === []) {
            abort(403);
        }

        $pending = $this->store->current($request->session(), $this->tenantId());
        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'), $pending['organization_id'] ?? null);
        $organization = $this->organization($organizationId);
        $pendingProps = null;
        $preview = null;
        $mutation = null;

        // File milik lembaga lain di session tidak ditampilkan di sini (tetap tersimpan sampai diganti/kedaluwarsa).
        if ($pending !== null && $pending['organization_id'] === $organization->id) {
            try {
                ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

                // Selalu diperiksa ulang: tagihan bisa berubah sejak diunggah (mis. dibayar di Kasir).
                if ($pending['kind'] === PendingPaymentImport::KIND_MUTATION) {
                    $mutation = $mutations->preview(
                        $this->tenantId(),
                        $organization->id,
                        $mutationReader->read($pending['path']),
                        $pending['fee_type'] ?? MutationImporter::DEFAULT_FEE_TYPE,
                        $this->store->decisions($request->session()),
                    );
                } else {
                    $preview = $importer->preview($this->tenantId(), $organization->id, $reader->read($pending['path'], $pending['extension']));
                }

                $pendingProps = ['name' => $pending['name'], 'kind' => $pending['kind']];
            } catch (ImportFileException) {
                $this->store->forget($request->session());
            }
        }

        $feeTypes = [];

        foreach ($importer->feeTypes($this->tenantId()) as $type) {
            $feeTypes[] = ['value' => $type['code'], 'label' => $type['name']];
        }

        return Inertia::render('finance/payment-import', [
            'organizations' => $organizations,
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'code' => $organization->code],
            'pending' => $pendingProps,
            'preview' => $preview,
            'mutation' => $mutation,
            'aliases' => $aliases->forOrganization($this->tenantId(), $organization->id),
            'feeTypes' => $feeTypes,
            'defaultFeeType' => MutationImporter::DEFAULT_FEE_TYPE,
            'history' => $history->recent($this->tenantId(), $organization->id),
            'columns' => PaymentImportColumns::all(),
            'limits' => ['rows' => PaymentImportReader::MAX_ROWS, 'mutation_rows' => MutationFileReader::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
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

    public function save(Request $request, PaymentImportReader $reader, PaymentImporter $importer, MutationFileReader $mutationReader, MutationImporter $mutations): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor. Unggah file terlebih dahulu.']);
        }

        $organization = $this->organization($pending['organization_id']);
        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        if ($pending['kind'] === PendingPaymentImport::KIND_MUTATION) {
            try {
                $saved = $mutations->save(
                    $this->tenantId(),
                    $organization->id,
                    $mutationReader->read($pending['path']),
                    $pending['fee_type'] ?? MutationImporter::DEFAULT_FEE_TYPE,
                    $this->store->decisions($request->session()),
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
            $counts = $saved['result']['counts'];
            $count = $counts[MutationImporter::STATUS_READY] + $counts[MutationImporter::STATUS_WARNING];
            Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} pembayaran ({$this->rupiah($saved['result']['total'])}) dari {$saved['result']['source_label']} berhasil diimpor untuk {$organization->name}."]);

            return redirect()->route('finance.payment-import.index', ['lembaga' => $organization->id]);
        }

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

    /**
     * Unggah file mutasi Bank BJB / buku besar Sitrendi (FN-8b-1). Sumber dikenali dari isi file.
     */
    public function uploadMutation(Request $request, MutationFileReader $reader, PaymentImporter $importer): RedirectResponse
    {
        $organization = $this->organization($request->input('organization_id'));
        $feeTypes = $importer->feeTypes($this->tenantId());

        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:xlsx'],
            'fee_type' => ['required', 'string', 'max:30'],
        ], [
            'file.required' => 'Pilih file mutasi .xlsx.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
            'file.extensions' => 'File mutasi harus berformat .xlsx (unduh dari BJB / Sitrendi sebagai Excel).',
            'file.uploaded' => 'File gagal diunggah. Coba lagi; ukuran maksimal 2 MB.',
            'fee_type.required' => 'Pilih jenis biaya tujuan.',
        ]);

        $feeType = mb_strtoupper((string) $request->input('fee_type'));

        if (! isset($feeTypes[$feeType])) {
            throw ValidationException::withMessages(['fee_type' => 'Jenis biaya tidak ditemukan.']);
        }

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Pilih satu file mutasi .xlsx.']);
        }

        try {
            $read = $reader->read($file->getRealPath() ?: $file->getPathname());
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        if ($read->rows === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada uang masuk yang bisa diimpor di file ini (hanya uang keluar / penarikan, atau rentang tanggalnya kosong).']);
        }

        $this->store->put($request->session(), $file, $this->tenantId(), $organization->id, PendingPaymentImport::KIND_MUTATION, $feeTypes[$feeType]['code']);

        return redirect()->route('finance.payment-import.index', ['lembaga' => $organization->id]);
    }

    /**
     * Pilihan bendahara untuk satu baris mutasi: siswa (opsional diingat), bukan pembayaran siswa, lewati, atau kembali
     * otomatis.
     */
    public function decide(Request $request, MutationFileReader $reader, EnrolledStudents $students): RedirectResponse
    {
        [$pending, $organization, $keys] = $this->pendingMutation($request, $reader);

        $data = $request->validate([
            'key' => ['required', 'string', 'max:80'],
            'action' => ['required', 'in:SISWA,BUKAN,LEWATI,OTOMATIS'],
            'enrollment_id' => ['nullable', 'required_if:action,SISWA', 'uuid'],
            'remember' => ['nullable', 'in:'.implode(',', array_keys(PaymentSourceAliases::LABELS))],
        ], [
            'enrollment_id.required_if' => 'Pilih siswanya.',
            'enrollment_id.uuid' => 'Pilih siswanya.',
        ]);

        $key = (string) $request->string('key');

        if (! isset($keys[$key])) {
            throw ValidationException::withMessages(['key' => 'Baris tidak ditemukan di file. Muat ulang halaman.']);
        }

        // Dibersihkan dengan aturan yang sama dengan isi session.
        $decision = $data['action'] === 'OTOMATIS'
            ? null
            : (MutationImporter::sanitizeDecisions([$key => [
                'action' => $data['action'],
                'enrollment_id' => $request->input('enrollment_id'),
                'remember' => $request->input('remember'),
            ]])[$key] ?? null);

        if ($data['action'] !== 'OTOMATIS' && $decision === null) {
            throw ValidationException::withMessages(['action' => 'Pilihan tidak valid.']);
        }

        if ($decision !== null && $decision['action'] === MutationImporter::ACTION_STUDENT) {
            $enrollmentId = $decision['enrollment_id'] ?? '';
            $student = $students->describe($this->tenantId(), [$enrollmentId])[$enrollmentId] ?? null;

            if ($student === null || $student['organization_id'] !== $organization->id) {
                throw ValidationException::withMessages(['enrollment_id' => 'Siswa tidak ditemukan di lembaga ini.']);
            }
        }

        $this->store->decide($request->session(), [$key => $decision]);

        return redirect()->route('finance.payment-import.index', ['lembaga' => $pending['organization_id']]);
    }

    /**
     * Tandai sekaligus semua baris yang masih perlu dipilih sebagai Lewati / Bukan pembayaran siswa.
     */
    public function decideBulk(Request $request, MutationFileReader $reader, MutationImporter $mutations): RedirectResponse
    {
        [$pending, $organization] = $this->pendingMutation($request, $reader);
        $data = $request->validate(['action' => ['required', 'in:BUKAN,LEWATI']]);
        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        $preview = $mutations->preview(
            $this->tenantId(),
            $organization->id,
            $reader->read($pending['path']),
            $pending['fee_type'] ?? MutationImporter::DEFAULT_FEE_TYPE,
            $this->store->decisions($request->session()),
        );
        $changes = [];

        foreach ($preview['rows'] as $row) {
            if ($row['status'] === MutationImporter::STATUS_CHOOSE) {
                $changes[$row['key']] = ['action' => $data['action'] === 'BUKAN' ? MutationImporter::ACTION_NOT_STUDENT : MutationImporter::ACTION_SKIP];
            }
        }

        $this->store->decide($request->session(), $changes);

        return redirect()->route('finance.payment-import.index', ['lembaga' => $pending['organization_id']]);
    }

    public function removeAlias(Request $request, PaymentSourceAliases $aliases, string $alias): RedirectResponse
    {
        $organization = $this->organization($request->input('organization_id'));

        try {
            $aliases->remove($this->tenantId(), $organization->id, $alias);
        } catch (FinanceException $exception) {
            throw ValidationException::withMessages(['alias' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pemetaan dihapus. Baris berikutnya dengan kunci itu perlu dipilih ulang.']);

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
     * File mutasi yang sedang diunggah sesi ini, lembaganya, dan kunci barisnya.
     *
     * @return array{0: array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string, kind: string, fee_type: string|null}, 1: Organization, 2: array<string, true>}
     */
    private function pendingMutation(Request $request, MutationFileReader $reader): array
    {
        $pending = $this->store->current($request->session(), $this->tenantId());

        if ($pending === null || $pending['kind'] !== PendingPaymentImport::KIND_MUTATION) {
            throw ValidationException::withMessages(['save' => 'Belum ada file mutasi. Unggah file terlebih dahulu.']);
        }

        $organization = $this->organization($pending['organization_id']);

        try {
            $file = $reader->read($pending['path']);
        } catch (ImportFileException $exception) {
            $this->store->forget($request->session());

            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        $keys = [];

        foreach ($file->rows as $row) {
            $keys[$row->key] = true;
        }

        return [$pending, $organization, $keys];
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
        // Impor bisa bertanggal mundur, jadi bukan untuk role Kasir (PRD-017 §6).
        $this->authorizeAt($organization->id, FinanceAccess::CASH_MANAGE);

        return $organization;
    }

    private function rupiah(int $amount): string
    {
        return Rupiah::format($amount);
    }
}
