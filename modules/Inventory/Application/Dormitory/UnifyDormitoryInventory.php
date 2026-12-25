<?php

namespace Modules\Inventory\Application\Dormitory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Dormitory\Contracts\DormitoryInventoryUnavailable;
use Modules\Dormitory\Contracts\DormitoryRoomInventory;
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Writeoff\ManageWriteoffs;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Writeoff\Writeoff;

/**
 * Pindahkan inventaris kamar asrama DM-12 ke Sarpras (PRD-013 IV-10 §14.3, OD-IV-47). Hak akses dicek controller
 * (`inventory.items.manage` di lembaga pemilik asrama).
 *
 * Per barang DM-12: aset di ruangan tertaut (jumlah Baik+RR+RB; 1 → per unit, ≥ 2 → kolektif), sumber Inventarisasi
 * awal, tanggal masuk = tanggal barang dicatat di DM-12. Jumlah Hilang → aset terpisah (kondisi Baik) yang langsung
 * diajukan penghapusan alasan Hilang (maks. 50 per pengajuan). Sesudahnya asrama ditandai disatukan (DM-12 baca saja).
 * Semua dalam satu transaksi.
 *
 * @phpstan-import-type DormitoryRow from DormitoryFacilities
 * @phpstan-import-type ItemRow from DormitoryRoomInventory
 *
 * @phpstan-type PreviewRow array{id: string, room_id: string, room: string, location: string|null, name: string, code: string|null, good: int, minor: int, major: int, lost: int, problem: string|null}
 * @phpstan-type Preview array{rows: list<PreviewRow>, missing_rooms: list<string>, too_many: bool}
 */
final class UnifyDormitoryInventory
{
    public const MAX_ITEMS = 1000;

