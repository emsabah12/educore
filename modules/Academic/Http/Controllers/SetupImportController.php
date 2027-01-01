<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ClassDirectory;
use Modules\Academic\Application\Import\ImportSaveException;
use Modules\Academic\Application\Import\Setup\ClassImport;
use Modules\Academic\Application\Import\Setup\ClassSubjectImport;
use Modules\Academic\Application\Import\Setup\PendingSetupImport;
use Modules\Academic\Application\Import\Setup\ScheduleImport;
use Modules\Academic\Application\Import\Setup\SetupImportContext;
use Modules\Academic\Application\Import\Setup\SetupImportKind;
use Modules\Academic\Application\Import\Setup\SetupImportRunner;
use Modules\Academic\Application\Import\Setup\SetupImportTemplate;
use Modules\Academic\Application\Import\Setup\SubjectImport;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor data awal akademik dari Excel/CSV (PRD-002 §26, AC-13): template, unggah, pratinjau, simpan, batal.
 * Pola sama dengan impor siswa (AC-1e): satu file = satu lembaga, dipilih saat unggah; pratinjau tidak
 * menyimpan apa pun; simpan semua baris baru sekaligus atau tidak sama sekali.
 *
 * Siapa: pemegang `academic.classes.manage` (Operator Akademik di lembaganya, Admin Yayasan); lembaga di
 * luar cakupan 404, tanpa izin 403.
 */
final class SetupImportController
{
    /** Kunci jenis impor di alamat (route `jenis`). */
    public const KINDS = ['kelas', 'mapel', 'mapel-kelas', 'jadwal'];

    public const MAX_KILOBYTES = 2048;

    private const SAVE_TIME_LIMIT_SECONDS = 300;

