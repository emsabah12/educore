<?php

namespace Modules\Inventory\Application\Location;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomPic;
use Modules\Inventory\Domain\Location\RoomType;

/**
 * Pohon lokasi (PRD-013 §5.2): tambah, ubah, pindahkan, nonaktif/aktif, hapus lokasi kosong. Perubahan berjalan di
 * transaksi yang mengunci baris induk, sehingga dua petugas tidak bisa menambah turunan ke induk yang sedang
 * dinonaktifkan. Pengaman terakhir ada di database (FK gabungan, partial unique kode, trigger tingkat induk).
 */
final class ManageLocations
{
    public const CODE_MAX_LENGTH = 30;

    public const NAME_MAX_LENGTH = 100;

    private const CODE_PATTERN = '/^[A-Z0-9]+(-[A-Z0-9]+)*$/';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Gedung (tanpa induk) atau lantai/ruangan di bawah `$parentId`. `$audit = false` dipakai impor lokasi (PRD-013
     * §19.5), yang mencatat satu audit ringkas untuk seluruh file.
     *
     * @throws InventoryException
     */
    public function create(string $tenantId, string $organizationId, ?string $parentId, LocationLevel $level, mixed $code, mixed $name, ?RoomType $roomType, bool $audit = true): Location
    {
        $code = self::cleanCode($code);
        $name = self::cleanName($name);
        $roomType = self::roomTypeFor($level, $roomType);

        try {
            return DB::transaction(function () use ($tenantId, $organizationId, $parentId, $level, $code, $name, $roomType, $audit): Location {
                $parent = $parentId === null ? null : $this->lock($tenantId, $parentId, 'parent_id');

                if ($parent === null) {
                    if ($level !== LocationLevel::Building) {
                        throw InventoryException::make('parent_id', "{$level->label()} harus berada di bawah gedung".($level === LocationLevel::Room ? ' atau lantai' : '').'.');
                    }

                    $this->assertOwnerActive($tenantId, $organizationId);
                } else {
                    $organizationId = $parent->organization_id;
                    $this->assertParentFits($parent, $level);
                }

                $this->assertCodeFree($tenantId, $organizationId, $parent?->id, $code, null);

                $location = new Location;
                $location->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'parent_id' => $parent?->id,
                    'level' => $level,
                    'code' => $code,
                    'name' => $name,
                    'room_type' => $roomType,
                ]);
                $location->save();

                if ($audit) {
                    $this->record(InventoryAuditAction::LOCATION_CREATED, $location, ['induk' => $parent?->code]);
                }

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('code', "Kode {$code} sudah dipakai di tempat yang sama.");
        }
    }

