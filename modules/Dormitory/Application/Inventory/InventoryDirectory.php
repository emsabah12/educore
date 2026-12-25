<?php

namespace Modules\Dormitory\Application\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bacaan inventaris kamar (PRD-010 DM-12): barang & pemeriksaan terakhir per kamar, riwayat, ringkasan per asrama,
 * ringkasan Kamar saya, dan baris unduhan .xlsx.
 *
 * @phpstan-import-type Counts from ManageInventory
 *
 * @phpstan-type Item array{id: string, name: string, code: string|null, good: int, minor: int, major: int, lost: int, total: int, note: string|null}
 * @phpstan-type LastCheck array{checked_on: string, by: string|null, problem_units: int, note: string|null}
 * @phpstan-type RoomSummary array{room_id: string, room: string, building: string, dormitory_id: string, dormitory: string, items: int, units: int, problem_units: int, last_checked_on: string|null, unified: bool}
 * @phpstan-type HistoryRow array{id: string, at: string, kind: string, item: string, before: Counts|null, after: Counts|null, by: string|null}
 * @phpstan-type ExportRow array{dormitory: string, building: string, room: string, name: string, code: string|null, good: int, minor: int, major: int, lost: int, total: int, note: string|null, last_checked_on: string|null}
 */
final class InventoryDirectory
{
    public const HISTORY_LIMIT = 50;

    /**
     * @return list<Item>
     */
    public function items(string $tenantId, string $roomId): array
    {
        $result = [];

        foreach (DB::table('dm_inventory_items')->where('tenant_id', $tenantId)->where('room_id', $roomId)->whereNull('removed_at')
            ->orderBy('name')->orderBy('id')->get() as $row) {
            $counts = ManageInventory::current($row);
            $result[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'code' => $row->code === null ? null : (string) $row->code,
                ...$counts,
                'total' => array_sum($counts),
                'note' => $row->note === null ? null : (string) $row->note,
            ];
        }

        return $result;
    }

