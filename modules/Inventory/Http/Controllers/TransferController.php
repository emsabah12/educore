<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\OwnershipTransfer\OwnershipTransferDirectory;
use Modules\Inventory\Application\Transfer\MoveAssets;
use Modules\Inventory\Application\Transfer\TransferDirectory;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;
use Modules\Inventory\Domain\Transfer\Transfer;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Mutasi lokasi aset (PRD-013 §7, IV-3): pindahkan dari daftar aset (banyak barang, utuh) atau dari detail aset
 * (satu barang; kolektif boleh sebagian), serta halaman Sarpras → Mutasi. Hak kelola diperiksa per barang lewat
 * Gate (di luar cakupan 404, tanpa izin 403).
 */
final class TransferController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TransferDirectory $directory,
    ) {}

    public function index(Request $request, OwnershipTransferDirectory $ownershipDirectory): Response
    {
        if (! $this->authorization->allows(InventoryAccess::VIEW)) {
            abort(403);
        }

        $month = is_string($request->query('bulan')) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->query('bulan')) === 1 ? $request->query('bulan') : null;
        $room = is_string($request->query('ruangan')) && Str::isUuid($request->query('ruangan')) ? $request->query('ruangan') : null;
        $filters = ['bulan' => $month, 'ruangan' => $room];
        $result = $this->directory->list($this->tenantId(), $filters, (int) $request->query('page', '1'));
        // IV-12a: tab Pindah kepemilikan (§16.5), saringan status & halaman sendiri.
        $ownershipStatus = OwnershipTransferStatus::tryFrom((string) $request->query('pk_status', ''))?->value;
        $ownership = $ownershipDirectory->list($this->tenantId(), $ownershipStatus, (int) $request->query('pk_hal', '1'));

        return Inertia::render('inventory/transfers/index', [
            'filters' => $filters,
            'transfers' => $result['transfers'],
            'page' => $result['page'],
            'rooms' => $this->directory->roomOptions($this->tenantId()),
            'ownership' => [
                'status' => $ownershipStatus,
                'rows' => $ownership['rows'],
                'page' => $ownership['page'],
                'pending' => $ownershipDirectory->pendingIncoming($this->tenantId()),
                'statuses' => OwnershipTransferDirectory::statusOptions(),
            ],
        ]);
    }

    public function show(string $transfer): Response
    {
        $target = Str::isUuid($transfer) ? Transfer::query()->find($transfer) : null;
        $data = $target instanceof Transfer ? $this->directory->show($target) : null;

        if ($data === null) {
            abort(404);
        }

        return Inertia::render('inventory/transfers/show', $data);
    }

    /** Berita acara mutasi ruangan (IV-12b, §16.3): halaman cetak A4, izin lihat mutasi yang sama dengan detail. */
    public function report(string $transfer, AssetDirectory $assets): Response
    {
        $target = Str::isUuid($transfer) ? Transfer::query()->find($transfer) : null;
        $data = $target instanceof Transfer ? $this->directory->report($target, $assets) : null;

        if ($data === null) {
            abort(404);
        }

        return Inertia::render('print/transfer-report', $data + [
            'tenant' => (string) DB::table('tenants')->where('id', $target->tenant_id)->value('name'),
            'backUrl' => "/sarpras/mutasi/{$target->id}",
        ]);
    }

    /** Dari daftar aset: barang terpilih pindah utuh ke satu ruangan. */
    public function store(Request $request, MoveAssets $move): RedirectResponse
    {
        $request->validateWithBag('move', [
            'aset' => ['required', 'array', 'min:1', 'max:'.MoveAssets::MAX_ASSETS],
            'aset.*' => ['required', 'uuid'],
        ], [
            'aset.required' => 'Pilih minimal satu barang.',
            'aset.max' => 'Paling banyak '.MoveAssets::MAX_ASSETS.' barang sekali pindah.',
        ]);

        $ids = array_values(array_filter((array) $request->input('aset'), 'is_string'));

        foreach ($ids as $id) {
            $asset = Asset::query()->find($id);

            if (! $asset instanceof Asset) {
                abort(404);
            }

            Gate::authorize(InventoryAccess::MANAGE, $asset);
        }

        $transfer = $this->attempt(fn () => $move->moveWhole(
            $this->tenantId(),
            $ids,
            $request->input('location_id'),
            $request->input('moved_on'),
            $request->input('reason'),
            $this->actorId(),
        ), 'move');

        Inertia::flash('toast', ['type' => 'success', 'message' => count($ids).' barang dipindah.']);

        return redirect()->route('inventory.transfers.show', ['transfer' => $transfer->id]);
    }

    /** Dari detail aset: per unit pindah utuh; kolektif boleh sebagian (OD-IV-21). */
    public function storeOne(Request $request, string $asset, MoveAssets $move): RedirectResponse
    {
        $target = Str::isUuid($asset) ? Asset::query()->find($asset) : null;

        if (! $target instanceof Asset) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $target);

        if ($target->tracking === AssetTracking::Unit) {
            $this->attempt(fn () => $move->moveWhole($this->tenantId(), [$target->id], $request->input('location_id'), $request->input('moved_on'), $request->input('reason'), $this->actorId()), 'move');

            return $this->done("{$target->code} dipindah.");
        }

        $result = $this->attempt(fn () => $move->movePart(
            $this->tenantId(),
            $target->id,
            $request->input('location_id'),
            $request->input('moved_on'),
            $request->input('reason'),
            $request->input('qty_good'),
            $request->input('qty_minor'),
            $request->input('qty_major'),
            $this->actorId(),
        ), 'move');

        if ($result['new_asset_id'] === null) {
            return $this->done("{$target->code} dipindah seluruhnya.");
        }

        // Bagian yang dipindah jadi aset baru: buka halamannya agar label barunya bisa langsung dicetak.
        Inertia::flash('toast', ['type' => 'success', 'message' => "Sebagian {$target->code} dipindah sebagai aset baru. Cetak label untuk kode baru ini."]);

        return redirect()->route('inventory.assets.show', ['asset' => $result['new_asset_id']]);
    }
}
