<?php

namespace Modules\Inventory\Application\Dormitory;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;

/**
 * Tautan pohon lokasi Sarpras ↔ asrama (PRD-013 IV-10 §14.2, OD-IV-46).
 *
 * "Buat lokasi dari asrama": gedung asrama aktif → gedung di pohon lembaga pemilik asrama, kamar aktif → ruangan
 * berjenis Kamar asrama langsung di bawah gedung itu. Kode sama yang belum tertaut → ditautkan; yang bentrok → Salah.
 * Bisa dijalankan ulang (yang sudah tertaut dilewati). Hak akses dicek controller (`inventory.items.manage` di lembaga
 * pemilik asrama).
 *
 * @phpstan-import-type DormitoryRow from DormitoryFacilities
 * @phpstan-import-type RoomRow from DormitoryFacilities
 *
 * @phpstan-type PlanRoom array{dm_id: string, dm_code: string, action: string, code: string, name: string, message: string|null, location_id: string|null}
 * @phpstan-type PlanBuilding array{dm_id: string, dm_code: string, action: string, code: string, name: string, message: string|null, location_id: string|null, rooms: list<PlanRoom>}
 * @phpstan-type Plan array{buildings: list<PlanBuilding>, errors: int, actions: int, linked: int}
 */
final class DormitoryLocations
{
    public const LINKED = 'TERTAUT';

    public const CREATE = 'BUAT';

    public const LINK = 'TAUTKAN';

    public const INVALID = 'SALAH';

