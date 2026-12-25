<?php

namespace Modules\Inventory\Application\Dormitory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Inventory\Application\Report\AssetReports;
use Modules\Inventory\Application\Report\RoomCards;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Location\Location;
use stdClass;

/**
 * Bacaan lembar cek kamar asrama (PRD-013 IV-10b §14.4): isi lembar, riwayat pemeriksaan, detail, dan kamar wali kamar
 * yang belum dicek.
 *
 * @phpstan-type Counts array{good: int, minor: int, major: int}
 * @phpstan-type SheetRow array{id: string, code: string, name: string, category: string, tracking: string, total: int, checkable: Counts, locked: int, note: string, token: string}
 * @phpstan-type CheckSummary array{id: string, checked_on: string, checker: string|null, item_count: int, problem_units: int, missing_units: int, note: string|null, writeoff_id: string|null}
 */
final class RoomCheckDirectory
{
    /** Kartu Beranda wali kamar: kamar yang belum dicek selama ini (hari). */
    public const REMIND_AFTER_DAYS = 30;

    public const HISTORY_LIMIT = 20;

    public function __construct(private readonly DormitoryFacilities $facilities) {}

    /**
     * Jumlah per kondisi yang bisa dicek: yang tidak sedang dipinjam, dirawat, atau diajukan dihapus. Per unit yang
     * sedang terkunci tidak bisa dicek sama sekali.
     *
     * @return Counts
     */
    public static function checkable(Asset $asset): array
    {
        if ($asset->tracking === AssetTracking::Unit) {
            return $asset->status === AssetStatus::Active
                ? ['good' => $asset->qty_good, 'minor' => $asset->qty_minor, 'major' => $asset->qty_major]
                : ['good' => 0, 'minor' => 0, 'major' => 0];
        }

        return [
            'good' => max(0, $asset->qty_good - $asset->qty_loaned - $asset->qty_repair_good - $asset->qty_writeoff_good),
            'minor' => max(0, $asset->qty_minor - $asset->qty_repair_minor - $asset->qty_writeoff_minor),
            'major' => max(0, $asset->qty_major - $asset->qty_repair_major - $asset->qty_writeoff_major),
        ];
    }

    /**
     * Penanda keadaan aset saat lembar dibuka; dicocokkan lagi saat simpan.
     *
     * @param  Counts  $checkable
     */
    public static function token(array $checkable): string
    {
        return "{$checkable['good']}-{$checkable['minor']}-{$checkable['major']}";
    }

    /**
     * Aset dimiliki di ruangan, urut kategori lalu kode.
     *
     * @return list<SheetRow>
     */
    public function sheet(Location $location): array
    {
        $rows = [];

        foreach (Asset::query()->withoutGlobalScope('tenant')
            ->join('inv_categories as c', 'c.id', '=', 'inv_assets.category_id')
            ->where('inv_assets.tenant_id', $location->tenant_id)
            ->where('inv_assets.location_id', $location->id)
            ->whereIn('inv_assets.status', array_map(fn (AssetStatus $status): string => $status->value, AssetReports::OWNED))
            ->orderBy('c.name')->orderBy('inv_assets.code')
            ->get(['inv_assets.*', 'c.name as category_name']) as $asset) {
            $checkable = self::checkable($asset);
            $total = $asset->qty_good + $asset->qty_minor + $asset->qty_major;
            $rows[] = [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'category' => (string) $asset->getAttribute('category_name'),
                'tracking' => $asset->tracking->value,
                'total' => $total,
                'checkable' => $checkable,
                'locked' => $total - array_sum($checkable),
                'note' => RoomCards::note($asset),
                'token' => self::token($checkable),
            ];
        }

        return $rows;
    }

