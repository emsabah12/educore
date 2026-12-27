<?php

namespace Modules\Inventory\Application\Report;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;

/**
 * Kartu Inventaris Ruangan (KIR, PRD-013 §13.5, IV-9b): daftar barang dimiliki per ruangan untuk dicetak & ditempel,
 * tanpa nilai rupiah. Ruangan yang boleh dicetak: ruangan di pohon lokasi lembaga yang boleh dilihat, ruangan yang
 * berisi barang yang boleh dilihat, atau ruangan yang di-PIC-i. Isi kartu = barang yang boleh dilihat pencetak.
 *
 * @phpstan-type RoomOption array{id: string, name: string, path: string, building_id: string, building: string, items: int, codes: int, pic: string|null}
 * @phpstan-type CardItem array{code: string, name: string, brand_model: string|null, year: int, quantity: int, good: int, minor: int, major: int, note: string}
 * @phpstan-type Card array{id: string, name: string, path: string, owner: string, pic: string|null, codes: int, items: int, rows: list<CardItem>}
 * @phpstan-type GovRow array{name: string, brand_model: string|null, serial: string|null, size: string|null, material: string|null, year: int, quantity: int, unit_value: int|null, total: int|null, good: int, minor: int, major: int, note: string}
 * @phpstan-type GovCard array{id: string, path: string, owner: string, profile: array<string, mixed>, rows: list<GovRow>, items: int, total: int, unvalued: int}
 */
final class RoomCards
{
    /** Ruangan paling banyak sekali cetak (§13.5). */
    public const MAX_ROOMS = 50;

