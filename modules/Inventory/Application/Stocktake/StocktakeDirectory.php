<?php

namespace Modules\Inventory\Application\Stocktake;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Stocktake\Stocktake;
use Modules\Inventory\Domain\Stocktake\StocktakeResult;
use Modules\Inventory\Domain\Stocktake\StocktakeStatus;

/**
 * Daftar, detail, dan lembar ruangan stok opname (PRD-013 §12.3–12.4, IV-8a). Lihat: izin lihat di lembaga sesi;
 * PIC aktif melihat & mengisi lembar ruangannya. Isi lembar: petugas (izin kelola) semua ruangan sesi.
 *
 * @phpstan-type SheetItem array{id: string, asset_id: string, code: string, name: string, tracking: string, room_id: string, room: string, expected: array{good: int, minor: int, major: int}, result: string, result_label: string, found_room_id: string|null, counted: array{good: int, minor: int, major: int}|null, note: string|null, by_qr: bool, outcome: string|null}
 */
final class StocktakeDirectory
{
    public const TABS = ['berjalan', 'selesai'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
        private readonly OrganizationTree $tree,
    ) {}

    public function canBrowse(): bool
    {
        return $this->authorization->visibleNodeIds(InventoryAccess::VIEW) !== [] || $this->assets->picRoomIds() !== [];
    }

