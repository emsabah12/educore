<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\SupplyCount\ManageSupplyCounts;
use Modules\Inventory\Application\SupplyCount\SupplyCountDirectory;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use stdClass;

/**
 * Hitung stok barang habis pakai (PRD-013 IV-11 §15).
 *
 * - Buat, tutup, batalkan: `inventory.items.manage` di lembaga sesi (di luar cakupan 404, tanpa izin 403).
 * - Isi lembar: petugas atau PIC aktif gudang (OD-IV-52). Lembar tidak memuat saldo sistem (OD-IV-51).
 * - Lihat: izin lihat di lembaga sesi atau PIC gudang.
 */
final class SupplyCountController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupplyCountDirectory $directory,
    ) {}

    public function store(Request $request, ManageSupplyCounts $manage): RedirectResponse
    {
        $organizationId = $request->string('organization_id')->value();

        if (! in_array($organizationId, array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::MANAGE)), true)) {
            abort($this->authorization->visibleNodeIds(InventoryAccess::MANAGE) === [] ? 403 : 404);
        }

        $id = $this->attempt(fn (): string => $manage->start(
            $this->tenantId(), $organizationId, $request->input('warehouse_id'), $request->string('note')->value(), $this->actorId(),
        ), 'supply-count');

        return redirect()->route('inventory.supply-counts.sheet', ['count' => $id]);
    }

    public function show(string $count): Response
    {
        $target = $this->viewable($count);
        $canManage = $this->directory->canManage($target);
        $running = $target->status === SupplyCountDirectory::RUNNING;

        return Inertia::render('inventory/supply-counts/show', [
            'count' => $this->directory->summary($target),
            'canManage' => $canManage,
            'canFill' => $running && $this->directory->canFill($target),
            // Saldo sistem & selisih: petugas sebelum ditutup, semua yang boleh melihat sesudah ditutup (§15.3).
            'review' => ($canManage && $running) || $target->status === SupplyCountDirectory::CLOSED ? $this->directory->review($target) : null,
        ]);
    }

    public function sheet(string $count): Response
    {
        $target = $this->viewable($count);

        if ($target->status !== SupplyCountDirectory::RUNNING) {
            abort(404);
        }

        if (! $this->directory->canFill($target)) {
            abort(403);
        }

        return Inertia::render('inventory/supply-counts/sheet', [
            'count' => $this->directory->summary($target),
            'items' => $this->directory->sheet($target),
            'addable' => $this->directory->addable($target),
            'noteMax' => ManageSupplyCounts::NOTE_MAX,
        ]);
    }

    public function record(Request $request, string $count, string $item, ManageSupplyCounts $manage): JsonResponse
    {
        $target = $this->fillable($count);

        try {
            $manage->record($target, $item, $request->input('counted_qty'), $request->input('note'), $this->actorId());
        } catch (InventoryException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'field' => $exception->field], 422);
        }

        return response()->json(['item' => $this->directory->sheetItem($target, $item)]);
    }

    public function add(Request $request, string $count, ManageSupplyCounts $manage): RedirectResponse
    {
        $target = $this->fillable($count);
        $this->attempt(fn () => $manage->addSupply($target, $request->input('supply_id')), 'supply-count-add');

        return $this->done('Barang ditambahkan ke lembar.');
    }

    public function toggleDone(Request $request, string $count, ManageSupplyCounts $manage): RedirectResponse
    {
        $target = $this->fillable($count);
        $finished = $request->boolean('done');
        $this->attempt(fn () => $manage->markDone($target, $finished, $this->actorId()));

        return $this->done($finished ? 'Lembar ditandai selesai dihitung.' : 'Lembar dibuka lagi.');
    }

    public function close(string $count, ManageSupplyCounts $manage): RedirectResponse
    {
        $target = $this->managed($count);
        $result = $this->attempt(fn (): array => $manage->close($target, $this->actorId()), 'supply-count-close');
        $message = "Hitung stok {$target->number} ditutup: {$result['adjusted']} barang disesuaikan.";
        $message .= $result['capped'] > 0 ? " {$result['capped']} penyesuaian dibatasi sampai saldo 0." : '';

        return $this->done($message);
    }

    public function cancel(Request $request, string $count, ManageSupplyCounts $manage): RedirectResponse
    {
        $target = $this->managed($count);
        $this->attempt(fn () => $manage->cancel($target, $request->input('reason'), $this->actorId()), 'supply-count-cancel');

        return $this->done("Hitung stok {$target->number} dibatalkan.");
    }

    private function viewable(string $id): stdClass
    {
        $target = $this->directory->find($this->tenantId(), $id);

        if ($target === null || ! $this->directory->canView($target)) {
            abort(404);
        }

        return $target;
    }

    private function fillable(string $id): stdClass
    {
        $target = $this->viewable($id);

        if (! $this->directory->canFill($target)) {
            abort(403);
        }

        return $target;
    }

    private function managed(string $id): stdClass
    {
        $target = $this->viewable($id);

        if (! $this->directory->canManage($target)) {
            abort(403);
        }

        return $target;
    }
}
