<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Stock\RequestDirectory;
use Modules\Inventory\Application\Stock\SupplyRequests;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\SupplyRequest;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Permintaan barang sisi petugas (PRD-013 §8.5, IV-4b): detail, Serahkan (jadi barang keluar), Tolak. Hanya petugas
 * (`inventory.items.manage`) lembaga permintaan; antrean tampil di tab "Permintaan" halaman Stok habis pakai.
 */
final class SupplyRequestController
{
    use HandlesInventoryActions;

    public function show(string $supplyRequest, RequestDirectory $directory, Warehouses $warehouses, OrganizationTree $tree): Response
    {
        $target = $this->find($supplyRequest);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $data = $directory->show($target);
        $owners = array_map('strval', [$target->organization_id, ...$tree->ancestorIds($this->tenantId(), $target->organization_id)]);

        return Inertia::render('inventory/requests/show', $data + [
            'warehouses' => array_values(array_filter($warehouses->options($this->tenantId()), fn (array $w): bool => in_array($w['owner'], $owners, true))),
            'stock' => $target->status === RequestStatus::Submitted
                ? $directory->stockFor($target->organization_id, array_column($data['lines'], 'supply_id'))
                : [],
        ]);
    }

    public function fulfill(Request $request, string $supplyRequest, SupplyRequests $requests): RedirectResponse
    {
        $target = $this->find($supplyRequest);
        Gate::authorize(InventoryAccess::MANAGE, $target);
        $given = $request->input('given');

        $issue = $this->attempt(fn (): StockIssue => $requests->fulfill($target, $request->input('location_id'), is_array($given) ? $given : [], $this->actorId()), 'fulfill');

        return redirect()->route('inventory.issues.show', $issue->id)->with('success', 'Permintaan diserahkan dan dicatat sebagai barang keluar.');
    }

    public function reject(Request $request, string $supplyRequest, SupplyRequests $requests): RedirectResponse
    {
        $target = $this->find($supplyRequest);
        Gate::authorize(InventoryAccess::MANAGE, $target);

        $this->attempt(fn (): SupplyRequest => $requests->reject($target, $request->input('reason'), $this->actorId()), 'reject');

        return $this->done('Permintaan ditolak.');
    }

    private function find(string $id): SupplyRequest
    {
        $found = Str::isUuid($id) ? SupplyRequest::query()->find($id) : null;

        if (! $found instanceof SupplyRequest) {
            abort(404);
        }

        return $found;
    }
}
