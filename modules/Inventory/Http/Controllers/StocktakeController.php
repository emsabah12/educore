<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Stocktake\ManageStocktakes;
use Modules\Inventory\Application\Stocktake\StocktakeDirectory;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stocktake\Stocktake;
use Modules\Inventory\Domain\Stocktake\StocktakeStatus;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Modules\Inventory\Http\Controllers\Concerns\OffersManagedOwners;

/**
 * Sarpras → Stok opname (PRD-013 §12, IV-8a): daftar sesi, buat sesi, detail & progres, lembar ruangan (simpan otomatis
 * per isian lewat JSON), tandai ruangan selesai, tutup & terapkan, batalkan.
 */
final class StocktakeController
{
    use HandlesInventoryActions;
    use OffersManagedOwners;

    public function __construct(
        private readonly StocktakeDirectory $directory,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request, OrganizationTree $tree): Response
    {
        if (! $this->directory->canBrowse()) {
            abort(403);
        }

        $tab = in_array($request->query('tab'), StocktakeDirectory::TABS, true) ? (string) $request->query('tab') : 'berjalan';

        return Inertia::render('inventory/stocktakes/index', [
            'tab' => $tab,
            'stocktakes' => $this->directory->list($this->tenantId(), $tab),
            'canCreate' => $this->ownerOptions($tree) !== [],
        ]);
    }

    public function create(OrganizationTree $tree): Response
    {
        $owners = $this->ownerOptions($tree);

        if ($owners === []) {
            abort(403);
        }

        return Inertia::render('inventory/stocktakes/create', ['organizations' => $owners]);
    }

    /** Ruangan yang berisi barang aktif lembaga ini (beserta turunannya), untuk dipilih di form. */
    public function rooms(Request $request, OrganizationTree $tree, AssetDirectory $assets): JsonResponse
    {
        $organizationId = $request->query('lembaga');

        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(404);
        }

        $rooms = [];

        foreach (DB::table('inv_assets')->where('tenant_id', $this->tenantId())->whereIn('organization_id', $tree->descendantIds($this->tenantId(), $organizationId))
            ->whereIn('status', [AssetStatus::Active->value, AssetStatus::PendingWriteoff->value, AssetStatus::PendingTransfer->value])
            ->groupBy('location_id')->selectRaw('location_id, count(*) as total')->get() as $row) {
            $rooms[] = ['value' => (string) $row->location_id, 'label' => $assets->path((string) $row->location_id), 'assets' => (int) $row->total];
        }

        usort($rooms, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return response()->json(['rooms' => $rooms]);
    }

    public function store(Request $request, ManageStocktakes $manage): RedirectResponse
    {
        $organizationId = $request->input('organization_id');

        if (! is_string($organizationId) || ! Str::isUuid($organizationId)) {
            return back()->withErrors(['organization_id' => 'Pilih lembaga.'], 'stocktake');
        }

        if (! $this->authorization->allows(InventoryAccess::MANAGE, $organizationId)) {
            abort(403);
        }

        $rooms = $request->input('rooms');
        $roomIds = is_array($rooms) ? array_values(array_filter($rooms, fn (mixed $id): bool => is_string($id) && Str::isUuid($id))) : null;

        if ($roomIds === []) {
            return back()->withErrors(['rooms' => 'Pilih minimal satu ruangan.'], 'stocktake');
        }

        $created = $this->attempt(fn (): Stocktake => $manage->start($this->tenantId(), $organizationId, $request->input('title'), $roomIds, $this->actorId()), 'stocktake');

        return redirect()->route('inventory.stocktakes.show', $created->id)->with('success', "Sesi {$created->number} dibuka. Bagikan lembar ruangan ke petugas & PIC.");
    }

    public function show(string $stocktake): Response
    {
        $target = $this->find($stocktake);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        return Inertia::render('inventory/stocktakes/show', [
            'stocktake' => $this->directory->show($target),
            'canManage' => $target->status === StocktakeStatus::Running && $this->directory->canManage($target),
        ]);
    }

    public function sheet(string $stocktake, string $room, AssetDirectory $assets): Response
    {
        $target = $this->find($stocktake);

        if (! Str::isUuid($room) || ! $this->directory->canView($target) || ! DB::table('inv_stocktake_rooms')->where('stocktake_id', $target->id)->where('location_id', $room)->exists()) {
            abort(404);
        }

        if (! $this->directory->canManage($target) && ! in_array($room, $this->directory->picRooms($target), true)
            && ! $this->authorization->allows(InventoryAccess::VIEW, $target->organization_id)) {
            abort(404);
        }

        $done = DB::table('inv_stocktake_rooms')->where('stocktake_id', $target->id)->where('location_id', $room)->value('done_at');

        return Inertia::render('inventory/stocktakes/sheet', [
            'stocktake' => ['id' => $target->id, 'number' => $target->number, 'title' => $target->title, 'status' => $target->status->value, 'status_label' => $target->status->label()],
            'room' => ['id' => $room, 'name' => $assets->path($room), 'done' => $done !== null],
            'canFill' => $target->status === StocktakeStatus::Running && $this->directory->canFill($target, $room),
            'conditions' => AssetCondition::options(),
        ] + $this->directory->sheet($target, $room));
    }

