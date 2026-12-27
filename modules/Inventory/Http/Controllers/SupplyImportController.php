<?php

namespace Modules\Inventory\Http\Controllers;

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
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\ExecutionTime;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Import\PendingSupplyImport;
use Modules\Inventory\Application\Import\SupplyImportColumns;
use Modules\Inventory\Application\Import\SupplyImporter;
use Modules\Inventory\Application\Import\SupplyImportReader;
use Modules\Inventory\Application\Import\SupplyImportTemplate;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor stok awal barang habis pakai dari Excel/CSV (PRD-013 §20, OD-IV-69 s.d. OD-IV-72): pilih lembaga pemilik →
 * template → unggah + tanggal stok awal → pratinjau → simpan (semua atau tidak) / batal. Pola impor lokasi (§19).
 * Butuh `inventory.items.manage` di lembaga pemilik: lembaga di luar cakupan → 404, tanpa izin kelola di mana pun → 403.
 */
final class SupplyImportController
{
    use HandlesInventoryActions;

    public const MAX_KILOBYTES = 2048;

    /** Seribu baris stok diperiksa & disimpan; lebih lama dari batas bawaan PHP. */
    private const TIME_LIMIT_SECONDS = 300;

    public function __construct(
        private readonly PendingSupplyImport $store,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request, LocationDirectory $directory, SupplyImportReader $reader, SupplyImporter $importer): Response
    {
        $owners = $directory->ownerOptions($this->tenantId(), $this->authorization->visibleNodeIds(InventoryAccess::MANAGE));

        if ($owners === []) {
            abort(403);
        }

        $pending = $this->store->current($request->session(), $this->tenantId());
        $requested = $request->query('lembaga');

        // Lembaga di luar cakupan kelola → 404 (§20.6 IV16-10), bukan diam-diam diganti lembaga lain.
        if (is_string($requested) && $requested !== '' && ! in_array($requested, array_column($owners, 'value'), true)) {
            abort(404);
        }

        $ownerId = is_string($requested) && in_array($requested, array_column($owners, 'value'), true)
            ? $requested
            : ($pending['organization_id'] ?? $directory->firstOwnerWithLocations($this->tenantId(), array_column($owners, 'value')) ?? $owners[0]['value']);
        $owner = $this->owner($ownerId);
        $pendingProps = null;
        $preview = null;

        // File milik lembaga lain di session tidak ditampilkan di sini (tetap tersimpan sampai diganti/kedaluwarsa).
        if ($pending !== null && $pending['organization_id'] === $owner->id) {
            try {
                ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);
                // Selalu diperiksa ulang: katalog, gudang, dan stok bisa berubah sejak diunggah.
                $preview = $importer->preview($this->tenantId(), $owner, $reader->read($pending['path'], $pending['extension']));
                $pendingProps = ['name' => $pending['name'], 'date' => $pending['date']];
            } catch (ImportFileException) {
                $this->store->forget($request->session());
            }
        }

        return Inertia::render('inventory/supply-import', [
            'owners' => $owners,
            'owner' => ['id' => $owner->id, 'name' => $owner->name, 'code' => $owner->code],
            'pending' => $pendingProps,
            'preview' => $preview,
            'columns' => SupplyImportColumns::all(),
            'limits' => ['rows' => SupplyImportReader::MAX_ROWS, 'kilobytes' => self::MAX_KILOBYTES],
            'dates' => ['today' => BusinessClock::todayString(), 'earliest' => SupplyImporter::EARLIEST_DATE],
        ]);
    }

    public function template(Request $request, SupplyImportTemplate $template): BinaryFileResponse
    {
        $owner = $this->owner($request->query('lembaga'));
        $path = tempnam(sys_get_temp_dir(), 'educore-template-');

        if ($path === false) {
            abort(500, 'Template tidak bisa dibuat.');
        }

        $template->write($this->tenantId(), $owner, $path);

        return response()
            ->download($path, SupplyImportTemplate::fileName($owner), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function upload(Request $request, SupplyImportReader $reader): RedirectResponse
    {
        $owner = $this->owner($request->input('organization_id'));

        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:xlsx,csv'],
        ], [
            'file.required' => 'Pilih file .xlsx atau .csv.',
            'file.max' => 'Ukuran file maksimal 2 MB.',
            'file.extensions' => 'File harus berformat .xlsx atau .csv.',
            'file.uploaded' => 'File gagal diunggah. Coba lagi; ukuran maksimal 2 MB.',
        ]);

        $date = is_string($request->input('received_on')) ? trim($request->input('received_on')) : '';
        $dateError = SupplyImporter::dateError($date, BusinessClock::todayString());

        if ($dateError !== null) {
            throw ValidationException::withMessages(['received_on' => $dateError]);
        }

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

        $this->store->put($request->session(), $file, $this->tenantId(), $owner->id, $date);

        return redirect()->route('inventory.supply-import.index', ['lembaga' => $owner->id]);
    }

    public function save(Request $request, SupplyImportReader $reader, SupplyImporter $importer): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());

        if ($pending === null) {
            throw ValidationException::withMessages(['save' => 'Belum ada file impor. Unggah file terlebih dahulu.']);
        }

        $owner = $this->owner($pending['organization_id']);
        ExecutionTime::atLeast(self::TIME_LIMIT_SECONDS);

        // Tanggal stok awal diperiksa ulang saat simpan (OD-IV-72).
        $dateError = SupplyImporter::dateError($pending['date'], BusinessClock::todayString());

        if ($dateError !== null) {
            throw ValidationException::withMessages(['save' => $dateError]);
        }

        try {
            $result = $importer->save($this->tenantId(), $owner, $reader->read($pending['path'], $pending['extension']), $pending['date'], $this->actorId());
        } catch (ImportFileException $exception) {
            throw ValidationException::withMessages(['save' => $exception->getMessage()]);
        }

        if ($result['errors'] > 0 || $result['rows'] === []) {
            throw ValidationException::withMessages(['save' => "Tidak ada yang disimpan: {$result['errors']} baris salah. Perbaiki file lalu unggah ulang."]);
        }

        $this->store->forget($request->session());
        $warehouses = count($result['warehouses']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Stok awal {$owner->name} tersimpan: ".count($result['rows'])." baris di {$warehouses} gudang ({$warehouses} penerimaan Inventarisasi awal), {$result['new_supplies']} barang baru di katalog."]);

        return redirect()->route('inventory.stock.index', ['lembaga' => $owner->id]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $pending = $this->store->current($request->session(), $this->tenantId());
        $this->store->forget($request->session());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impor dibatalkan. File sudah dihapus.']);

        return redirect()->route('inventory.supply-import.index', $pending === null ? [] : ['lembaga' => $pending['organization_id']]);
    }

    /** Lembaga pemilik aktif tempat pengguna berizin kelola; selain itu 404 (pola cakupan PRD-000 §7.1). */
    private function owner(mixed $id): Organization
    {
        $owner = is_string($id) && Str::isUuid($id) ? Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->tenantId())
            ->whereKey($id)
            ->where('status', OrganizationStatus::Active->value)
            ->first() : null;

        if (! $owner instanceof Organization || ! $this->authorization->allows(InventoryAccess::MANAGE, $owner->id)) {
            abort(404);
        }

        return $owner;
    }
}