    public function canView(Stocktake $stocktake): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, $stocktake->organization_id) || $this->picRooms($stocktake) !== [];
    }

    public function canManage(Stocktake $stocktake): bool
    {
        return $this->authorization->allows(InventoryAccess::MANAGE, $stocktake->organization_id);
    }

    /** Boleh mengisi lembar ruangan ini: petugas lembaga sesi, atau PIC aktif ruangan itu (OD-IV-38). */
    public function canFill(Stocktake $stocktake, string $roomId): bool
    {
        // Lembar hanya bisa diisi selama sesi berjalan (PRD-013 §12.4); sesudah ditutup/dibatalkan hanya dilihat.
        if ($stocktake->status !== StocktakeStatus::Running) {
            return false;
        }

        if (! DB::table('inv_stocktake_rooms')->where('stocktake_id', $stocktake->id)->where('location_id', $roomId)->exists()) {
            return false;
        }

        return $this->canManage($stocktake) || in_array($roomId, $this->assets->picRoomIds(), true);
    }

    /**
     * Ruangan sesi yang di-PIC-i pengguna ini.
     *
     * @return list<string>
     */
    public function picRooms(Stocktake $stocktake): array
    {
        $rooms = $this->assets->picRoomIds();

        return $rooms === [] ? [] : array_values(array_map('strval', DB::table('inv_stocktake_rooms')->where('stocktake_id', $stocktake->id)->whereIn('location_id', $rooms)->pluck('location_id')->all()));
    }

    /**
     * @return list<array{id: string, number: string, title: string, organization: string, status: string, status_label: string, started_on: string, closed_at: string|null, rooms: int, rooms_done: int, items: int, checked: int}>
     */
    public function list(string $tenantId, string $tab): array
    {
        $organizations = array_map('strval', $this->authorization->visibleNodeIds(InventoryAccess::VIEW));
        $rooms = $this->assets->picRoomIds();
        $query = DB::table('inv_stocktakes as s')->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->where('s.tenant_id', $tenantId)
            ->where(fn (Builder $scope) => $scope->whereIn('s.organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations)
                ->when($rooms !== [], fn (Builder $pic) => $pic->orWhereExists(fn (Builder $room) => $room->from('inv_stocktake_rooms as r')
                    ->whereColumn('r.stocktake_id', 's.id')->whereIn('r.location_id', $rooms))));
        $tab === 'selesai' ? $query->where('s.status', '<>', StocktakeStatus::Running->value)->orderByDesc('s.closed_at') : $query->where('s.status', StocktakeStatus::Running->value)->orderBy('s.created_at');

        $result = [];

        foreach ($query->limit(100)->get(['s.id', 's.number', 's.title', 's.status', 's.started_on', 's.closed_at', 'o.name as organization']) as $row) {
            $status = StocktakeStatus::from((string) $row->status);
            $progress = $this->progress((string) $row->id);
            $result[] = [
                'id' => (string) $row->id,
                'number' => (string) $row->number,
                'title' => (string) $row->title,
                'organization' => (string) $row->organization,
                'status' => $status->value,
                'status_label' => $status->label(),
                'started_on' => substr((string) $row->started_on, 0, 10),
                'closed_at' => $row->closed_at === null ? null : CarbonImmutable::parse((string) $row->closed_at)->toIso8601String(),
            ] + $progress;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Stocktake $stocktake): array
    {
        $pic = $this->picRooms($stocktake);
        $seeAll = $this->authorization->allows(InventoryAccess::VIEW, $stocktake->organization_id);
        $rooms = [];

        foreach (DB::table('inv_stocktake_rooms as r')->leftJoin('memberships as m', 'm.id', '=', 'r.done_by')->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('r.stocktake_id', $stocktake->id)->when(! $seeAll, fn (Builder $q) => $q->whereIn('r.location_id', $pic))
            ->get(['r.location_id', 'r.done_at', 'p.name as done_by']) as $room) {
            $counts = DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->where('room_id', $room->location_id)
                ->selectRaw("count(*) as total, count(*) filter (where result <> 'BELUM') as checked, count(*) filter (where result = 'TIDAK_ADA') as missing")->first();
            $rooms[] = [
                'id' => (string) $room->location_id,
                'name' => $this->assets->path((string) $room->location_id),
                'total' => (int) ($counts->total ?? 0),
                'checked' => (int) ($counts->checked ?? 0),
                'missing' => (int) ($counts->missing ?? 0),
                'found_here' => DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->where('found_room_id', $room->location_id)->count(),
                'done' => $room->done_at !== null,
                'done_by' => $room->done_by === null ? null : (string) $room->done_by,
                'can_fill' => $stocktake->status === StocktakeStatus::Running && ($this->canManage($stocktake) || in_array((string) $room->location_id, $pic, true)),
            ];
        }

        usort($rooms, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $status = $stocktake->status;
        $row = DB::table('inv_stocktakes as s')->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->leftJoin('memberships as mc', 'mc.id', '=', 's.created_by')->leftJoin('persons as pc', 'pc.id', '=', 'mc.person_id')
            ->leftJoin('memberships as mx', 'mx.id', '=', 's.closed_by')->leftJoin('persons as px', 'px.id', '=', 'mx.person_id')
            ->leftJoin('inv_writeoffs as w', 'w.id', '=', 's.writeoff_id')
            ->where('s.id', $stocktake->id)->first(['o.name as organization', 'pc.name as creator', 'px.name as closer', 'w.number as writeoff_number']);

        return [
            'id' => $stocktake->id,
            'number' => $stocktake->number,
            'title' => $stocktake->title,
            'organization' => (string) ($row->organization ?? ''),
            'status' => $status->value,
            'status_label' => $status->label(),
            'started_on' => $stocktake->started_on->toDateString(),
            'creator' => $row?->creator === null ? null : (string) $row->creator,
            'closer' => $row?->closer === null ? null : (string) $row->closer,
            'closed_at' => $stocktake->closed_at?->toIso8601String(),
            'cancel_reason' => $stocktake->cancel_reason,
            'summary' => $stocktake->summary,
            'writeoff_id' => $stocktake->writeoff_id,
            'writeoff_number' => $row?->writeoff_number === null ? null : (string) $row->writeoff_number,
            'rooms' => $rooms,
            'review' => $status === StocktakeStatus::Running && $seeAll ? $this->review($stocktake) : null,
            'findings' => $status === StocktakeStatus::Closed && $seeAll ? $this->findings($stocktake) : [],
        ] + $this->progress($stocktake->id);
    }

    /**
     * Lembar satu ruangan: barang yang seharusnya di sini, barang dari ruangan lain yang ditemukan di sini, dan barang
     * per unit lembaga sesi yang ada di ruangan ini tetapi tidak dihitung (dipinjam/dirawat).
     *
     * @return array{items: list<SheetItem>, found: list<SheetItem>, excluded: list<array{code: string, name: string, status_label: string}>}
     */
    public function sheet(Stocktake $stocktake, string $roomId): array
    {
        $organizations = $this->tree->descendantIds($stocktake->tenant_id, $stocktake->organization_id);
        $excluded = [];

        foreach (DB::table('inv_assets')->where('tenant_id', $stocktake->tenant_id)->whereIn('organization_id', $organizations)->where('location_id', $roomId)
            ->whereIn('status', [AssetStatus::Loaned->value, AssetStatus::InRepair->value])->orderBy('code')->get(['code', 'name', 'status']) as $row) {
            $excluded[] = ['code' => (string) $row->code, 'name' => (string) $row->name, 'status_label' => AssetStatus::from((string) $row->status)->label()];
        }

        return [
            'items' => $this->items($this->itemQuery($stocktake)->where('i.room_id', $roomId)),
            'found' => $this->items($this->itemQuery($stocktake)->where('i.found_room_id', $roomId)),
            'excluded' => $excluded,
        ];
    }

    /**
     * Cari barang sesi (semua ruangan) menurut kode/nama, atau token QR (dipakai IV-8b).
     *
     * @return list<SheetItem>
     */
    public function search(Stocktake $stocktake, string $term): array
    {
        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $this->items($this->itemQuery($stocktake)->where(fn (Builder $match) => $match
            ->whereRaw('lower(a.code) like ?', [$like])->orWhereRaw('lower(a.name) like ?', [$like]))->limit(20));
    }

    /**
     * Satu barang sesi dari token QR label, atau null bila bukan barang sesi ini (IV-8b).
     *
     * @return SheetItem|null
     */
    public function byToken(Stocktake $stocktake, string $token): ?array
    {
        return $this->items($this->itemQuery($stocktake)->where('a.verify_token', $token)->limit(1))[0] ?? null;
    }

    /** Sesi berjalan di lembaga yang boleh dikelola pengguna (kartu Beranda petugas, PRD-013 §12.5). */
    public function runningCount(string $tenantId): int
    {
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        return $nodes === [] ? 0 : DB::table('inv_stocktakes')->where('tenant_id', $tenantId)->where('status', StocktakeStatus::Running->value)->whereIn('organization_id', $nodes)->count();
    }

    /**
     * Lembar ruangan PIC yang belum ditandai Selesai dihitung di sesi berjalan (kartu Beranda PIC, PRD-013 §12.5).
     *
     * @return list<array{stocktake_id: string, room_id: string}>
     */
    public function picPendingRooms(string $tenantId): array
    {
        $rooms = $this->assets->picRoomIds();

        if ($rooms === []) {
            return [];
        }

        $result = [];
        $rows = DB::table('inv_stocktake_rooms as r')->join('inv_stocktakes as s', 's.id', '=', 'r.stocktake_id')
            ->where('s.tenant_id', $tenantId)->where('s.status', StocktakeStatus::Running->value)
            ->whereIn('r.location_id', $rooms)->whereNull('r.done_at')
            ->orderBy('s.started_on')->get(['r.stocktake_id', 'r.location_id']);

        foreach ($rows as $row) {
            $result[] = ['stocktake_id' => (string) $row->stocktake_id, 'room_id' => (string) $row->location_id];
        }

        return $result;
    }

    /**
     * Satu baris lembar menurut id isian.
     *
     * @return SheetItem|null
     */
    public function item(Stocktake $stocktake, string $itemId): ?array
    {
        return $this->items($this->itemQuery($stocktake)->where('i.id', $itemId)->limit(1))[0] ?? null;
    }

    /**
     * @return array{rooms: int, rooms_done: int, items: int, checked: int}
     */
    private function progress(string $stocktakeId): array
    {
        $rooms = DB::table('inv_stocktake_rooms')->where('stocktake_id', $stocktakeId)->selectRaw('count(*) as total, count(done_at) as done')->first();
        $items = DB::table('inv_stocktake_items')->where('stocktake_id', $stocktakeId)->selectRaw("count(*) as total, count(*) filter (where result <> 'BELUM') as checked")->first();

        return ['rooms' => (int) ($rooms->total ?? 0), 'rooms_done' => (int) ($rooms->done ?? 0), 'items' => (int) ($items->total ?? 0), 'checked' => (int) ($items->checked ?? 0)];
    }

    /**
     * Ringkasan sebelum ditutup (perkiraan; penerapan sebenarnya menilai ulang di dalam transaksi).
     *
     * @return array{present: int, elsewhere: int, missing: int, pending: int, differs: int}
     */
    private function review(Stocktake $stocktake): array
    {
        $row = DB::table('inv_stocktake_items')->where('stocktake_id', $stocktake->id)->selectRaw("
            count(*) filter (where result = 'ADA') as present,
            count(*) filter (where result = 'DI_RUANG_LAIN') as elsewhere,
            count(*) filter (where result = 'TIDAK_ADA') as missing,
            count(*) filter (where result = 'BELUM') as pending,
            count(*) filter (where result in ('ADA', 'DI_RUANG_LAIN') and (counted_good <> expected_good or counted_minor <> expected_minor or counted_major <> expected_major)) as differs
        ")->first();

        return [
            'present' => (int) ($row->present ?? 0),
            'elsewhere' => (int) ($row->elsewhere ?? 0),
            'missing' => (int) ($row->missing ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'differs' => (int) ($row->differs ?? 0),
        ];
    }

    /**
     * Barang dengan temuan sesudah sesi ditutup (selain Sesuai & Belum dicek).
     *
     * @return list<SheetItem>
     */
    private function findings(Stocktake $stocktake): array
    {
        return $this->items($this->itemQuery($stocktake)->whereNotIn('i.outcome', ['SESUAI', 'BELUM_DICEK'])->limit(500));
    }

    private function itemQuery(Stocktake $stocktake): Builder
    {
        return DB::table('inv_stocktake_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.stocktake_id', $stocktake->id)->orderBy('a.code')
            ->select(['i.id', 'i.asset_id', 'i.room_id', 'i.expected_good', 'i.expected_minor', 'i.expected_major', 'i.result', 'i.found_room_id', 'i.counted_good', 'i.counted_minor', 'i.counted_major', 'i.note', 'i.by_qr', 'i.outcome', 'a.code', 'a.name', 'a.tracking']);
    }

    /**
     * @return list<SheetItem>
     */
    private function items(Builder $query): array
    {
        $result = [];

        foreach ($query->get() as $row) {
            $status = StocktakeResult::from((string) $row->result);
            $result[] = [
                'id' => (string) $row->id,
                'asset_id' => (string) $row->asset_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'tracking' => (string) $row->tracking,
                'room_id' => (string) $row->room_id,
                'room' => $this->assets->path((string) $row->room_id),
                'expected' => ['good' => (int) $row->expected_good, 'minor' => (int) $row->expected_minor, 'major' => (int) $row->expected_major],
                'result' => $status->value,
                'result_label' => $row->outcome === null ? $status->label() : ManageStocktakes::outcomeLabel((string) $row->outcome, $status),
                'found_room_id' => $row->found_room_id === null ? null : (string) $row->found_room_id,
                'counted' => $row->counted_good === null ? null : ['good' => (int) $row->counted_good, 'minor' => (int) $row->counted_minor, 'major' => (int) $row->counted_major],
                'note' => $row->note === null ? null : (string) $row->note,
                'by_qr' => (bool) $row->by_qr,
                'outcome' => $row->outcome === null ? null : (string) $row->outcome,
            ];
        }

        return $result;
    }
}
