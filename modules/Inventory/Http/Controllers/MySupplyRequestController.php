<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inventory\Application\Stock\RequestDirectory;
use Modules\Inventory\Application\Stock\SupplyCatalog;
use Modules\Inventory\Application\Stock\SupplyRequests;
use Modules\Inventory\Domain\Stock\SupplyRequest;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Untuk saya → Permintaan barang (PRD-013 §8.5, OD-IV-23): pegawai aktif mengajukan barang habis pakai ke lembaga
 * penempatannya, melihat statusnya, dan membatalkan selama Diajukan. Tanpa izin khusus; hanya milik sendiri.
 */
final class MySupplyRequestController
{
    use HandlesInventoryActions;

    public function __construct(private readonly SupplyRequests $requests) {}

    public function index(RequestDirectory $directory): Response
    {
        $organizations = $this->requests->organizationsOf($this->tenantId(), $this->actorId());
        $mine = $directory->mine($this->tenantId(), $this->actorId());

        if ($organizations === [] && $mine === []) {
            abort(403);
        }

        return Inertia::render('inventory/my-requests/index', [
            'requests' => $mine,
            'canSubmit' => $organizations !== [],
        ]);
    }

    public function create(SupplyCatalog $catalog): Response
    {
        $organizations = $this->requests->organizationsOf($this->tenantId(), $this->actorId());

        if ($organizations === []) {
            abort(403);
        }

        $options = [];

        foreach (DB::table('organizations')->where('tenant_id', $this->tenantId())->whereIn('id', $organizations)->orderBy('name')->get(['id', 'name']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return Inertia::render('inventory/my-requests/create', [
            'organizations' => $options,
            'supplies' => $catalog->options($this->tenantId()),
            'maxLines' => SupplyRequests::MAX_LINES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $lines = $request->input('lines');
        $created = $this->attempt(fn (): SupplyRequest => $this->requests->submit(
            $this->tenantId(),
            $this->actorId(),
            $request->input('organization_id'),
            is_array($lines) ? $lines : [],
            $request->input('note'),
        ), 'request');

        return redirect()->route('inventory.my-requests.show', $created->id)->with('success', 'Permintaan diajukan.');
    }

    public function show(string $supplyRequest, RequestDirectory $directory): Response
    {
        return Inertia::render('inventory/my-requests/show', $directory->show($this->findMine($supplyRequest)));
    }

    public function cancel(string $supplyRequest): RedirectResponse
    {
        $target = $this->findMine($supplyRequest);
        $this->attempt(fn (): SupplyRequest => $this->requests->cancel($target, $this->actorId()), 'cancel');

        return $this->done('Permintaan dibatalkan.');
    }

    /**
     * Permintaan milik akun ini saja; milik orang lain diperlakukan tidak ada (404).
     */
    private function findMine(string $id): SupplyRequest
    {
        $found = Str::isUuid($id) ? SupplyRequest::query()->find($id) : null;

        if (! $found instanceof SupplyRequest || $found->requester_id !== $this->actorId()) {
            abort(404);
        }

        return $found;
    }
}
