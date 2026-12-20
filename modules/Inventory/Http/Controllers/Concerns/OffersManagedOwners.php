<?php

namespace Modules\Inventory\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Inventory\Application\Authorization\InventoryAccess;

/**
 * Pilihan "lembaga pemilik" untuk form Sarpras (penerimaan IV-2a/IV-4a, barang keluar IV-4b).
 * Kelas pemakai wajib punya properti `$authorization` (AuthorizationService) dan trait HandlesInventoryActions.
 */
trait OffersManagedOwners
{
    /**
     * Lembaga yang boleh menerima barang (izin kelola), dengan induk-induknya untuk menyaring ruangan di layar.
     *
     * @return list<array{value: string, label: string, ancestors: list<string>}>
     */
    private function ownerOptions(OrganizationTree $tree): array
    {
        $ids = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        if ($ids === []) {
            return [];
        }

        $options = [];

        foreach (DB::table('organizations')->where('tenant_id', $this->tenantId())->whereIn('id', $ids)
            ->where('status', OrganizationStatus::Active->value)->orderBy('name')->get(['id', 'name']) as $row) {
            $options[] = [
                'value' => (string) $row->id,
                'label' => (string) $row->name,
                'ancestors' => array_values(array_map('strval', $tree->ancestorIds($this->tenantId(), (string) $row->id))),
            ];
        }

        return $options;
    }
}