    /**
     * Ubah kode, nama, dan jenis ruang. Tingkat tidak bisa diubah.
     *
     * @throws InventoryException
     */
    public function update(Location $location, mixed $code, mixed $name, ?RoomType $roomType): Location
    {
        $code = self::cleanCode($code);
        $name = self::cleanName($name);
        $roomType = self::roomTypeFor($location->level, $roomType);

        try {
            return DB::transaction(function () use ($location, $code, $name, $roomType): Location {
                $target = $this->lock($location->tenant_id, $location->id, 'form');
                $this->assertCodeFree($target->tenant_id, $target->organization_id, $target->parent_id, $code, $target->id);

                $changed = array_keys(array_filter([
                    'kode' => $code !== $target->code,
                    'nama' => $name !== $target->name,
                    'jenis_ruang' => $roomType !== $target->room_type,
                ]));

                if ($changed === []) {
                    return $target;
                }

                $target->fill(['code' => $code, 'name' => $name, 'room_type' => $roomType]);
                $target->save();

                $this->record(InventoryAuditAction::LOCATION_UPDATED, $target, ['isian' => $changed]);

                return $target;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('code', "Kode {$code} sudah dipakai di tempat yang sama.");
        }
    }

    /**
     * Pindahkan lantai/ruangan ke induk lain di pohon lembaga yang sama (§5.2 butir 4). Gedung tidak bisa dipindah.
     *
     * @throws InventoryException
     */
    public function move(Location $location, string $parentId): Location
    {
        if ($location->level === LocationLevel::Building) {
            throw InventoryException::make('parent_id', 'Gedung tidak bisa dipindahkan.');
        }

        if ($parentId === $location->parent_id) {
            throw InventoryException::make('parent_id', 'Pilih tempat yang berbeda dari tempat sekarang.');
        }

        try {
            return DB::transaction(function () use ($location, $parentId): Location {
                $target = $this->lock($location->tenant_id, $location->id, 'form');
                $parent = $this->lock($location->tenant_id, $parentId, 'parent_id');

                if ($parent->organization_id !== $target->organization_id) {
                    throw InventoryException::make('parent_id', 'Lokasi hanya bisa dipindah di dalam pohon lembaga yang sama.');
                }

                $this->assertParentFits($parent, $target->level);

                if ($target->is_active && ! $parent->is_active) {
                    throw InventoryException::make('parent_id', "{$parent->name} nonaktif. Aktifkan dulu atau pilih tempat lain.");
                }

                $this->assertCodeFree($target->tenant_id, $target->organization_id, $parent->id, $target->code, $target->id);

                $from = $target->parent_id === null ? null : Location::query()->withoutGlobalScope('tenant')->whereKey($target->parent_id)->value('code');
                $target->parent_id = $parent->id;
                $target->save();

                $this->record(InventoryAuditAction::LOCATION_MOVED, $target, ['dari' => $from, 'ke' => $parent->code]);

                return $target;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('parent_id', "Kode {$location->code} sudah dipakai di tempat tujuan.");
        }
    }

    /**
     * @throws InventoryException
     */
    public function setActive(Location $location, bool $active): Location
    {
        return DB::transaction(function () use ($location, $active): Location {
            $target = $this->lock($location->tenant_id, $location->id, 'form');

            if ($target->is_active === $active) {
                return $target;
            }

            if ($active) {
                if ($target->parent_id !== null) {
                    $parent = $this->lock($target->tenant_id, $target->parent_id, 'form');

                    if (! $parent->is_active) {
                        throw InventoryException::make('form', "{$parent->name} nonaktif. Aktifkan induknya dulu.");
                    }
                } else {
                    $this->assertOwnerActive($target->tenant_id, $target->organization_id);
                }
            } else {
                $activeChildren = Location::query()->withoutGlobalScope('tenant')->where('parent_id', $target->id)->where('is_active', true)->count();

                if ($activeChildren > 0) {
                    throw InventoryException::make('form', "{$target->name} masih punya {$activeChildren} lokasi aktif di bawahnya. Nonaktifkan atau pindahkan dulu.");
                }

                // Barang aktif tidak boleh tertinggal di ruangan nonaktif (PRD-013 §7.2 butir 7).
                $activeAssets = DB::table('inv_assets')->where('location_id', $target->id)->whereIn('status', ['AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS'])->count();

                if ($activeAssets > 0) {
                    throw InventoryException::make('form', "{$target->name} masih berisi {$activeAssets} barang aktif. Pindahkan dulu lewat mutasi (Sarpras → Aset → Pindahkan).");
                }
            }

            $target->is_active = $active;
            $target->save();

            $this->record($active ? InventoryAuditAction::LOCATION_REACTIVATED : InventoryAuditAction::LOCATION_DEACTIVATED, $target, []);

            return $target;
        });
    }

    /**
     * Hapus lokasi tanpa turunan dan tanpa riwayat PIC (§5.2 butir 1). Barang (IV-2) ikut diperiksa di sana.
     *
     * @throws InventoryException
     */
    public function delete(Location $location): void
    {
        DB::transaction(function () use ($location): void {
            $target = $this->lock($location->tenant_id, $location->id, 'form');

            if (Location::query()->withoutGlobalScope('tenant')->where('parent_id', $target->id)->exists()) {
                throw InventoryException::make('form', "{$target->name} masih punya lokasi di bawahnya, jadi tidak bisa dihapus. Nonaktifkan saja.");
            }

            if (RoomPic::query()->withoutGlobalScope('tenant')->where('location_id', $target->id)->exists()) {
                throw InventoryException::make('form', "{$target->name} punya riwayat PIC, jadi tidak bisa dihapus. Nonaktifkan saja.");
            }

            $this->record(InventoryAuditAction::LOCATION_DELETED, $target, []);

            try {
                // Savepoint: lokasi yang pernah dipakai barang/stok/opname masih dirujuk riwayatnya (FK restrict).
                DB::transaction(fn () => $target->delete());
            } catch (QueryException $exception) {
                // 23001 = RESTRICT, 23503 = foreign key (NO ACTION); keduanya berarti lokasi masih dirujuk.
                if (! in_array((string) $exception->getCode(), ['23001', '23503'], true)) {
                    throw $exception;
                }

                throw InventoryException::make('form', "{$target->name} punya riwayat barang, jadi tidak bisa dihapus. Nonaktifkan saja.");
            }
        });
    }

    /**
     * Kode dirapikan: huruf besar, spasi menjadi "-" (mis. "lab ipa" → "LAB-IPA").
     *
     * @throws InventoryException
     */
    public static function cleanCode(mixed $value): string
    {
        $code = is_string($value) ? mb_strtoupper(trim($value)) : '';
        $code = trim((string) preg_replace('/-{2,}/', '-', (string) preg_replace('/\s+/u', '-', $code)), '-');

        if ($code === '') {
            throw InventoryException::make('code', 'Kode wajib diisi.');
        }

        if (mb_strlen($code) > self::CODE_MAX_LENGTH) {
            throw InventoryException::make('code', 'Kode paling panjang '.self::CODE_MAX_LENGTH.' karakter.');
        }

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw InventoryException::make('code', 'Kode hanya boleh berisi huruf, angka, dan tanda "-".');
        }

        return $code;
    }

    /**
     * @throws InventoryException
     */
    public static function cleanName(mixed $value): string
    {
        $name = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($name === '') {
            throw InventoryException::make('name', 'Nama wajib diisi.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InventoryException::make('name', 'Nama paling panjang '.self::NAME_MAX_LENGTH.' karakter.');
        }

        return $name;
    }

    /**
     * @throws InventoryException
     */
    private static function roomTypeFor(LocationLevel $level, ?RoomType $roomType): ?RoomType
    {
        if ($level !== LocationLevel::Room) {
            return null;
        }

        if ($roomType === null) {
            throw InventoryException::make('room_type', 'Pilih jenis ruang.');
        }

        return $roomType;
    }

    /**
     * @throws InventoryException
     */
    private function lock(string $tenantId, string $id, string $field): Location
    {
        $location = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->first();

        if (! $location instanceof Location) {
            throw InventoryException::make($field, 'Lokasi tidak ditemukan. Muat ulang halaman.');
        }

        return $location;
    }

    /**
     * @throws InventoryException
     */
    private function assertParentFits(Location $parent, LocationLevel $level): void
    {
        if (! in_array($parent->level, $level->allowedParents(), true)) {
            $allowed = implode(' atau ', array_map(fn (LocationLevel $candidate): string => mb_strtolower($candidate->label()), $level->allowedParents()));

            throw InventoryException::make('parent_id', $level === LocationLevel::Building
                ? 'Gedung tidak berada di bawah lokasi lain.'
                : "{$level->label()} hanya bisa berada di bawah {$allowed}.");
        }

        if (! $parent->is_active) {
            throw InventoryException::make('parent_id', "{$parent->name} nonaktif. Aktifkan dulu.");
        }
    }

    /**
     * @throws InventoryException
     */
    private function assertOwnerActive(string $tenantId, string $organizationId): void
    {
        $active = Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)->whereKey($organizationId)
            ->where('status', OrganizationStatus::Active->value)->exists();

        if (! $active) {
            throw InventoryException::make('organization_id', 'Lembaga pemilik tidak ditemukan atau nonaktif.');
        }
    }

    /**
     * @throws InventoryException
     */
    private function assertCodeFree(string $tenantId, string $organizationId, ?string $parentId, string $code, ?string $exceptId): void
    {
        $taken = Location::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('code', $code)
            ->when($parentId === null, fn ($query) => $query->whereNull('parent_id'), fn ($query) => $query->where('parent_id', $parentId))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw InventoryException::make('code', "Kode {$code} sudah dipakai di tempat yang sama.");
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, Location $location, array $extra): void
    {
        $this->audit->record(
            $action,
            InventoryAuditAction::SUBJECT_LOCATION,
            $location->id,
            array_merge(['kode' => $location->code, 'tingkat' => $location->level->value], array_filter($extra, fn (mixed $value): bool => $value !== null)),
            organizationId: $location->organization_id,
            tenantId: $location->tenant_id,
        );
    }
}