    /** Cari barang sesi menurut kode/nama (untuk barang dari ruangan lain). */
    public function search(Request $request, string $stocktake): JsonResponse
    {
        $target = $this->find($stocktake);

        if (! $this->directory->canView($target)) {
            abort(404);
        }

        $term = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        return response()->json(['items' => $this->directory->search($target, $term)]);
    }

    /**
     * Simpan satu isian (JSON, simpan otomatis). Galat isian → 422 berisi pesan; di luar hak → 403/404.
     */
    public function record(Request $request, string $stocktake, string $room, string $item, ManageStocktakes $manage): JsonResponse
    {
        $target = $this->find($stocktake);

        if (! $this->directory->canView($target) || ! Str::isUuid($room) || ! Str::isUuid($item)) {
            abort(404);
        }

        if (! $this->directory->canFill($target, $room)) {
            abort(403);
        }

        try {
            $manage->record($target, $item, $room, $request->only(['result', 'condition', 'qty_good', 'qty_minor', 'qty_major', 'note']), $this->actorId(), $request->boolean('by_qr'));
        } catch (InventoryException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'field' => $exception->field], 422);
        }

        return response()->json(['item' => $this->directory->item($target, $item)]);
    }

    /**
     * Pindai QR label di lembar ruangan (PRD-013 §12.2 butir 4, IV-8b). Isi QR = tautan cek aset (OD-IV-15) atau kodenya.
     * Barang sesi di ruangan ini → Ada; di ruangan lain → Di ruang lain (ditemukan di sini); selain itu → pesan tanpa
     * perubahan. Barang yang sudah tercatat di lembar ini tidak diubah (jumlah/kondisi yang sudah diisi tetap).
     */
    public function scan(Request $request, string $stocktake, string $room, ManageStocktakes $manage): JsonResponse
    {
        $target = $this->find($stocktake);

        if (! $this->directory->canView($target) || ! Str::isUuid($room)) {
            abort(404);
        }

        if (! $this->directory->canFill($target, $room)) {
            abort(403);
        }

        $token = ManageStocktakes::scanToken(is_string($request->input('kode')) ? $request->input('kode') : '');

        if ($token === null) {
            return response()->json(['message' => 'QR ini bukan label aset Sarpras.', 'field' => 'kode'], 422);
        }

        $item = $this->directory->byToken($target, $token);

        if ($item === null) {
            return response()->json(['message' => 'Barang ini bukan barang sesi opname ini (lembaga lain, tidak aktif, atau tidak ikut dihitung).', 'field' => 'kode'], 422);
        }

        $own = $item['room_id'] === $room;
        $already = ($own && $item['result'] === 'ADA') || (! $own && $item['result'] === 'DI_RUANG_LAIN' && $item['found_room_id'] === $room);

        if (! $already) {
            $counted = $item['counted'] ?? $item['expected'];
            $input = ['result' => 'ADA', 'note' => $item['note'] ?? '', 'qty_good' => $counted['good'], 'qty_minor' => $counted['minor'], 'qty_major' => $counted['major']];

            try {
                $manage->record($target, $item['id'], $room, $input, $this->actorId(), true);
            } catch (InventoryException $exception) {
                return response()->json(['message' => $exception->getMessage(), 'field' => $exception->field], 422);
            }
        }

        $message = match (true) {
            $already => 'Sudah tercatat',
            $own => 'Ada',
            default => 'Ditemukan di sini (tercatat di '.$item['room'].')',
        };

        return response()->json(['item' => $this->directory->item($target, $item['id']), 'message' => $message, 'already' => $already]);
    }

    public function roomDone(Request $request, string $stocktake, string $room, ManageStocktakes $manage): RedirectResponse
    {
        $target = $this->find($stocktake);

        if (! $this->directory->canView($target) || ! Str::isUuid($room)) {
            abort(404);
        }

        if (! $this->directory->canFill($target, $room)) {
            abort(403);
        }

        $this->attempt(fn () => $manage->setRoomDone($target, $room, $request->boolean('done'), $this->actorId()), 'room');

        return $this->done($request->boolean('done') ? 'Ruangan ditandai selesai dihitung.' : 'Tanda selesai dibuka; ruangan bisa diisi lagi.');
    }

    public function close(string $stocktake, ManageStocktakes $manage): RedirectResponse
    {
        $target = $this->find($stocktake);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $summary = $this->attempt(fn (): array => $manage->close($target, $this->actorId()), 'close');

        return $this->done($summary['writeoff'] !== null
            ? 'Sesi ditutup; temuan diterapkan. Barang yang tidak ditemukan diajukan dihapus (alasan Hilang) dan menunggu persetujuan.'
            : 'Sesi ditutup; temuan diterapkan.');
    }

    public function cancel(Request $request, string $stocktake, ManageStocktakes $manage): RedirectResponse
    {
        $target = $this->find($stocktake);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $this->attempt(fn (): Stocktake => $manage->cancel($target, $request->input('reason'), $this->actorId()), 'cancel');

        return $this->done('Sesi opname dibatalkan; aset tidak berubah.');
    }

    private function find(string $id): Stocktake
    {
        $found = Str::isUuid($id) ? Stocktake::query()->find($id) : null;

        if (! $found instanceof Stocktake) {
            abort(404);
        }

        return $found;
    }
}
