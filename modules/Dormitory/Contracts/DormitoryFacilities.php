<?php

namespace Modules\Dormitory\Contracts;

/**
 * Kontrak publik Dormitory untuk Sarpras (PRD-013 IV-10 §14.1): bacaan asrama, gedung, dan kamar, serta kamar yang
 * diwalikan seseorang. Tanpa data penghuni. Semua id dibatasi ke yayasan `$tenantId`.
 *
 * @phpstan-type DormitoryRow array{id: string, organization_id: string, code: string, name: string, is_active: bool, unified_at: string|null}
 * @phpstan-type RoomRow array{id: string, organization_id: string, dormitory_id: string, dormitory: string, building_id: string, building: string, code: string, name: string|null, is_active: bool, unified: bool}
 * @phpstan-type StructureRoom array{id: string, code: string, name: string|null, is_active: bool}
 * @phpstan-type StructureBuilding array{id: string, code: string, name: string, is_active: bool, rooms: list<StructureRoom>}
 */
interface DormitoryFacilities
{
    /** Izin lihat fasilitas asrama (PRD-008 §7), dipakai Sarpras untuk membuka halaman barang kamar asrama. */
    public const VIEW_PERMISSION = 'dormitory.facilities.view';

    /**
     * Asrama milik lembaga `$organizationId` (persis lembaga itu), urut nama.
     *
     * @return list<DormitoryRow>
     */
    public function dormitoriesOwnedBy(string $tenantId, string $organizationId): array;

    /**
     * @return DormitoryRow|null
     */
    public function dormitory(string $tenantId, string $dormitoryId): ?array;

    /**
     * Gedung & kamar asrama (aktif dan nonaktif), urut kode.
     *
     * @return list<StructureBuilding>
     */
    public function structure(string $tenantId, string $dormitoryId): array;

    /**
     * Kamar menurut id; id yang tidak dikenal tidak muncul.
     *
     * @param  list<string>  $roomIds
     * @return array<string, RoomRow>
     */
    public function rooms(string $tenantId, array $roomIds): array;

    /**
     * Kamar yang diwalikan keanggotaan ini hari ini (penugasan wali kamar aktif, pegawai aktif).
     *
     * @return list<string>
     */
    public function supervisedRoomIds(string $tenantId, string $membershipId): array;
}
