<?php

namespace Modules\Dormitory\Application\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Contracts\DormitoryInventoryUnavailable;
use Modules\Dormitory\Contracts\DormitoryRoomInventory;
use stdClass;

/**
 * Implementasi kontrak DormitoryRoomInventory (PRD-013 IV-10 §14.3): barang aktif DM-12 per asrama dan penanda
 * "disatukan ke Sarpras". Barang yang dipindah tidak dihapus; ia keluar dari daftar aktif dengan alasan berisi kode aset
 * Sarpras dan riwayat PINDAH, sehingga riwayat DM-12 tetap terbaca.
 *
 * @phpstan-import-type ItemRow from DormitoryRoomInventory
 */
final class DormitoryInventoryUnifier implements DormitoryRoomInventory
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function activeItems(string $tenantId, string $dormitoryId): array
    {
        return Str::isUuid($dormitoryId) ? $this->read($tenantId, $dormitoryId, false) : [];
    }

    public function lockActiveItems(string $tenantId, string $dormitoryId): array
    {
        $this->lockOpenDormitory($tenantId, $dormitoryId);

        return $this->read($tenantId, $dormitoryId, true);
    }

    public function markUnified(string $tenantId, string $dormitoryId, array $assetCodes, string $actorId): void
    {
        $dormitory = $this->lockOpenDormitory($tenantId, $dormitoryId);
        $items = $this->read($tenantId, $dormitoryId, true);
        $ids = array_column($items, 'id');
        sort($ids);
        $given = array_keys($assetCodes);
        sort($given);

        if ($ids !== $given) {
            throw new DormitoryInventoryUnavailable('Daftar barang inventaris asrama berubah.');
        }

        $now = CarbonImmutable::now();

        foreach ($items as $item) {
            $reason = mb_substr('Dipindah ke Sarpras: '.$assetCodes[$item['id']], 0, ManageInventory::NOTE_MAX);
            DB::table('dm_inventory_items')->where('id', $item['id'])->update(['removed_at' => $now, 'remove_reason' => $reason, 'updated_at' => $now]);
            DB::table('dm_inventory_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'item_id' => $item['id'], 'room_id' => $item['room_id'], 'check_id' => null,
                'kind' => 'PINDAH',
                'before' => json_encode(['good' => $item['good'], 'minor' => $item['minor'], 'major' => $item['major'], 'lost' => $item['lost']]),
                'after' => null, 'actor_id' => $actorId, 'created_at' => $now,
            ]);
        }

        DB::table('dm_dormitories')->where('id', $dormitoryId)->update(['inventory_unified_at' => $now, 'updated_at' => $now]);
        $this->audit->record(DormitoryAuditAction::INVENTORY_UNIFIED, DormitoryAuditAction::SUBJECT_DORMITORY, $dormitoryId, [
            'asrama' => (string) $dormitory->code, 'barang' => count($items),
        ], organizationId: (string) $dormitory->organization_id, tenantId: $tenantId);
    }

    /**
     * @throws DormitoryInventoryUnavailable
     */
    private function lockOpenDormitory(string $tenantId, string $dormitoryId): stdClass
    {
        $dormitory = Str::isUuid($dormitoryId)
            ? DB::table('dm_dormitories')->where('tenant_id', $tenantId)->where('id', $dormitoryId)->lockForUpdate()->first()
            : null;

        if ($dormitory === null) {
            throw new DormitoryInventoryUnavailable('Asrama tidak ditemukan.');
        }

        if ($dormitory->inventory_unified_at !== null) {
            throw new DormitoryInventoryUnavailable('Inventaris asrama ini sudah disatukan ke Sarpras.');
        }

        return $dormitory;
    }

    /**
     * @return list<ItemRow>
     */
    private function read(string $tenantId, string $dormitoryId, bool $lock): array
    {
        $query = DB::table('dm_inventory_items as i')
            ->join('dm_rooms as r', 'r.id', '=', 'i.room_id')
            ->where('i.tenant_id', $tenantId)->where('i.dormitory_id', $dormitoryId)->whereNull('i.removed_at')
            ->orderBy('r.code')->orderBy('i.name')->orderBy('i.id')
            ->select('i.*');

        if ($lock) {
            $query->lockForUpdate();
        }

        $result = [];

        foreach ($query->get() as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'room_id' => (string) $row->room_id,
                'name' => (string) $row->name,
                'code' => $row->code === null ? null : (string) $row->code,
                'note' => $row->note === null ? null : (string) $row->note,
                'good' => (int) $row->good_qty,
                'minor' => (int) $row->minor_qty,
                'major' => (int) $row->major_qty,
                'lost' => (int) $row->lost_qty,
                'recorded_on' => CarbonImmutable::parse((string) $row->created_at)->setTimezone(BusinessClock::timezone())->toDateString(),
            ];
        }

        return $result;
    }
}