    /** @var array<string, array{id: string, name: string}> */
    private array $buildings = [];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AssetDirectory $assets,
        private readonly PrintProfiles $profiles,
    ) {}

    /**
     * Ruangan yang boleh dicetak KIR-nya, urut jalur lokasi.
     *
     * @return list<RoomOption>
     */
    public function rooms(string $tenantId): array
    {
        $ids = $this->allowedRoomIds($tenantId);

        if ($ids === []) {
            return [];
        }

        $counts = [];

        foreach ($this->ownedVisible()->whereIn('location_id', $ids)->toBase()
            ->selectRaw('location_id, count(*) as codes, coalesce(sum(qty_good + qty_minor + qty_major), 0) as items')
            ->groupBy('location_id')->get() as $row) {
            $counts[(string) $row->location_id] = ['codes' => (int) $row->codes, 'items' => (int) $row->items];
        }

        $rooms = DB::table('inv_locations')->whereIn('id', $ids)->get(['id', 'name']);
        $pics = $this->assets->activePics($ids);
        $result = [];

        foreach ($rooms as $room) {
            $id = (string) $room->id;
            $path = $this->assets->path($id);
            $building = $this->building($id);
            $result[] = [
                'id' => $id,
                'name' => (string) $room->name,
                'path' => $path,
                'building_id' => $building['id'],
                'building' => $building['name'],
                'items' => $counts[$id]['items'] ?? 0,
                'codes' => $counts[$id]['codes'] ?? 0,
                'pic' => $pics[$id] ?? null,
            ];
        }

        usort($result, fn (array $a, array $b): int => strnatcasecmp($a['path'], $b['path']));

        return $result;
    }

    /**
     * Semua ruangan yang diminta boleh dicetak?
     *
     * @param  list<string>  $roomIds
     */
    public function allows(string $tenantId, array $roomIds): bool
    {
        return $roomIds !== [] && array_diff($roomIds, $this->allowedRoomIds($tenantId)) === [];
    }

    /**
     * Isi kartu per ruangan, urut seperti permintaan.
     *
     * @param  list<string>  $roomIds
     * @return list<Card>
     */
    public function cards(array $roomIds): array
    {
        $rooms = DB::table('inv_locations as l')->leftJoin('organizations as o', 'o.id', '=', 'l.organization_id')
            ->whereIn('l.id', $roomIds)->get(['l.id', 'l.name', 'o.name as owner'])->keyBy('id');
        $pics = $this->assets->activePics($roomIds);
        $categories = DB::table('inv_categories')->pluck('name', 'id')->all();
        $assets = $this->ownedVisible()->whereIn('location_id', $roomIds)->get()->groupBy('location_id');
        $cards = [];

        foreach ($roomIds as $roomId) {
            $room = $rooms->get($roomId);

            if ($room === null) {
                continue;
            }

            /** @var list<Asset> $items */
            $items = array_values(($assets->get($roomId) ?? collect())->all());
            usort($items, fn (Asset $a, Asset $b): int => strnatcasecmp((string) ($categories[$a->category_id] ?? ''), (string) ($categories[$b->category_id] ?? '')) ?: strcmp($a->code, $b->code));
            $rows = array_map(fn (Asset $asset): array => [
                'code' => $asset->code,
                'name' => $asset->name,
                'brand_model' => $asset->brand_model,
                'year' => (int) $asset->acquired_on->format('Y'),
                'quantity' => $asset->quantity(),
                'good' => $asset->qty_good,
                'minor' => $asset->qty_minor,
                'major' => $asset->qty_major,
                'note' => self::note($asset),
            ], $items);

            $cards[] = [
                'id' => $roomId,
                'name' => (string) $room->name,
                'path' => $this->assets->path($roomId),
                'owner' => (string) ($room->owner ?? '—'),
                'pic' => $pics[$roomId] ?? null,
                'codes' => count($rows),
                'items' => array_sum(array_column($rows, 'quantity')),
                'rows' => $rows,
            ];
        }

        return $cards;
    }

    /**
     * KIR format pemerintah (PRD-013 §21.4, OD-IV-73): per ruangan, dengan nilai perolehan, ukuran/bahan, B/KB/RB, dan
     * identitas cetak lembaga pemilik pohon lokasi (§21.3). Aset per unit yang identik (kategori, nama, merek/model,
     * ukuran, bahan, tahun masuk, nilai satuan, sumber dana) digabung satu baris; kolektif satu baris per kode.
     *
     * @param  list<string>  $roomIds
     * @return list<GovCard>
     */
    public function governmentCards(string $tenantId, array $roomIds): array
    {
        $rooms = DB::table('inv_locations as l')->leftJoin('organizations as o', 'o.id', '=', 'l.organization_id')
            ->whereIn('l.id', $roomIds)->get(['l.id', 'l.organization_id', 'o.name as owner'])->keyBy('id');
        $categories = DB::table('inv_categories')->pluck('name', 'id')->all();
        $funds = DB::table('inv_fund_sources')->where('tenant_id', $tenantId)->pluck('name', 'id')->all();
        $assets = $this->ownedVisible()->whereIn('location_id', $roomIds)->get()->groupBy('location_id');
        /** @var array<string, array<string, mixed>> $profiles */
        $profiles = [];
        $cards = [];

        foreach ($roomIds as $roomId) {
            $room = $rooms->get($roomId);

            if ($room === null) {
                continue;
            }

            /** @var list<Asset> $items */
            $items = array_values(($assets->get($roomId) ?? collect())->all());
            usort($items, fn (Asset $a, Asset $b): int => strnatcasecmp((string) ($categories[$a->category_id] ?? ''), (string) ($categories[$b->category_id] ?? ''))
                ?: strnatcasecmp($a->name, $b->name) ?: strcmp($a->code, $b->code));

            /** @var array<string, array{row: GovRow, statuses: list<string>, serials: list<string|null>}> $groups */
            $groups = [];

            foreach ($items as $asset) {
                $fund = $asset->fund_source_id === null ? '' : (string) ($funds[$asset->fund_source_id] ?? '');
                $year = (int) $asset->acquired_on->format('Y');
                $key = $asset->tracking === AssetTracking::Unit
                    ? implode("\x1f", ['U', $asset->category_id, mb_strtolower(trim($asset->name)), mb_strtolower((string) $asset->brand_model), mb_strtolower((string) $asset->size), mb_strtolower((string) $asset->material), $year, (string) $asset->unit_value, $fund])
                    : 'K'.$asset->id;
                $groups[$key] ??= ['row' => [
                    'name' => $asset->name,
                    'brand_model' => $asset->brand_model,
                    'serial' => null,
                    'size' => $asset->size,
                    'material' => $asset->material,
                    'year' => $year,
                    'quantity' => 0,
                    'unit_value' => $asset->unit_value,
                    'total' => null,
                    'good' => 0,
                    'minor' => 0,
                    'major' => 0,
                    'note' => $fund,
                ], 'statuses' => [], 'serials' => []];
                $groups[$key]['row']['quantity'] += $asset->quantity();
                $groups[$key]['row']['good'] += $asset->qty_good;
                $groups[$key]['row']['minor'] += $asset->qty_minor;
                $groups[$key]['row']['major'] += $asset->qty_major;
                $groups[$key]['serials'][] = $asset->serial_number;
                $status = self::note($asset);

                if ($status !== '') {
                    $groups[$key]['statuses'][] = $status;
                }
            }

            $rows = [];
            $total = 0;
            $unvalued = 0;

            foreach ($groups as $group) {
                $row = $group['row'];

                if ($row['quantity'] === 1 && count($group['serials']) === 1) {
                    $row['serial'] = $group['serials'][0];
                }

                // Kolektif: keterangan apa adanya ("2 dipinjam"). Gabungan unit: dihitung ("2 dipinjam"), satu unit: "Dipinjam".
                if (count($group['serials']) === 1) {
                    $status = implode(', ', $group['statuses']);
                } else {
                    $counted = array_count_values($group['statuses']);
                    $status = implode(', ', array_map(fn (string $label, int $count): string => $count.' '.mb_strtolower($label), array_keys($counted), $counted));
                }
                $row['note'] = implode(' · ', array_filter([$row['note'], $status]));

                if ($row['unit_value'] === null) {
                    $unvalued += $row['quantity'];
                } else {
                    $row['total'] = $row['unit_value'] * $row['quantity'];
                    $total += $row['total'];
                }

                $rows[] = $row;
            }

            $ownerId = (string) $room->organization_id;
            $profiles[$ownerId] ??= $this->profiles->effective($tenantId, $ownerId)['profile'];

            $cards[] = [
                'id' => $roomId,
                'path' => $this->assets->path($roomId),
                'owner' => (string) ($room->owner ?? '—'),
                'profile' => $profiles[$ownerId],
                'rows' => $rows,
                'items' => array_sum(array_column($rows, 'quantity')),
                'total' => $total,
                'unvalued' => $unvalued,
            ];
        }

        return $cards;
    }

    /** Keterangan keadaan barang yang tidak sedang di ruangan seluruhnya ("2 dipinjam", "Dalam perbaikan"). */
    public static function note(Asset $asset): string
    {
        if ($asset->tracking === AssetTracking::Unit) {
            return match ($asset->status) {
                AssetStatus::Loaned => 'Dipinjam',
                AssetStatus::InRepair => 'Dalam perbaikan',
                AssetStatus::PendingWriteoff => 'Diajukan dihapus',
                AssetStatus::PendingTransfer => 'Diajukan pindah',
                default => '',
            };
        }

        return implode(', ', array_filter([
            $asset->qty_loaned > 0 ? $asset->qty_loaned.' dipinjam' : null,
            $asset->repairQuantity() > 0 ? $asset->repairQuantity().' diperbaiki' : null,
            $asset->writeoffQuantity() > 0 ? $asset->writeoffQuantity().' diajukan dihapus' : null,
            $asset->transferQuantity() > 0 ? $asset->transferQuantity().' diajukan pindah' : null,
        ]));
    }

    /**
     * @return Builder<Asset>
     */
    private function ownedVisible(): Builder
    {
        return $this->assets->visible()->whereIn('status', array_map(fn (AssetStatus $status): string => $status->value, AssetReports::OWNED));
    }

    /**
     * Ruangan aktif di pohon lokasi lembaga yang boleh dilihat, ruangan berisi barang yang boleh dilihat, dan ruangan
     * yang di-PIC-i.
     *
     * @return list<string>
     */
    private function allowedRoomIds(string $tenantId): array
    {
        $nodes = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $owned = $nodes === [] ? [] : DB::table('inv_locations')->where('tenant_id', $tenantId)->where('level', 'RUANGAN')
            ->where('is_active', true)->whereIn('organization_id', $nodes)->pluck('id')->all();
        $withAssets = $this->ownedVisible()->toBase()->distinct()->pluck('location_id')->all();

        return array_values(array_unique(array_map('strval', [...$owned, ...$withAssets, ...$this->assets->picRoomIds()])));
    }

    /**
     * Gedung tempat ruangan berada.
     *
     * @return array{id: string, name: string}
     */
    private function building(string $roomId): array
    {
        if (isset($this->buildings[$roomId])) {
            return $this->buildings[$roomId];
        }

        $current = DB::table('inv_locations')->where('id', $roomId)->first(['id', 'parent_id', 'name']);

        while ($current !== null && $current->parent_id !== null) {
            $current = DB::table('inv_locations')->where('id', $current->parent_id)->first(['id', 'parent_id', 'name']);
        }

        return $this->buildings[$roomId] = $current === null ? ['id' => $roomId, 'name' => '—'] : ['id' => (string) $current->id, 'name' => (string) $current->name];
    }
}
