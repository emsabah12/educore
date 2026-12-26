<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\OwnershipTransfer\ManageOwnershipTransfers;
use Modules\Inventory\Application\OwnershipTransfer\OwnershipTransferDirectory;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransfer;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Pindah kepemilikan aset antar lembaga (PRD-013 §16, IV-12a). Hak akses (§16.4): ajukan & batalkan =
 * `inventory.items.manage` di lembaga asal; terima & tolak = di lembaga tujuan; lihat = izin lihat di salah satunya.
 * Di luar cakupan 404, tanpa izin 403.
 */
final class OwnershipTransferController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly OwnershipTransferDirectory $directory,
    ) {}

    /** Dari detail aset (satu barang; kolektif boleh sebagian) atau daftar aset (banyak barang, utuh). */
    public function store(Request $request, ManageOwnershipTransfers $manage): RedirectResponse
    {
        $lines = array_values(array_filter((array) $request->input('items'), 'is_array'));

        if (count($lines) > ManageOwnershipTransfers::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Paling banyak '.ManageOwnershipTransfers::MAX_ITEMS.' barang per pengajuan.'])->errorBag('ownership');
        }

        foreach ($lines as $line) {
            $id = $line['asset_id'] ?? null;
            $asset = is_string($id) && Str::isUuid($id) ? Asset::query()->find($id) : null;

            if (! $asset instanceof Asset) {
                abort(404);
            }

            Gate::authorize(InventoryAccess::MANAGE, $asset);
        }

        /** @var list<array{asset_id?: mixed, qty_good?: mixed, qty_minor?: mixed, qty_major?: mixed}> $lines */
        $created = $this->attempt(fn (): OwnershipTransfer => $manage->submit(
            $this->tenantId(),
            $lines,
            $request->input('to_organization_id'),
            $request->input('reason'),
            $this->actorId(),
        ), 'ownership');

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pengajuan {$created->number} terkirim ke lembaga tujuan."]);

        return redirect()->route('inventory.ownership-transfers.show', ['transfer' => $created->id]);
    }

    public function show(string $transfer): Response
    {
        $target = $this->visible($transfer);

        return Inertia::render('inventory/ownership-transfers/show', $this->directory->show($target, $this->actorId()) + [
            'csrfToken' => csrf_token(),
        ]);
    }

    /** Berita acara serah terima (IV-12b, §16.3): hanya pengajuan Diterima; selain itu 404. */
    public function report(string $transfer): Response
    {
        $target = $this->visible($transfer);

        if ($target->status !== OwnershipTransferStatus::Accepted) {
            abort(404);
        }

        return Inertia::render('print/ownership-transfer-report', $this->directory->show($target, $this->actorId()) + [
            'tenant' => (string) DB::table('tenants')->where('id', $target->tenant_id)->value('name'),
            'backUrl' => "/sarpras/mutasi/kepemilikan/{$target->id}",
        ]);
    }

    public function accept(Request $request, string $transfer, ManageOwnershipTransfers $manage): RedirectResponse
    {
        $target = $this->authorizeFor($transfer, 'to');
        $this->attempt(fn (): OwnershipTransfer => $manage->accept($target, $request->input('location_id'), $this->actorId()), 'accept');

        return $this->done('Barang diterima dengan kode baru. Cetak ulang labelnya.');
    }

    public function reject(Request $request, string $transfer, ManageOwnershipTransfers $manage): RedirectResponse
    {
        $target = $this->authorizeFor($transfer, 'to');
        $this->attempt(fn (): OwnershipTransfer => $manage->reject($target, $request->input('reason'), $this->actorId()), 'reject');

        return $this->done('Pengajuan ditolak; barang kembali ke lembaga asal tanpa kunci.');
    }

    public function cancel(string $transfer, ManageOwnershipTransfers $manage): RedirectResponse
    {
        $target = $this->authorizeFor($transfer, 'from');
        $this->attempt(fn (): OwnershipTransfer => $manage->cancel($target, $this->actorId()), 'cancel');

        return $this->done('Pengajuan dibatalkan; barang tidak terkunci lagi.');
    }

    private function visible(string $id): OwnershipTransfer
    {
        $target = Str::isUuid($id) ? OwnershipTransfer::query()->find($id) : null;

        if (! $target instanceof OwnershipTransfer || ! $this->directory->canView($target)) {
            abort(404);
        }

        return $target;
    }

    /** Lembaga asal (`from`) atau tujuan (`to`) harus dikelola penindak. */
    private function authorizeFor(string $id, string $side): OwnershipTransfer
    {
        $target = $this->visible($id);
        $organizationId = $side === 'to' ? $target->to_organization_id : $target->from_organization_id;

        if (! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(403);
        }

        return $target;
    }
}