    public function __construct(
        private readonly DormitoryFacilities $facilities,
        private readonly ManageLocations $locations,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Rencana per gedung & kamar aktif.
     *
     * @param  DormitoryRow  $dormitory
     * @return Plan
     */
    public function plan(string $tenantId, array $dormitory): array
    {
        $owner = $dormitory['organization_id'];
        $buildings = [];
        $errors = 0;
        $actions = 0;
        $linked = 0;

        foreach ($this->facilities->structure($tenantId, $dormitory['id']) as $building) {
            if (! $building['is_active']) {
                continue;
            }

            $plan = $this->buildingPlan($tenantId, $owner, $building['id'], $building['code'], $building['name']);
            $parent = $plan['location_id'] === null ? null : Location::query()->withoutGlobalScope('tenant')->find($plan['location_id']);
            $rooms = [];

            foreach ($building['rooms'] as $room) {
                if ($room['is_active']) {
                    $rooms[] = $this->roomPlan($tenantId, $plan, $parent, $room['id'], $room['code'], $room['name']);
                }
            }

            $plan['rooms'] = $rooms;
            $buildings[] = $plan;

            foreach ([$plan, ...$rooms] as $row) {
                match ($row['action']) {
                    self::INVALID => $errors++,
                    self::LINKED => $linked++,
                    default => $actions++,
                };
            }
        }

        return ['buildings' => $buildings, 'errors' => $errors, 'actions' => $actions, 'linked' => $linked];
    }

    /**
     * Simpan rencana: semua atau tidak sama sekali.
     *
     * @param  DormitoryRow  $dormitory
     * @return array{buildings_created: int, buildings_linked: int, rooms_created: int, rooms_linked: int}
     *
     * @throws InventoryException
     */
    public function save(string $tenantId, array $dormitory, string $actorId): array
    {
        try {
            return DB::transaction(function () use ($tenantId, $dormitory): array {
                // Kunci pohon pemilik (baris lembaga) supaya dua petugas tidak membuat gedung yang sama bersamaan.
                DB::table('organizations')->where('tenant_id', $tenantId)->where('id', $dormitory['organization_id'])->lockForUpdate()->first();
                $plan = $this->plan($tenantId, $dormitory);

                if ($plan['errors'] > 0) {
                    throw InventoryException::make('form', 'Masih ada baris Salah. Perbaiki kodenya di Asrama atau Sarpras dulu, lalu muat ulang.');
                }

                if ($plan['actions'] === 0) {
                    throw InventoryException::make('form', 'Semua gedung dan kamar aktif asrama ini sudah tertaut.');
                }

                $count = ['buildings_created' => 0, 'buildings_linked' => 0, 'rooms_created' => 0, 'rooms_linked' => 0];

                foreach ($plan['buildings'] as $building) {
                    $buildingId = $building['location_id'];

                    if ($building['action'] === self::CREATE) {
                        $buildingId = $this->locations->create($tenantId, $dormitory['organization_id'], null, LocationLevel::Building, $building['code'], $building['name'], null)->id;
                        $count['buildings_created']++;
                    } elseif ($building['action'] === self::LINK) {
                        $count['buildings_linked']++;
                    }

                    if ($building['action'] !== self::LINKED) {
                        DB::table('inv_locations')->where('id', $buildingId)->update(['dormitory_building_id' => $building['dm_id'], 'updated_at' => now()]);
                    }

                    foreach ($building['rooms'] as $room) {
                        $roomId = $room['location_id'];

                        if ($room['action'] === self::CREATE) {
                            $roomId = $this->locations->create($tenantId, $dormitory['organization_id'], $buildingId, LocationLevel::Room, $room['code'], $room['name'], RoomType::Bedroom)->id;
                            $count['rooms_created']++;
                        } elseif ($room['action'] === self::LINK) {
                            $count['rooms_linked']++;
                        }

                        if ($room['action'] !== self::LINKED) {
                            DB::table('inv_locations')->where('id', $roomId)->update(['dormitory_room_id' => $room['dm_id'], 'updated_at' => now()]);
                        }
                    }
                }

                $this->audit->record(InventoryAuditAction::DORMITORY_LOCATIONS_LINKED, InventoryAuditAction::SUBJECT_DORMITORY, $dormitory['id'], [
                    'asrama' => $dormitory['code'],
                    'gedung_dibuat' => $count['buildings_created'], 'gedung_ditautkan' => $count['buildings_linked'],
                    'kamar_dibuat' => $count['rooms_created'], 'kamar_ditautkan' => $count['rooms_linked'],
                ], organizationId: $dormitory['organization_id'], tenantId: $tenantId);

                return $count;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('form', 'Ada perubahan lokasi bersamaan. Muat ulang halaman lalu coba lagi.');
        }
    }

    /**
     * Kamar asrama yang bisa ditautkan ke ruangan ini: kamar aktif di asrama milik lembaga pemilik pohon, belum tertaut.
     *
     * @return list<array{value: string, label: string}>
     */
    public function linkOptions(Location $room): array
    {
        if ($room->level !== LocationLevel::Room || $room->room_type !== RoomType::Bedroom || $room->dormitory_room_id !== null) {
            return [];
        }

        $taken = array_flip(array_map('strval', DB::table('inv_locations')->where('tenant_id', $room->tenant_id)->whereNotNull('dormitory_room_id')->pluck('dormitory_room_id')->all()));
        $options = [];

        foreach ($this->facilities->dormitoriesOwnedBy($room->tenant_id, $room->organization_id) as $dormitory) {
            if (! $dormitory['is_active']) {
                continue;
            }

            foreach ($this->facilities->structure($room->tenant_id, $dormitory['id']) as $building) {
                foreach ($building['rooms'] as $candidate) {
                    if ($candidate['is_active'] && ! isset($taken[$candidate['id']])) {
                        $options[] = ['value' => $candidate['id'], 'label' => "{$dormitory['name']} › {$building['name']} › {$candidate['code']}"];
                    }
                }
            }
        }

        return $options;
    }

    /**
     * Tautkan ruangan Kamar asrama ke satu kamar asrama (panel ruangan).
     *
     * @throws InventoryException
     */
    public function link(Location $room, string $dormitoryRoomId): void
    {
        try {
            DB::transaction(function () use ($room, $dormitoryRoomId): void {
                $target = $this->lock($room);

                if ($target->level !== LocationLevel::Room || $target->room_type !== RoomType::Bedroom) {
                    throw InventoryException::make('dormitory_room_id', 'Hanya ruangan berjenis Kamar asrama yang bisa ditautkan.');
                }

                if ($target->dormitory_room_id !== null) {
                    throw InventoryException::make('dormitory_room_id', 'Ruangan ini sudah tertaut. Lepas tautannya dulu.');
                }

                if (! in_array($dormitoryRoomId, array_column($this->linkOptions($target), 'value'), true)) {
                    throw InventoryException::make('dormitory_room_id', 'Pilih kamar asrama aktif milik lembaga ini yang belum tertaut.');
                }

                $dmRoom = $this->facilities->rooms($target->tenant_id, [$dormitoryRoomId])[$dormitoryRoomId];
                DB::table('inv_locations')->where('id', $target->id)->update(['dormitory_room_id' => $dormitoryRoomId, 'updated_at' => now()]);
                $this->recordLink($target, 'tautkan', $dmRoom);
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('dormitory_room_id', 'Kamar asrama itu baru saja ditautkan ke ruangan lain. Muat ulang halaman.');
        }
    }

    /**
     * Lepas tautan. Ditolak bila asramanya sudah disatukan dan ruangan masih berisi aset aktif (barangnya berasal dari
     * kamar itu).
     *
     * @throws InventoryException
     */
    public function unlink(Location $room): void
    {
        DB::transaction(function () use ($room): void {
            $target = $this->lock($room);

            if ($target->dormitory_room_id === null) {
                throw InventoryException::make('form', 'Ruangan ini tidak tertaut ke kamar asrama.');
            }

            $dmRoom = $this->facilities->rooms($target->tenant_id, [$target->dormitory_room_id])[$target->dormitory_room_id] ?? null;
            $assets = DB::table('inv_assets')->where('location_id', $target->id)->whereIn('status', ['AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS'])->count();

            if ($dmRoom !== null && $dmRoom['unified'] && $assets > 0) {
                throw InventoryException::make('form', "Inventaris asrama ini sudah disatukan dan ruangan masih berisi {$assets} barang aktif, jadi tautannya tidak bisa dilepas.");
            }

            DB::table('inv_locations')->where('id', $target->id)->update(['dormitory_room_id' => null, 'updated_at' => now()]);
            $this->recordLink($target, 'lepas', $dmRoom);
        });
    }

    /**
     * @return PlanBuilding
     */
    private function buildingPlan(string $tenantId, string $owner, string $dmId, string $dmCode, string $dmName): array
    {
        $row = ['dm_id' => $dmId, 'dm_code' => $dmCode, 'action' => self::CREATE, 'code' => $dmCode, 'name' => $dmName, 'message' => null, 'location_id' => null, 'rooms' => []];
        $linked = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('dormitory_building_id', $dmId)->first();

        if ($linked instanceof Location) {
            return ['action' => self::LINKED, 'code' => $linked->code, 'name' => $linked->name, 'location_id' => $linked->id] + $row;
        }

        try {
            $code = ManageLocations::cleanCode($dmCode);
            $name = ManageLocations::cleanName($dmName);
        } catch (InventoryException $exception) {
            return ['action' => self::INVALID, 'message' => $exception->getMessage()] + $row;
        }

        $row = ['code' => $code, 'name' => $name] + $row;
        $existing = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('organization_id', $owner)
            ->whereNull('parent_id')->where('code', $code)->first();

        if (! $existing instanceof Location) {
            return $row;
        }

        if ($existing->dormitory_building_id !== null) {
            return ['action' => self::INVALID, 'message' => "Gedung {$code} di Sarpras sudah tertaut ke gedung asrama lain."] + $row;
        }

        if (! $existing->is_active) {
            return ['action' => self::INVALID, 'message' => "Gedung {$code} di Sarpras nonaktif. Aktifkan dulu."] + $row;
        }

        return ['action' => self::LINK, 'name' => $existing->name, 'location_id' => $existing->id] + $row;
    }

    /**
     * @param  PlanBuilding  $building
     * @return PlanRoom
     */
    private function roomPlan(string $tenantId, array $building, ?Location $parent, string $dmId, string $dmCode, ?string $dmName): array
    {
        $row = ['dm_id' => $dmId, 'dm_code' => $dmCode, 'action' => self::CREATE, 'code' => $dmCode, 'name' => $dmName ?? "Kamar {$dmCode}", 'message' => null, 'location_id' => null];
        $linked = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('dormitory_room_id', $dmId)->first();

        if ($linked instanceof Location) {
            return ['action' => self::LINKED, 'code' => $linked->code, 'name' => $linked->name, 'location_id' => $linked->id] + $row;
        }

        if ($building['action'] === self::INVALID) {
            return ['action' => self::INVALID, 'message' => 'Gedungnya belum bisa dibuat atau ditautkan.'] + $row;
        }

        try {
            $code = ManageLocations::cleanCode($dmCode);
            $name = ManageLocations::cleanName($dmName ?? "Kamar {$dmCode}");
        } catch (InventoryException $exception) {
            return ['action' => self::INVALID, 'message' => $exception->getMessage()] + $row;
        }

        $row = ['code' => $code, 'name' => $name] + $row;

        if (! $parent instanceof Location) {
            return $row;
        }

        $existing = Location::query()->withoutGlobalScope('tenant')->where('parent_id', $parent->id)->where('code', $code)->first();

        if (! $existing instanceof Location) {
            return $parent->is_active ? $row : ['action' => self::INVALID, 'message' => "Gedung {$parent->code} di Sarpras nonaktif."] + $row;
        }

        $problem = match (true) {
            $existing->level !== LocationLevel::Room || $existing->room_type !== RoomType::Bedroom => "Kode {$code} di gedung {$parent->code} sudah dipakai lokasi yang bukan Kamar asrama.",
            $existing->dormitory_room_id !== null => "Ruangan {$code} sudah tertaut ke kamar asrama lain.",
            ! $existing->is_active => "Ruangan {$code} di Sarpras nonaktif. Aktifkan dulu.",
            default => null,
        };

        return $problem === null
            ? ['action' => self::LINK, 'name' => $existing->name, 'location_id' => $existing->id] + $row
            : ['action' => self::INVALID, 'message' => $problem] + $row;
    }

    /**
     * @throws InventoryException
     */
    private function lock(Location $room): Location
    {
        $target = Location::query()->withoutGlobalScope('tenant')->whereKey($room->id)->lockForUpdate()->first();

        if (! $target instanceof Location) {
            throw InventoryException::make('form', 'Lokasi tidak ditemukan. Muat ulang halaman.');
        }

        return $target;
    }

    /**
     * @param  RoomRow|null  $dmRoom
     */
    private function recordLink(Location $room, string $action, ?array $dmRoom): void
    {
        $this->audit->record(InventoryAuditAction::DORMITORY_LINK_CHANGED, InventoryAuditAction::SUBJECT_LOCATION, $room->id, array_filter([
            'aksi' => $action, 'ruangan' => $room->code, 'kamar' => $dmRoom['code'] ?? null, 'asrama' => $dmRoom['dormitory'] ?? null,
        ], fn (?string $value): bool => $value !== null), organizationId: $room->organization_id, tenantId: $room->tenant_id);
    }
}