    /** @var array<string, SetupImportKind> */
    private array $kinds;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
        private readonly PendingSetupImport $store,
        private readonly ClassDirectory $directory,
        ClassImport $classes,
        SubjectImport $subjects,
        ClassSubjectImport $classSubjects,
        ScheduleImport $schedule,
    ) {
        $this->kinds = [];

        foreach ([$classes, $subjects, $classSubjects, $schedule] as $kind) {
            $this->kinds[$kind->key()] = $kind;
        }
    }

    public function show(Request $request, SetupImportRunner $runner, string $jenis): Response
    {
        $kind = $this->kind($jenis);
        $pending = $this->store->current($request->session(), $kind->key(), $this->tenantId());
        $pendingProps = null;
        $default = $kind->columns();
        $variants = [];
        $preview = null;

        if ($pending !== null) {
            $organization = Organization::query()->find($pending['organization_id']);

            // Lembaga dinonaktifkan atau izin dicabut sejak diunggah: file dibuang.
            if (! $organization instanceof Organization || ! $organization->isActive() || ! $this->authorization->allows(AcademicAccess::CLASSES_MANAGE, $organization->id)) {
                $this->store->forget($request->session(), $kind->key());
            } else {
                try {
                    // Selalu diperiksa ulang: data bisa berubah sejak diunggah.
                    $context = $this->context($kind, $organization);
                    $preview = $runner->run($kind, $context, $pending['path'], $pending['extension'], false)->toArray();
                    $pendingProps = [
                        'name' => $pending['name'],
                        'organization' => ['value' => $organization->id, 'label' => $organization->name],
                        'year' => $context->year?->name,
                        'back' => $kind->backUrl($context),
                    ];
                } catch (ImportFileException) {
                    $this->store->forget($request->session(), $kind->key());
                }
            }
        }

        // Lembaga yang kolomnya berbeda (jadwal metode slot, AC-14d): daftar kolom mengikuti pilihan lembaga.
        foreach ($this->organizations() as $option) {
            $columns = $kind->columns(new SetupImportContext($this->tenantId(), $option, null));

            if ($columns !== $default) {
                $variants[$option->id] = $columns;
            }
        }

        return Inertia::render('academic/setup-import', [
            'kind' => ['key' => $kind->key(), 'title' => $kind->title(), 'noun' => $kind->noun(), 'sheet' => $kind->sheetName(), 'needsYear' => $kind->needsYear()],
            'pending' => $pendingProps,
            'preview' => $preview,
            'organizations' => $this->organizationOptions(),
            'columns' => $default,
            'columnVariants' => (object) $variants,
            'limits' => ['rows' => SetupImportRunner::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
        ]);
    }

    public function template(Request $request, SetupImportTemplate $template, string $jenis): BinaryFileResponse
    {
        $kind = $this->kind($jenis);
        $context = $this->context($kind, $this->targetOrganization($request->query('lembaga')));
        $path = tempnam(sys_get_temp_dir(), 'educore-template-');

        if ($path === false) {
            abort(500, 'Template tidak bisa dibuat.');
        }

        $template->write($kind, $context, $path);

        return response()
            ->download($path, SetupImportTemplate::fileName($kind, $context), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function upload(Request $request, SetupImportRunner $runner, string $jenis): RedirectResponse
    {
        $kind = $this->kind($jenis);

        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:xlsx,csv'],
        ], [
            'organization_id.required' => 'Pilih lembaga tujuan.',
            'file.required' => 'Pilih file .xlsx atau .csv.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
            'file.extensions' => 'File harus berformat .xlsx atau .csv.',
            'file.uploaded' => 'File gagal diunggah. Coba lagi; ukuran maksimal 2 MB.',
        ], ['file' => 'file', 'organization_id' => 'lembaga']);

        $context = $this->context($kind, $this->targetOrganization($request->input('organization_id')));
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Pilih satu file .xlsx atau .csv.']);
        }

        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        // File yang tidak bisa dibaca sama sekali langsung ditolak dan tidak disimpan.
        try {
            $runner->run($kind, $context, $file->getRealPath() ?: $file->getPathname(), $extension, false);
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $this->store->put($request->session(), $kind->key(), $file, $this->tenantId(), $context->organization->id);

        return redirect()->route('academic.setup-import.show', ['jenis' => $kind->key()]);
    }

    public function save(Request $request, SetupImportRunner $runner, string $jenis): RedirectResponse
    {
        $kind = $this->kind($jenis);
        $pending = $this->store->current($request->session(), $kind->key(), $this->tenantId());

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor. Unggah file terlebih dahulu.']);
        }

        // Lembaga diperiksa ulang: izin bisa dicabut sejak diunggah.
        $context = $this->context($kind, $this->targetOrganization($pending['organization_id']));
        ExecutionTime::atLeast(self::SAVE_TIME_LIMIT_SECONDS);

        try {
            $result = $runner->run($kind, $context, $pending['path'], $pending['extension'], true);
        } catch (ImportFileException|ImportSaveException $exception) {
            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        $this->store->forget($request->session(), $kind->key());

        $message = "{$result->count('SIAP')} {$kind->noun()} berhasil diimpor ke {$context->organization->name}.";

        if ($result->count('LEWATI') > 0) {
            $message .= " {$result->count('LEWATI')} baris dilewati karena sudah ada.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($kind->backUrl($context));
    }

    public function cancel(Request $request, string $jenis): RedirectResponse
    {
        $kind = $this->kind($jenis);
        $this->store->forget($request->session(), $kind->key());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impor dibatalkan. File sudah dihapus.']);

        return redirect()->route('academic.setup-import.show', ['jenis' => $kind->key()]);
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    private function kind(string $key): SetupImportKind
    {
        if (! $this->authorization->allows(AcademicAccess::CLASSES_MANAGE)) {
            abort(403);
        }

        return $this->kinds[$key] ?? abort(404);
    }

    private function context(SetupImportKind $kind, Organization $organization): SetupImportContext
    {
        $year = null;

        if ($kind->needsYear()) {
            foreach ($this->directory->yearOptions($this->tenantId(), $organization->id) as $option) {
                if ($option['current']) {
                    $year = AcademicYear::query()->withoutGlobalScope('tenant')->find($option['value']);
                }
            }

            if (! $year instanceof AcademicYear) {
                throw ValidationException::withMessages(['organization_id' => "Kalender {$organization->name} belum punya tahun ajaran berjalan. Minta Admin Yayasan menambahkannya di Pengaturan akademik."]);
            }
        }

        return new SetupImportContext($this->tenantId(), $organization, $year);
    }

    /**
     * Lembaga tujuan: lembaga aktif di cakupan izin kelola kelas (luar cakupan 404, tanpa izin 403).
     */
    private function targetOrganization(mixed $organizationId): Organization
    {
        $organization = is_string($organizationId) && Str::isUuid($organizationId)
            ? Organization::query()->find($organizationId)
            : null;

        if (! $organization instanceof Organization) {
            abort(404);
        }

        Gate::authorize(AcademicAccess::CLASSES_MANAGE, $organization);

        if ($organization->type !== OrganizationType::Lembaga || ! $organization->isActive()) {
            throw ValidationException::withMessages(['organization_id' => 'Pilih lembaga yang aktif (bukan unit atau biro).']);
        }

        return $organization;
    }

    /**
     * Lembaga aktif yang kelasnya boleh dikelola, urut nama.
     *
     * @return Collection<int, Organization>
     */
    private function organizations(): Collection
    {
        return Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(AcademicAccess::CLASSES_MANAGE))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $options = [];

        foreach ($this->organizations() as $organization) {
            $options[] = ['value' => (string) $organization->id, 'label' => (string) $organization->name];
        }

        return $options;
    }

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
    }
}
