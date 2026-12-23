<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Damage\DamageDirectory;
use Modules\Inventory\Application\Damage\DamagePhotoStore;
use Modules\Inventory\Application\Damage\ReportDamage;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Untuk saya → Lapor kerusakan (PRD-013 §10.1, §10.4, IV-6a): pegawai aktif melaporkan kerusakan aset lembaga
 * penempatannya (OD-IV-29), melihat laporannya sendiri, dan membatalkan selama masih Dilaporkan. Petugas & PIC juga
 * memakai form ini dari detail aset (`?aset=`), dan pengunjung yang sudah masuk dari halaman cek QR (`?token=`).
 */
final class MyDamageReportController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly ReportDamage $reports,
        private readonly DamageDirectory $directory,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(): Response
    {
        $mine = $this->directory->mine($this->tenantId(), $this->actorId());
        $canSubmit = $this->searchableOrganizations() !== [];

        if (! $canSubmit && $mine === []) {
            abort(403);
        }

        return Inertia::render('inventory/my-damage/index', ['reports' => $mine, 'canSubmit' => $canSubmit]);
    }

    public function create(Request $request, AssetDirectory $assets): Response
    {
        $asset = $this->preselected($request);

        if ($asset === null && $this->searchableOrganizations() === []) {
            abort(403);
        }

        return Inertia::render('inventory/my-damage/create', [
            'asset' => $asset === null ? null : [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'tracking' => $asset->tracking->value,
                'location' => $assets->path($asset->location_id),
                'available' => $asset->qty_good - $asset->qty_loaned,
                'condition' => $asset->tracking === AssetTracking::Unit ? ReportDamage::unitCondition($asset)->value : null,
                'on_loan' => $asset->status === AssetStatus::Loaned,
            ],
            'canSearch' => $this->searchableOrganizations() !== [],
            'severities' => array_values(array_filter(AssetCondition::options(), fn (array $option): bool => $option['value'] !== AssetCondition::Good->value)),
            'maxPhotos' => ReportDamage::MAX_PHOTOS,
            'maxPhotoMb' => DamagePhotoStore::MAX_KILOBYTES / 1024,
            'back' => $asset !== null && $request->query('dari') === 'aset' ? "/sarpras/aset/{$asset->id}" : '/lapor-kerusakan',
        ]);
    }

    /**
     * Calon barang: kode/nama/ruangan saja, dari lembaga penempatan (dan lembaga berizin lihat).
     */
    public function candidates(Request $request): JsonResponse
    {
        $organizations = $this->searchableOrganizations();

        if ($organizations === []) {
            abort(403);
        }

        $query = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        return response()->json(['assets' => $this->directory->candidates($this->tenantId(), $organizations, $query)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $assetId = $request->input('asset_id');
        $asset = is_string($assetId) && Str::isUuid($assetId) ? Asset::query()->find($assetId) : null;
        $photos = $request->file('photos');

        $request->validateWithBag('report', ['asset_id' => ['required']], ['asset_id.required' => 'Pilih barang yang rusak.']);

        if (! $asset instanceof Asset) {
            return back()->withErrors(['asset_id' => 'Barang tidak ditemukan.'], 'report');
        }

        $created = $this->attempt(fn (): DamageReport => $this->reports->submit(
            $asset,
            $this->actorId(),
            $request->input('severity'),
            $request->input('quantity'),
            $request->input('description'),
            is_array($photos) ? array_values($photos) : [],
        ), 'report');

        return redirect()->route('inventory.my-damage.show', $created->id)->with('success', 'Laporan kerusakan terkirim ke petugas sarpras.');
    }

    public function show(string $report): Response
    {
        $target = $this->findMine($report);

        return Inertia::render('inventory/my-damage/show', $this->directory->show($target) + [
            'canCancel' => $target->status === DamageStatus::Reported,
        ]);
    }

    public function cancel(string $report): RedirectResponse
    {
        $target = $this->findMine($report);
        $this->attempt(fn (): DamageReport => $this->reports->cancel($target, $this->actorId()), 'cancel');

        return $this->done('Laporan dibatalkan.');
    }

    /**
     * Barang yang dipilih lewat alamat (`?aset=` dari detail aset, `?token=` dari halaman cek QR), bila boleh dilaporkan
     * akun ini. Barang di luar hak → 404 (tidak membocorkan keberadaan barang).
     */
    private function preselected(Request $request): ?Asset
    {
        $id = $request->query('aset');
        $token = $request->query('token');

        if (is_string($id) && Str::isUuid($id)) {
            $asset = Asset::query()->find($id);
        } elseif (is_string($token) && VerificationLinks::isToken($token)) {
            $asset = Asset::query()->where('verify_token', $token)->first();
        } else {
            return null;
        }

        if (! $asset instanceof Asset || ! $this->reports->canReport($asset, $this->actorId())) {
            abort(404);
        }

        return $asset;
    }

    /**
     * @return list<string>
     */
    private function searchableOrganizations(): array
    {
        return array_values(array_unique([
            ...$this->reports->reporterOrganizations($this->tenantId(), $this->actorId()),
            ...array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::VIEW)),
        ]));
    }

    /**
     * Laporan milik akun ini saja; milik orang lain diperlakukan tidak ada (404).
     */
    private function findMine(string $id): DamageReport
    {
        $found = Str::isUuid($id) ? DamageReport::query()->find($id) : null;

        if (! $found instanceof DamageReport || $found->reporter_id !== $this->actorId()) {
            abort(404);
        }

        return $found;
    }
}