    public function __construct(
        private readonly DormitoryFacilities $facilities,
        private readonly DormitoryRoomInventory $inventory,
        private readonly AssetCodes $codes,
        private readonly AssetHistory $history,
        private readonly AssetPlacement $placement,
        private readonly ManageWriteoffs $writeoffs,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  DormitoryRow  $dormitory
     * @return Preview
     */
    public function preview(string $tenantId, array $dormitory): array
    {
        $items = $this->inventory->activeItems($tenantId, $dormitory['id']);
        $rooms = $this->facilities->rooms($tenantId, array_values(array_unique(array_column($items, 'room_id'))));
        $locations = $this->locations($tenantId, array_keys($rooms));
        $rows = [];
        $missing = [];

        foreach ($items as $item) {
            $room = $rooms[$item['room_id']] ?? null;
            $roomLabel = $room === null ? '?' : "{$room['building']} › {$room['code']}";
            $location = $locations[$item['room_id']] ?? null;
            $problem = $this->locationProblem($location, $dormitory['organization_id']);

            if ($location === null && ! in_array($roomLabel, $missing, true)) {
                $missing[] = $roomLabel;
            }

            $rows[] = [
                'id' => $item['id'],
                'room_id' => $item['room_id'],
                'room' => $roomLabel,
                'location' => $location?->name,
                'name' => $item['name'],
                'code' => $item['code'],
                'good' => $item['good'],
                'minor' => $item['minor'],
                'major' => $item['major'],
                'lost' => $item['lost'],
                'problem' => $problem,
            ];
        }

        return ['rows' => $rows, 'missing_rooms' => $missing, 'too_many' => count($rows) > self::MAX_ITEMS];
    }

    /**
     * @param  DormitoryRow  $dormitory
     * @param  array<array-key, mixed>  $categories  id barang DM-12 → id kategori aset tetap
     * @return array{items: int, assets: int, lost_assets: int, writeoffs: list<string>}
     *
     * @throws InventoryException
     */
    public function save(string $tenantId, array $dormitory, array $categories, string $actorId): array
    {
        $owner = Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->find($dormitory['organization_id']);

        if (! $owner instanceof Organization) {
            throw InventoryException::make('form', 'Lembaga pemilik asrama tidak ditemukan.');
        }

        try {
            return DB::transaction(function () use ($tenantId, $dormitory, $categories, $actorId, $owner): array {
                $items = $this->inventory->lockActiveItems($tenantId, $dormitory['id']);

                if (count($items) > self::MAX_ITEMS) {
                    throw InventoryException::make('form', 'Paling banyak '.self::MAX_ITEMS.' barang per asrama. Kurangi dulu barang DM-12 yang sudah tidak ada.');
                }

                $wanted = array_column($items, 'id');
                $given = array_map('strval', array_keys(array_filter($categories, fn (mixed $value): bool => is_string($value) && $value !== '')));

                if (array_diff($given, $wanted) !== []) {
                    throw InventoryException::make('form', 'Daftar barang asrama berubah. Muat ulang halaman.');
                }

                if (array_diff($wanted, $given) !== []) {
                    throw InventoryException::make('form', 'Pilih kategori untuk semua barang.');
                }

                $categoryRows = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
                    ->whereIn('id', array_values(array_filter(array_map(fn (mixed $value): string => is_string($value) && Str::isUuid($value) ? $value : '', $categories))))
                    ->get()->keyBy('id');
                $locations = $this->locations($tenantId, array_values(array_unique(array_column($items, 'room_id'))));
                $codes = [];
                $lost = [];
                $assets = 0;

                foreach ($items as $item) {
                    $field = "categories.{$item['id']}";
                    $category = $categoryRows->get((string) $categories[$item['id']]);

                    if (! $category instanceof Category || $category->kind !== CategoryKind::Asset || ! $category->is_active) {
                        throw InventoryException::make($field, "Kategori untuk {$item['name']} harus kategori aset tetap yang aktif.");
                    }

                    $location = $locations[$item['room_id']] ?? null;

                    if (! $location instanceof Location) {
                        throw InventoryException::make('form', "Kamar barang {$item['name']} belum tertaut ke ruangan Sarpras.");
                    }

                    $this->placement->assertCanHost($location, $owner->id, 'form');
                    $created = [];
                    $kept = $item['good'] + $item['minor'] + $item['major'];

                    if ($kept > 0) {
                        $created[] = $this->create($tenantId, $owner, $category, $location, $item, ['good' => $item['good'], 'minor' => $item['minor'], 'major' => $item['major']], false, $actorId)->code;
                        $assets++;
                    }

                    if ($item['lost'] > 0) {
                        $asset = $this->create($tenantId, $owner, $category, $location, $item, ['good' => $item['lost'], 'minor' => 0, 'major' => 0], true, $actorId);
                        $created[] = $asset->code;
                        $lost[] = ['asset_id' => $asset->id, 'qty_good' => $item['lost'], 'qty_minor' => 0, 'qty_major' => 0];
                    }

                    $codes[$item['id']] = implode(', ', $created);
                }

                $writeoffs = [];

                foreach (array_chunk($lost, ManageWriteoffs::MAX_ITEMS) as $chunk) {
                    /** @var Writeoff $writeoff */
                    $writeoff = $this->writeoffs->submit($tenantId, $chunk, [
                        'reason' => 'HILANG',
                        'explanation' => "Tercatat hilang di inventaris kamar asrama {$dormitory['name']} sebelum disatukan ke Sarpras.",
                    ], $actorId);
                    $writeoffs[] = $writeoff->number;
                }

                $this->inventory->markUnified($tenantId, $dormitory['id'], $codes, $actorId);
                $this->audit->record(InventoryAuditAction::DORMITORY_INVENTORY_MOVED, InventoryAuditAction::SUBJECT_DORMITORY, $dormitory['id'], [
                    'asrama' => $dormitory['code'], 'barang' => count($items), 'aset' => $assets, 'aset_hilang' => count($lost), 'pengajuan_hilang' => count($writeoffs),
                ], organizationId: $owner->id, tenantId: $tenantId);

                return ['items' => count($items), 'assets' => $assets, 'lost_assets' => count($lost), 'writeoffs' => $writeoffs];
            });
        } catch (DormitoryInventoryUnavailable $exception) {
            throw InventoryException::make('form', $exception->getMessage().' Muat ulang halaman.');
        }
    }

    /**
     * Ruangan tertaut per kamar asrama.
     *
     * @param  list<string>  $roomIds
     * @return array<string, Location>
     */
    private function locations(string $tenantId, array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        $result = [];

        foreach (Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('dormitory_room_id', $roomIds)->get() as $location) {
            $result[(string) $location->dormitory_room_id] = $location;
        }

        return $result;
    }

    private function locationProblem(?Location $location, string $ownerId): ?string
    {
        if ($location === null) {
            return 'Kamar belum tertaut ke ruangan Sarpras.';
        }

        try {
            $this->placement->assertCanHost($location, $ownerId, 'form');
        } catch (InventoryException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * @param  ItemRow  $item
     * @param  array{good: int, minor: int, major: int}  $qty
     */
    private function create(string $tenantId, Organization $owner, Category $category, Location $location, array $item, array $qty, bool $lost, string $actorId): Asset
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $item['recorded_on']) ?: CarbonImmutable::today();
        $total = $qty['good'] + $qty['minor'] + $qty['major'];
        [$code] = $this->codes->reserve($tenantId, $owner->code, $category->code, $date->year, 1);
        $specification = trim(implode(' ', array_filter([
            $item['code'] === null ? null : "No. inventaris asrama: {$item['code']}.",
            $item['note'],
        ])));

        $asset = new Asset;
        $asset->fill([
            'tenant_id' => $tenantId,
            'organization_id' => $owner->id,
            'category_id' => $category->id,
            'location_id' => $location->id,
            'receipt_id' => null,
            'code' => $code,
            'name' => mb_substr($item['name'], 0, 150),
            'brand_model' => null,
            'serial_number' => null,
            'specification' => $specification === '' ? null : mb_substr($specification, 0, 1000),
            'tracking' => $total === 1 ? AssetTracking::Unit : AssetTracking::Collective,
            'qty_good' => $qty['good'],
            'qty_minor' => $qty['minor'],
            'qty_major' => $qty['major'],
            'status' => AssetStatus::Active,
            'acquisition_source' => AcquisitionSource::Initial,
            'acquired_on' => $date,
            'unit_value' => null,
            'document_number' => null,
        ]);
        $asset->save();

        $this->history->record($tenantId, $asset->id, AssetEventType::Imported, CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today(), [
            'ruangan' => $location->name,
            'catatan' => $lost ? 'dari inventaris kamar asrama (tercatat hilang)' : 'dari inventaris kamar asrama',
        ], $actorId);

        return $asset;
    }
}
