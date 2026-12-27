<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Asset\ManageAssets;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Damage\DamageDirectory;
use Modules\Inventory\Application\Depreciation\AssetBookValues;
use Modules\Inventory\Application\Depreciation\DepreciationSettings;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Application\Loan\LoanDirectory;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Application\Maintenance\MaintenanceDirectory;
use Modules\Inventory\Application\OwnershipTransfer\ManageOwnershipTransfers;
use Modules\Inventory\Application\OwnershipTransfer\OwnershipTransferDirectory;
use Modules\Inventory\Application\Report\AssetListExport;
use Modules\Inventory\Application\Transfer\MoveAssets;
use Modules\Inventory\Application\Writeoff\WriteoffDirectory;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sarpras → Aset (PRD-013 §6.4): daftar, detail, ubah, koreksi kondisi. Lihat: `inventory.items.view` di lembaga
 * pemilik atau PIC ruangan (AssetDirectory); ubah: `inventory.items.manage` di lembaga pemilik.
 */
final class AssetController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $directory,
        private readonly LocationDirectory $locations,
        private readonly OrganizationTree $tree,
    ) {}

    public function index(Request $request, OwnershipTransferDirectory $ownershipDirectory): Response
    {
        $this->assertCanBrowse();

        $filters = $this->filters($request);
        $result = $this->directory->list($filters, (int) $request->query('page', '1'));
        $manageable = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        return Inertia::render('inventory/assets/index', [
            'filters' => $filters,
            'assets' => $result['rows'],
            'page' => $result['page'],
            'summary' => $result['summary'],
            'options' => [
                'categories' => $this->categoryOptions(),
                'locations' => $this->directory->locationOptions(),
                'organizations' => $this->organizationOptions(),
                'conditions' => AssetCondition::options(),
                'sources' => array_map(fn (AcquisitionSource $case): array => ['value' => $case->value, 'label' => $case->label()], AcquisitionSource::cases()),
            ],
            'canReceive' => $manageable !== [],
            // IV-9a: unduh daftar aset hanya bagi pemegang izin lihat (bukan PIC ruangan saja).
            'canExport' => $this->authorization->allows(InventoryAccess::VIEW),
            // Form cetak label ke tab baru (IV-2b) adalah form biasa, jadi butuh token CSRF.
            'csrfToken' => csrf_token(),
            // Pop-up Pindahkan (IV-3): layar menyaring ruangan yang bisa menampung semua barang terpilih.
            'move' => $manageable === [] ? null : [
                'rooms' => $this->locations->roomOptions($this->tenantId()),
                'ancestors' => $this->ancestorsOf(array_values(array_unique(array_column($result['rows'], 'organization_id')))),
                'max' => MoveAssets::MAX_ASSETS,
                'today' => BusinessClock::todayString(),
            ],
            // IV-12a: Pindah kepemilikan (n) dari centangan — utuh, satu lembaga asal.
            'ownership' => $manageable === [] ? null : [
                'organizations' => $ownershipDirectory->organizationOptions($this->tenantId(), []),
                'max' => ManageOwnershipTransfers::MAX_ITEMS,
            ],
        ]);
    }

    public function show(string $asset, AssetHistory $history, LoanDirectory $loans, DamageDirectory $damage, MaintenanceDirectory $maintenance, WriteoffDirectory $writeoffs, OwnershipTransferDirectory $ownership, AssetBookValues $bookValues): Response
    {
        $target = $this->visibleAsset($asset);
        $row = $this->directory->rows([$target])[0];
        $receipt = $target->receipt_id === null ? null : DB::table('inv_receipts')->where('id', $target->receipt_id)->first(['id', 'document_number', 'received_on', 'supplier']);

        return Inertia::render('inventory/assets/show', [
            'asset' => $row + [
                'category_id' => $target->category_id,
                'specification' => $target->specification,
                // IV-17a §21.2.
                'size' => $target->size,
                'material' => $target->material,
                'fund_source_id' => $target->fund_source_id,
                'fund_source' => $target->fund_source_id === null ? null : (string) DB::table('inv_fund_sources')->where('id', $target->fund_source_id)->value('name'),
                'acquisition_source' => $target->acquisition_source->value,
                'acquired_on' => $target->acquired_on->toDateString(),
                'document_number' => $target->document_number,
                'tracking_label' => $target->tracking->label(),
                'receipt' => $receipt === null ? null : [
                    'id' => (string) $receipt->id,
                    'document_number' => $receipt->document_number === null ? null : (string) $receipt->document_number,
                    'received_on' => (string) $receipt->received_on,
                    'supplier' => $receipt->supplier === null ? null : (string) $receipt->supplier,
                ],
            ],
            // IV-14a §18.7: nilai buku & pengaturan penyusutan (tidak untuk PIC tanpa izin lihat).
            'bookValue' => ($canViewValue = $this->authorization->allows(InventoryAccess::VIEW, $target->organization_id))
                ? $bookValues->forAsset($target, Category::query()->find($target->category_id), withHistory: true)
                : null,
            'depreciationSettings' => $canViewValue ? [
                'method' => $target->depreciation_method,
                'life_years' => $target->useful_life_months === null ? null : intdiv($target->useful_life_months, 12),
                'residual_value' => $target->residual_value,
                'methods' => DepreciationMethod::options(),
            ] : null,
            'canSetDepreciation' => in_array($target->status, AssetBookValues::OWNED, true) && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            // IV-6b: biaya perawatan di riwayat hanya untuk pemegang izin lihat (bukan PIC saja, §10.4).
            'history' => $this->authorization->allows(InventoryAccess::VIEW, $target->organization_id)
                ? $history->forAsset($target->tenant_id, $target->id)
                : array_map(function (array $event): array {
                    unset($event['details']['biaya']);

                    return $event;
                }, $history->forAsset($target->tenant_id, $target->id)),
            'maintenances' => $maintenance->runningForAsset($target->tenant_id, $target->id),
            // IV-7a: pengajuan penghapusan terbuka & boleh mengajukan (petugas, masih ada jumlah bebas).
            'writeoffs' => $writeoffs->openForAsset($target->id),
            'canSubmitWriteoff' => $target->status === AssetStatus::Active
                && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id)
                && $target->freeGood() + $target->freeMinor() + $target->freeMajor() > 0,
            'canStartMaintenance' => $target->status === AssetStatus::Active
                && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id)
                && ($target->tracking === AssetTracking::Unit || $target->freeGood() + $target->freeMinor() + $target->freeMajor() > 0),
            // IV-5: pinjaman berjalan & tombol Pinjamkan (izin kelola, masih ada jumlah Baik yang tersedia).
            'loans' => $loans->activeForAsset($target->id),
            'canLend' => $target->availableToLend() > 0 && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            // IV-5b: PIC ruangan barang ini boleh mengajukan pinjam (OD-IV-26).
            'canRequestLoan' => $target->availableToLend() > 0 && in_array($target->location_id, $this->directory->picRoomIds(), true),
            // IV-6a: siapa pun yang boleh melihat aset boleh melaporkan kerusakannya (§10.4); laporan yang masih menunggu.
            'canReportDamage' => $target->status === AssetStatus::Active
                && ($target->tracking === AssetTracking::Unit ? $target->qty_major === 0 : $target->freeGood() > 0),
            'damageReports' => $damage->pendingForAsset($target->tenant_id, $target->id),
            // IV-12a: pengajuan pindah kepemilikan terbuka & boleh mengajukan (petugas lembaga pemilik, ada jumlah bebas).
            'ownershipTransfers' => $ownership->openForAsset($target->id),
            'canTransferOwnership' => $canTransfer = $target->status === AssetStatus::Active
                && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id)
                && $target->freeGood() + $target->freeMinor() + $target->freeMajor() > 0,
            'transferFree' => ['good' => max(0, $target->freeGood()), 'minor' => max(0, $target->freeMinor()), 'major' => max(0, $target->freeMajor())],
            'transferOrganizations' => $canTransfer ? $ownership->organizationOptions($target->tenant_id, [$target->organization_id]) : [],
            'canManage' => $canManage = $target->status === AssetStatus::Active && $this->authorization->allows(InventoryAccess::MANAGE, $target->organization_id),
            // Form cetak label ke tab baru (IV-2b) adalah form biasa, jadi butuh token CSRF.
            'csrfToken' => csrf_token(),
            // Pop-up Pindahkan (IV-3): ruangan yang bisa menampung barang lembaga ini, selain ruangan sekarang.
            'moveRooms' => $canManage ? $this->moveRooms($target) : [],
            'today' => BusinessClock::todayString(),
            'options' => [
                'categories' => $this->categoryOptions(),
                'conditions' => AssetCondition::options(),
                'sources' => array_map(fn (AcquisitionSource $case): array => ['value' => $case->value, 'label' => $case->label()], AcquisitionSource::cases()),
                'fundSources' => app(ManageFundSources::class)->options($target->tenant_id, $target->fund_source_id),
            ],
        ]);
    }

    public function update(Request $request, string $asset, ManageAssets $assets): RedirectResponse
    {
        $target = $this->managedAsset($asset);
        $request->validateWithBag('edit', [
            'name' => ['required', 'string', 'max:150'],
            'brand_model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'specification' => ['nullable', 'string', 'max:1000'],
            'size' => ['nullable', 'string', 'max:50'],
            'material' => ['nullable', 'string', 'max:50'],
            'fund_source_id' => ['nullable', 'uuid'],
            'category_id' => ['required', 'uuid'],
            'acquisition_source' => ['required', 'string'],
            'unit_value' => ['nullable', 'string', 'max:20'],
        ], ['name.required' => 'Nama barang wajib diisi.', 'category_id.required' => 'Pilih kategori.']);

        $this->attempt(fn (): Asset => $assets->update($target, $request->only([
            'name', 'brand_model', 'serial_number', 'specification', 'size', 'material', 'fund_source_id', 'category_id', 'acquisition_source', 'unit_value',
        ]), $this->actorId()), 'edit');

        return $this->done('Data aset disimpan.');
    }

    public function correctCondition(Request $request, string $asset, ManageAssets $assets): RedirectResponse
    {
        $target = $this->managedAsset($asset);
        $request->validateWithBag('condition', ['reason' => ['required', 'string', 'max:300']], ['reason.required' => 'Tulis alasan koreksi.']);

        $this->attempt(fn (): Asset => $assets->correctCondition(
            $target,
            self::optional($request->input('condition')),
            $request->input('qty_minor'),
            $request->input('qty_major'),
            $request->string('reason')->value(),
            $this->actorId(),
        ), 'condition');

        return $this->done('Kondisi dikoreksi.');
    }

    /** Pengaturan penyusutan per aset (IV-14a §18.2): kosong = ikut kategori. */
    public function depreciation(Request $request, string $asset, DepreciationSettings $settings): RedirectResponse
    {
        $target = $this->visibleAsset($asset);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $this->attempt(fn () => $settings->setAsset($target, $request->only(['method', 'life_years', 'residual_value'])), 'depreciation');

        return $this->done('Pengaturan penyusutan aset disimpan.');
    }

    /** Daftar aset terbuka bagi pemegang izin lihat di lembaga mana pun atau PIC ruangan. */
    /**
     * Unduh daftar aset lengkap sesuai saringan halaman Aset (PRD-013 §13.4, OD-IV-43). Hanya pemegang izin lihat
     * (OD-IV-44); PIC ruangan tanpa izin lihat tidak mendapat unduhan.
     */
    public function export(Request $request, AssetListExport $export, AuditLogger $audit): BinaryFileResponse|RedirectResponse
    {
        if (! $this->authorization->allows(InventoryAccess::VIEW)) {
            abort(403);
        }

        $filters = $this->filters($request);
        $count = $this->directory->exportCount($filters);

        if ($count > AssetListExport::MAX_ROWS) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Hasil saringan '.number_format($count, 0, ',', '.').' aset, lebih dari batas '.number_format(AssetListExport::MAX_ROWS, 0, ',', '.').' baris. Persempit saringan lalu unduh lagi.']);

            return back();
        }

        $path = tempnam(sys_get_temp_dir(), 'educore-aset-');

        if ($path === false) {
            abort(500, 'File daftar aset tidak bisa dibuat.');
        }

        $export->write($path, $this->directory->exportRows($filters));
        $audit->record(InventoryAuditAction::REPORT_EXPORTED, InventoryAuditAction::SUBJECT_REPORT, null, ['laporan' => 'daftar_aset', 'baris' => $count], tenantId: $this->tenantId());

        return response()
            ->download($path, AssetListExport::fileName(BusinessClock::today()), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /**
     * Saringan halaman Aset dari alamat (dipakai daftar & unduhan).
     *
     * @return array{q: string, kategori: string|null, lokasi: string|null, kondisi: string|null, status: string, sumber: string|null, lembaga: string|null}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100),
            'kategori' => self::uuid($request->query('kategori')),
            'lokasi' => self::uuid($request->query('lokasi')),
            'kondisi' => AssetCondition::tryFrom((string) $request->query('kondisi'))?->value,
            'status' => in_array($request->query('status'), ['DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS', 'DIAJUKAN_PINDAH', 'DIHAPUSKAN', 'HILANG', 'DIBATALKAN', 'semua'], true) ? (string) $request->query('status') : AssetStatus::Active->value,
            'sumber' => AcquisitionSource::tryFrom((string) $request->query('sumber'))?->value,
            'lembaga' => self::uuid($request->query('lembaga')),
        ];
    }

    private function assertCanBrowse(): void
    {
        if (! $this->authorization->allows(InventoryAccess::VIEW) && ! $this->directory->visible()->exists()) {
            abort(403);
        }
    }

    private function visibleAsset(string $id): Asset
    {
        $asset = Str::isUuid($id) ? Asset::query()->find($id) : null;

        if (! $asset instanceof Asset || ! $this->directory->canView($asset)) {
            abort(404);
        }

        return $asset;
    }

    private function managedAsset(string $id): Asset
    {
        $asset = Str::isUuid($id) ? Asset::query()->find($id) : null;

        if (! $asset instanceof Asset) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $asset);

        return $asset;
    }

    /**
     * @return list<array{value: string, label: string, active: bool}>
     */
    private function categoryOptions(): array
    {
        return array_values(Category::query()
            ->where('kind', CategoryKind::Asset->value)
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => ['value' => $category->id, 'label' => $category->name, 'active' => $category->is_active])
            ->all());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $ids = $this->directory->visible()->toBase()->distinct()->pluck('organization_id')->all();

        return array_values(DB::table('organizations')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])
            ->all());
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function moveRooms(Asset $asset): array
    {
        $ancestors = array_map('strval', $this->tree->ancestorIds($asset->tenant_id, $asset->organization_id));
        $rooms = [];

        foreach ($this->locations->roomOptions($asset->tenant_id) as $room) {
            if ($room['value'] !== $asset->location_id && in_array($room['owner'], $ancestors, true)) {
                $rooms[] = ['value' => $room['value'], 'label' => $room['label']];
            }
        }

        return $rooms;
    }

    /**
     * Induk (termasuk diri sendiri) setiap lembaga pemilik barang di halaman ini.
     *
     * @param  list<string>  $organizationIds
     * @return array<string, list<string>>
     */
    private function ancestorsOf(array $organizationIds): array
    {
        $result = [];

        foreach ($organizationIds as $organizationId) {
            $result[$organizationId] = array_values(array_map('strval', $this->tree->ancestorIds($this->tenantId(), $organizationId)));
        }

        return $result;
    }
}