    /**
     * @return LastCheck|null
     */
    public function lastCheck(string $tenantId, string $roomId): ?array
    {
        $row = DB::table('dm_inventory_checks as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.checked_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('c.tenant_id', $tenantId)->where('c.room_id', $roomId)
            ->orderByDesc('c.created_at')->orderByDesc('c.id')
            ->first(['c.checked_on', 'c.problem_units', 'c.note', 'p.name']);

        return $row === null ? null : [
            'checked_on' => (string) $row->checked_on,
            'by' => $row->name === null ? null : (string) $row->name,
            'problem_units' => (int) $row->problem_units,
            'note' => $row->note === null ? null : (string) $row->note,
        ];
    }

    /**
     * Riwayat perubahan inventaris kamar, terbaru dulu.
     *
     * @return list<HistoryRow>
     */
    public function history(string $tenantId, string $roomId): array
    {
        $result = [];

        foreach (DB::table('dm_inventory_events as e')
            ->join('dm_inventory_items as i', 'i.id', '=', 'e.item_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'e.actor_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('e.tenant_id', $tenantId)->where('e.room_id', $roomId)
            ->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->limit(self::HISTORY_LIMIT)
            ->get(['e.id', 'e.created_at', 'e.kind', 'e.before', 'e.after', 'i.name as item', 'p.name']) as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
                'kind' => (string) $row->kind,
                'item' => (string) $row->item,
                'before' => self::decode($row->before),
                'after' => self::decode($row->after),
                'by' => $row->name === null ? null : (string) $row->name,
            ];
        }

        return $result;
    }

    /**
     * Ringkasan per kamar (kamar aktif yang punya barang atau pernah dicek).
     *
     * @param  list<string>  $nodes  lembaga pemilik yang boleh dilihat
     * @param  list<string>|null  $roomIds  batasi kamar (null = semua kamar dalam cakupan)
     * @return list<RoomSummary>
     */
    public function summary(string $tenantId, array $nodes, ?string $dormitoryId, bool $problemsOnly, ?array $roomIds = null): array
    {
        $items = DB::table('dm_inventory_items')->where('tenant_id', $tenantId)->whereNull('removed_at')
            ->groupBy('room_id')
            ->selectRaw('room_id, count(*) as items, sum(good_qty + minor_qty + major_qty + lost_qty) as units, sum(minor_qty + major_qty + lost_qty) as problems');
        $checks = DB::table('dm_inventory_checks')->where('tenant_id', $tenantId)->groupBy('room_id')->selectRaw('room_id, max(checked_on) as last_checked_on');

        $rows = DB::table('dm_rooms as r')
            ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'r.dormitory_id')
            ->leftJoinSub($items, 'i', 'i.room_id', '=', 'r.id')
            ->leftJoinSub($checks, 'c', 'c.room_id', '=', 'r.id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.is_active', true)
            ->when($roomIds === null, fn (Builder $q) => $q->whereIn('r.organization_id', $nodes))
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('r.id', $roomIds ?? []))
            ->when($dormitoryId !== null, fn (Builder $q) => $q->where('r.dormitory_id', $dormitoryId))
            ->where(fn (Builder $q) => $q->whereNotNull('i.room_id')->orWhereNotNull('c.room_id'))
            ->when($problemsOnly, fn (Builder $q) => $q->where('i.problems', '>', 0))
            ->orderBy('d.name')->orderBy('b.code')->orderBy('r.code')
            ->get(['r.id', 'r.code', 'b.name as building', 'd.id as dormitory_id', 'd.name as dormitory', 'i.items', 'i.units', 'i.problems', 'c.last_checked_on', 'd.inventory_unified_at']);
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'room_id' => (string) $row->id,
                'room' => (string) $row->code,
                'building' => (string) $row->building,
                'dormitory_id' => (string) $row->dormitory_id,
                'dormitory' => (string) $row->dormitory,
                'items' => (int) ($row->items ?? 0),
                'units' => (int) ($row->units ?? 0),
                'problem_units' => (int) ($row->problems ?? 0),
                'last_checked_on' => $row->last_checked_on === null ? null : (string) $row->last_checked_on,
                'unified' => $row->inventory_unified_at !== null,
            ];
        }

        return $result;
    }

    /**
     * Semua barang aktif untuk unduhan .xlsx.
     *
     * @param  list<string>  $nodes
     * @return list<ExportRow>
     */
    public function exportRows(string $tenantId, array $nodes, ?string $dormitoryId): array
    {
        $checks = DB::table('dm_inventory_checks')->where('tenant_id', $tenantId)->groupBy('room_id')->selectRaw('room_id, max(checked_on) as last_checked_on');
        $result = [];

        foreach (DB::table('dm_inventory_items as i')
            ->join('dm_rooms as r', 'r.id', '=', 'i.room_id')
            ->join('dm_buildings as b', 'b.id', '=', 'r.building_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'i.dormitory_id')
            ->leftJoinSub($checks, 'c', 'c.room_id', '=', 'i.room_id')
            ->where('i.tenant_id', $tenantId)
            ->whereNull('i.removed_at')
            ->whereIn('i.organization_id', $nodes)
            ->when($dormitoryId !== null, fn (Builder $q) => $q->where('i.dormitory_id', $dormitoryId))
            ->orderBy('d.name')->orderBy('b.code')->orderBy('r.code')->orderBy('i.name')
            ->get(['i.*', 'r.code as room', 'b.name as building', 'd.name as dormitory', 'c.last_checked_on']) as $row) {
            $counts = ManageInventory::current($row);
            $result[] = [
                'dormitory' => (string) $row->dormitory,
                'building' => (string) $row->building,
                'room' => (string) $row->room,
                'name' => (string) $row->name,
                'code' => $row->code === null ? null : (string) $row->code,
                ...$counts,
                'total' => array_sum($counts),
                'note' => $row->note === null ? null : (string) $row->note,
                'last_checked_on' => $row->last_checked_on === null ? null : (string) $row->last_checked_on,
            ];
        }

        return $result;
    }

    /**
     * @return Counts|null
     */
    private static function decode(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        $data = json_decode((string) $value, true);

        if (! is_array($data)) {
            return null;
        }

        return [
            'good' => (int) ($data['good'] ?? 0),
            'minor' => (int) ($data['minor'] ?? 0),
            'major' => (int) ($data['major'] ?? 0),
            'lost' => (int) ($data['lost'] ?? 0),
        ];
    }
}