    /**
     * Riwayat pemeriksaan ruangan, terbaru dulu.
     *
     * @return list<CheckSummary>
     */
    public function history(string $locationId, int $limit = self::HISTORY_LIMIT): array
    {
        $rows = [];

        foreach (DB::table('inv_room_checks as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.checked_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('c.location_id', $locationId)
            ->orderByDesc('c.checked_on')->orderByDesc('c.created_at')
            ->limit($limit)
            ->get(['c.*', 'p.name as checker']) as $row) {
            $rows[] = self::summary($row);
        }

        return $rows;
    }

    /**
     * Pemeriksaan terakhir per ruangan.
     *
     * @param  list<string>  $locationIds
     * @return array<string, CheckSummary>
     */
    public function latest(array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('inv_room_checks as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.checked_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('c.location_id', $locationIds)
            ->orderBy('c.checked_on')->orderBy('c.created_at')
            ->get(['c.*', 'p.name as checker']) as $row) {
            $result[(string) $row->location_id] = self::summary($row);
        }

        return $result;
    }

    /**
     * Detail satu pemeriksaan.
     *
     * @return array{check: CheckSummary, location_id: string, organization_id: string, dormitory_room_id: string|null, checked_by: string, items: list<array{asset_id: string, code: string, name: string, tracking: string, before: Counts, after: Counts, missing: Counts}>}|null
     */
    public function detail(string $tenantId, string $checkId): ?array
    {
        $row = DB::table('inv_room_checks as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.checked_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('c.tenant_id', $tenantId)->where('c.id', $checkId)
            ->first(['c.*', 'p.name as checker']);

        if ($row === null) {
            return null;
        }

        $items = [];

        foreach (DB::table('inv_room_check_items as i')->join('inv_assets as a', 'a.id', '=', 'i.asset_id')
            ->where('i.check_id', $checkId)->orderBy('a.code')
            ->get(['i.*', 'a.code', 'a.name', 'a.tracking']) as $item) {
            $items[] = [
                'asset_id' => (string) $item->asset_id,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'tracking' => (string) $item->tracking,
                'before' => ['good' => (int) $item->before_good, 'minor' => (int) $item->before_minor, 'major' => (int) $item->before_major],
                'after' => ['good' => (int) $item->after_good, 'minor' => (int) $item->after_minor, 'major' => (int) $item->after_major],
                'missing' => ['good' => (int) $item->missing_good, 'minor' => (int) $item->missing_minor, 'major' => (int) $item->missing_major],
            ];
        }

        return [
            'check' => self::summary($row),
            'location_id' => (string) $row->location_id,
            'organization_id' => (string) $row->organization_id,
            'dormitory_room_id' => $row->dormitory_room_id === null ? null : (string) $row->dormitory_room_id,
            'checked_by' => (string) $row->checked_by,
            'items' => $items,
        ];
    }

    /**
     * Kamar asrama (sudah disatukan & tertaut) yang diwalikan anggota ini dan belum dicek dalam 30 hari terakhir.
     *
     * @return list<array{room_id: string, code: string}>
     */
    public function supervisorPending(string $tenantId, string $membershipId): array
    {
        $roomIds = $this->facilities->supervisedRoomIds($tenantId, $membershipId);

        if ($roomIds === []) {
            return [];
        }

        $rooms = array_filter($this->facilities->rooms($tenantId, $roomIds), fn (array $room): bool => $room['unified']);
        $locations = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
            ->whereIn('dormitory_room_id', array_keys($rooms))->where('is_active', true)->get();
        $since = CarbonImmutable::parse(BusinessClock::todayString(), BusinessClock::timezone())->subDays(self::REMIND_AFTER_DAYS - 1)->toDateString();
        $checked = array_flip(array_map('strval', DB::table('inv_room_checks')->whereIn('location_id', $locations->pluck('id')->all())
            ->where('checked_on', '>=', $since)->distinct()->pluck('location_id')->all()));
        $result = [];

        foreach ($locations as $location) {
            if (! isset($checked[$location->id])) {
                $roomId = (string) $location->dormitory_room_id;
                $result[] = ['room_id' => $roomId, 'code' => $rooms[$roomId]['code']];
            }
        }

        return $result;
    }

    /**
     * @return CheckSummary
     */
    private static function summary(stdClass $row): array
    {
        return [
            'id' => (string) $row->id,
            'checked_on' => (string) $row->checked_on,
            'checker' => $row->checker === null ? null : (string) $row->checker,
            'item_count' => (int) $row->item_count,
            'problem_units' => (int) $row->problem_units,
            'missing_units' => (int) $row->missing_units,
            'note' => $row->note === null ? null : (string) $row->note,
            'writeoff_id' => $row->writeoff_id === null ? null : (string) $row->writeoff_id,
        ];
    }
}
