<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Laundry\Application\Import\ParticipantImportColumns;
use Modules\Laundry\Application\Import\ParticipantImporter;
use Modules\Laundry\Application\Import\ParticipantImportReader;
use Modules\Laundry\Application\Import\ParticipantImportTemplate;
use Modules\Laundry\Application\Import\PendingParticipantImport;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor peserta laundry (PRD-014 §5 butir 5): template, unggah, pratinjau, simpan semua atau tidak, batal. Butuh
 * `laundry.participants.manage` di lembaganya.
 */
final class ParticipantImportController
{
    use WorksWithLaundry;

    private const MAX_KILOBYTES = 2048;

    private const TIME_LIMIT_SECONDS = 300;

    public function __construct(
        private readonly PendingParticipantImport $store,
        private readonly ParticipantImportReader $reader,
        private readonly ParticipantImporter $importer,
    ) {}

    public function index(Request $request, string $organization): Response
    {
        $target = $this->organization($organization);
        $pending = $this->store->current($request->session(), $this->tenantId(), $target->id);
        $preview = null;

        if ($pending !== null) {
            try {
                ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);
                // Selalu diperiksa ulang: peserta dan mitra bisa berubah sejak file diunggah.
                $preview = $this->importer->run($this->tenantId(), $target->id, $this->reader->read($pending['path'], $pending['extension']), $this->actorId(), false);
            } catch (ImportFileException) {
                $this->store->forget($request->session());
                $pending = null;
            }
        }

        return Inertia::render('laundry/import', [
            'organization' => ['id' => $target->id, 'name' => $target->name],
            'pending' => $pending === null ? null : ['name' => $pending['name']],
            'preview' => $preview,
            'columns' => ParticipantImportColumns::all(),
            'limits' => ['rows' => ParticipantImportReader::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
        ]);
    }

    public function template(string $organization, ParticipantImportTemplate $template): BinaryFileResponse
    {
        $target = $this->organization($organization);
        $path = tempnam(sys_get_temp_dir(), 'educore-template-');

        if ($path === false) {
            abort(500, 'Template tidak bisa dibuat.');
        }

        $template->write($this->tenantId(), $target->id, $target->name, $path);

        return response()
            ->download($path, 'template-impor-peserta-laundry-'.mb_strtolower($target->code).'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function upload(Request $request, string $organization): RedirectResponse
    {
        $target = $this->organization($organization);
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

        // File yang tidak bisa dibaca sama sekali langsung ditolak dan tidak disimpan.
        try {
            $this->reader->read($file->getRealPath() ?: $file->getPathname(), strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv');
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $this->store->put($request->session(), $file, $this->tenantId(), $target->id);

        return to_route('laundry.import.index', ['organization' => $target->id]);
    }

    public function save(Request $request, string $organization): RedirectResponse
    {
        $target = $this->organization($organization);
        $pending = $this->store->current($request->session(), $this->tenantId(), $target->id);

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor untuk lembaga ini. Unggah file terlebih dahulu.']);
        }

        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        try {
            $result = $this->importer->run($this->tenantId(), $target->id, $this->reader->read($pending['path'], $pending['extension']), $this->actorId(), true);
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        if ($result['errors'] > 0) {
            throw ValidationException::withMessages(['save' => "Tidak ada yang disimpan: {$result['errors']} baris salah. Perbaiki file lalu unggah ulang."]);
        }

        $this->store->forget($request->session());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$result['ready']} peserta berhasil diimpor."]);

        return to_route('laundry.participants.index', ['lembaga' => $target->id]);
    }

    public function cancel(Request $request, string $organization): RedirectResponse
    {
        $target = $this->organization($organization);
        $this->store->forget($request->session());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impor dibatalkan. File sudah dihapus.']);

        return to_route('laundry.import.index', ['organization' => $target->id]);
    }

    private function organization(string $id): Organization
    {
        $this->authorizeManageAt($id);

        return Organization::query()->find($id) ?? abort(404);
    }
}
