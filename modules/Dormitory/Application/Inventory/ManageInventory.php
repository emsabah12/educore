<?php

namespace Modules\Dormitory\Application\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Inventory\InventoryCondition;
use Modules\Dormitory\Domain\Inventory\InventoryException;
use stdClass;

/**
 * Inventaris aset milik asrama per kamar (PRD-010 DM-12, OD-DA-16 s.d. OD-DA-18). Hak akses diperiksa controller:
 * tambah/ubah/hapus = `dormitory.facilities.manage`; lembar cek = itu atau wali kamar aktif kamar tersebut.
 *
 * - Jumlah per kondisi (Baik/Rusak ringan/Rusak berat/Hilang) 0–500; total 1–500. Maks. 100 barang aktif per kamar.
 * - Nomor inventaris opsional, unik per asrama (tanpa beda huruf besar/kecil).
 * - Hapus = disembunyikan dengan alasan; riwayat tetap.
 * - Lembar cek: total tiap barang tidak boleh berubah; tersimpan sebagai satu pemeriksaan + riwayat per barang yang berubah.
 * - Asrama yang sudah disatukan ke Sarpras (PRD-013 IV-10) baca saja: semua aksi ditolak.
 *
 * @phpstan-type Counts array{good: int, minor: int, major: int, lost: int}
 */
final class ManageInventory
{
    public const NAME_MAX = 100;

    public const CODE_MAX = 40;

    public const NOTE_MAX = 200;

    public const QTY_MAX = 500;

    public const ITEMS_MAX = 100;

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws InventoryException
     */
    public function add(Room $room, string $name, ?string $code, string $quantity, ?string $note, string $actorId): string
    {
        $name = self::name($name);
        $code = self::code($code);
        $note = self::note($note);
        $qty = self::count($quantity, 'quantity');

        if ($qty < 1) {
            throw InventoryException::make('quantity', 'Jumlah barang 1–'.self::QTY_MAX.'.');
        }

        return DB::transaction(function () use ($room, $name, $code, $note, $qty, $actorId): string {
            $this->lockRoom($room);
            $this->assertNotUnified($room);

            if (DB::table('dm_inventory_items')->where('tenant_id', $room->tenant_id)->where('room_id', $room->id)->whereNull('removed_at')->count() >= self::ITEMS_MAX) {
                throw InventoryException::make('name', 'Satu kamar paling banyak '.self::ITEMS_MAX.' barang.');
            }

            $this->assertCodeFree($room, $code, null);
            $id = (string) Str::uuid7();
            $now = CarbonImmutable::now();

            DB::table('dm_inventory_items')->insert([
                'id' => $id, 'tenant_id' => $room->tenant_id, 'organization_id' => $room->organization_id, 'dormitory_id' => $room->dormitory_id,
                'room_id' => $room->id, 'name' => $name, 'code' => $code, 'good_qty' => $qty, 'note' => $note,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->event($room, $id, 'TAMBAH', null, ['good' => $qty, 'minor' => 0, 'major' => 0, 'lost' => 0], $actorId, null);
            $this->log(DormitoryAuditAction::INVENTORY_ITEM_ADDED, $room, $id, ['barang' => $name, 'jumlah' => $qty]);

            return $id;
        });
    }

    /**
     * Ubah barang (pengurus): nama, nomor, catatan, dan jumlah per kondisi (total boleh berubah).
     *
     * @param  array<string, mixed>  $counts  good/minor/major/lost
     *
     * @throws InventoryException
     */
    public function update(Room $room, string $itemId, string $name, ?string $code, ?string $note, array $counts, string $actorId): void
    {
        $name = self::name($name);
        $code = self::code($code);
        $note = self::note($note);
        $after = self::counts($counts);

        DB::transaction(function () use ($room, $itemId, $name, $code, $note, $after, $actorId): void {
            $this->assertNotUnified($room);
            $item = $this->item($room, $itemId);
            $this->assertCodeFree($room, $code, $item->id);
            $before = self::current($item);

            DB::table('dm_inventory_items')->where('id', $item->id)->update([
                'name' => $name, 'code' => $code, 'note' => $note, 'good_qty' => $after['good'], 'minor_qty' => $after['minor'],
                'major_qty' => $after['major'], 'lost_qty' => $after['lost'], 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->event($room, (string) $item->id, 'UBAH', $before, $after, $actorId, null);
            $this->log(DormitoryAuditAction::INVENTORY_ITEM_UPDATED, $room, (string) $item->id, ['barang' => $name, 'jumlah' => array_sum($after)]);
        });
    }

    /**
     * @throws InventoryException
     */
    public function remove(Room $room, string $itemId, string $reason, string $actorId): void
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', $reason));

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > self::NOTE_MAX) {
            throw InventoryException::make('reason', 'Tulis alasan (3–'.self::NOTE_MAX.' karakter), mis. dipindah ke kamar lain.');
        }

        DB::transaction(function () use ($room, $itemId, $reason, $actorId): void {
            $this->assertNotUnified($room);
            $item = $this->item($room, $itemId);
            DB::table('dm_inventory_items')->where('id', $item->id)->update([
                'removed_at' => CarbonImmutable::now(), 'remove_reason' => $reason, 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->event($room, (string) $item->id, 'HAPUS', self::current($item), null, $actorId, null);
            $this->log(DormitoryAuditAction::INVENTORY_ITEM_REMOVED, $room, (string) $item->id, ['barang' => (string) $item->name, 'jumlah' => array_sum(self::current($item))]);
        });
    }

    /**
     * Simpan lembar cek inventaris kamar: semua barang aktif wajib diisi; total tiap barang tetap.
     *
     * @param  array<string, mixed>  $items  item_id => [good, minor, major, lost]
     * @return array{items: int, changed: int, problem_units: int}
     *
     * @throws InventoryException
     */
    public function check(Room $room, array $items, ?string $note, string $actorId): array
    {
        $note = self::note($note);

        return DB::transaction(function () use ($room, $items, $note, $actorId): array {
            $this->lockRoom($room);
            $this->assertNotUnified($room);
            $rows = DB::table('dm_inventory_items')->where('tenant_id', $room->tenant_id)->where('room_id', $room->id)
                ->whereNull('removed_at')->orderBy('name')->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                throw InventoryException::make('form', 'Kamar ini belum punya barang inventaris.');
            }

            $plans = [];
            $problems = 0;

            foreach ($rows as $row) {
                $input = $items[(string) $row->id] ?? null;

                if (! is_array($input)) {
                    throw InventoryException::make('form', 'Isi kondisi semua barang. Muat ulang halaman bila daftar barang berubah.');
                }

                $before = self::current($row);
                $after = self::counts($input, 'items.'.$row->id);

                if (array_sum($after) !== array_sum($before)) {
                    throw InventoryException::make('items.'.$row->id, "Jumlah {$row->name} harus tetap ".array_sum($before).'. Tambah/kurangi unit lewat Ubah barang.');
                }

                $plans[] = [$row, $before, $after];
                $problems += $after['minor'] + $after['major'] + $after['lost'];
            }

            $checkId = (string) Str::uuid7();
            $now = CarbonImmutable::now();
            DB::table('dm_inventory_checks')->insert([
                'id' => $checkId, 'tenant_id' => $room->tenant_id, 'organization_id' => $room->organization_id, 'dormitory_id' => $room->dormitory_id,
                'room_id' => $room->id, 'checked_on' => BusinessClock::todayString(), 'items' => count($plans), 'problem_units' => $problems,
                'note' => $note, 'checked_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $changed = 0;

            foreach ($plans as [$row, $before, $after]) {
                if ($before === $after) {
                    continue;
                }

                $changed++;
                DB::table('dm_inventory_items')->where('id', $row->id)->update([
                    'good_qty' => $after['good'], 'minor_qty' => $after['minor'], 'major_qty' => $after['major'], 'lost_qty' => $after['lost'], 'updated_at' => $now,
                ]);
                $this->event($room, (string) $row->id, 'CEK', $before, $after, $actorId, $checkId);
            }

            $this->audit->record(DormitoryAuditAction::INVENTORY_CHECKED, DormitoryAuditAction::SUBJECT_ROOM, $room->id, [
                'kamar' => $room->code, 'barang' => count($plans), 'berubah' => $changed, 'unit_bermasalah' => $problems,
            ], organizationId: $room->organization_id, tenantId: $room->tenant_id);

            return ['items' => count($plans), 'changed' => $changed, 'problem_units' => $problems];
        });
    }

    /**
     * @return Counts
     */
    public static function current(stdClass $row): array
    {
        return ['good' => (int) $row->good_qty, 'minor' => (int) $row->minor_qty, 'major' => (int) $row->major_qty, 'lost' => (int) $row->lost_qty];
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return Counts
     *
     * @throws InventoryException
     */
    private static function counts(array $input, string $field = 'good'): array
    {
        $counts = [];

        foreach (InventoryCondition::cases() as $condition) {
            $raw = $input[$condition->value] ?? '0';
            $counts[$condition->value] = self::count(is_scalar($raw) ? (string) $raw : '', $field === 'good' ? $condition->value : $field);
        }

        $total = array_sum($counts);

        if ($total < 1 || $total > self::QTY_MAX) {
            throw InventoryException::make($field, 'Jumlah barang (total semua kondisi) 1–'.self::QTY_MAX.'.');
        }

        /** @var Counts $counts */
        return $counts;
    }

    /**
     * @throws InventoryException
     */
    private static function count(string $value, string $field): int
    {
        $value = trim($value) === '' ? '0' : trim($value);
        $number = filter_var($value, FILTER_VALIDATE_INT);

        if ($number === false || $number < 0 || $number > self::QTY_MAX) {
            throw InventoryException::make($field, 'Isi angka 0–'.self::QTY_MAX.'.');
        }

        return $number;
    }

    /**
     * @throws InventoryException
     */
    private static function name(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (mb_strlen($name) < 2 || mb_strlen($name) > self::NAME_MAX) {
            throw InventoryException::make('name', 'Nama barang 2–'.self::NAME_MAX.' karakter.');
        }

        return $name;
    }

    /**
     * @throws InventoryException
     */
    private static function code(?string $code): ?string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        if (mb_strlen($code) > self::CODE_MAX) {
            throw InventoryException::make('code', 'Nomor inventaris paling banyak '.self::CODE_MAX.' karakter.');
        }

        return $code;
    }

    /**
     * @throws InventoryException
     */
    private static function note(?string $note): ?string
    {
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) $note));

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw InventoryException::make('note', 'Catatan paling banyak '.self::NOTE_MAX.' karakter.');
        }

        return $note === '' ? null : $note;
    }

    /**
     * Asrama yang inventarisnya sudah disatukan ke Sarpras (PRD-013 IV-10, OD-IV-45) tidak bisa diubah di DM-12. Baris
     * asrama dibaca FOR SHARE, sehingga menunggu penyatuan yang sedang berjalan (yang menguncinya FOR UPDATE).
     *
     * @throws InventoryException
     */
    private function assertNotUnified(Room $room): void
    {
        if (self::unified($room->dormitory_id, true)) {
            throw InventoryException::make('form', 'Barang kamar asrama ini sudah dikelola di Sarpras.');
        }
    }

    /** Apakah inventaris asrama ini sudah disatukan ke Sarpras (PRD-013 IV-10). */
    public static function unified(string $dormitoryId, bool $lock = false): bool
    {
        $query = DB::table('dm_dormitories')->where('id', $dormitoryId);

        if ($lock) {
            $query->sharedLock();
        }

        return $query->value('inventory_unified_at') !== null;
    }

    private function lockRoom(Room $room): void
    {
        DB::table('dm_rooms')->where('id', $room->id)->lockForUpdate()->first();
    }

    /**
     * @throws InventoryException
     */
    private function item(Room $room, string $itemId): stdClass
    {
        $item = Str::isUuid($itemId)
            ? DB::table('dm_inventory_items')->where('tenant_id', $room->tenant_id)->where('room_id', $room->id)->where('id', $itemId)->whereNull('removed_at')->lockForUpdate()->first()
            : null;

        if ($item === null) {
            throw InventoryException::make('form', 'Barang tidak ditemukan. Muat ulang halaman.');
        }

        return $item;
    }

    /**
     * @throws InventoryException
     */
    private function assertCodeFree(Room $room, ?string $code, ?string $exceptId): void
    {
        if ($code === null) {
            return;
        }

        $taken = DB::table('dm_inventory_items')->where('tenant_id', $room->tenant_id)->where('dormitory_id', $room->dormitory_id)
            ->whereNull('removed_at')->whereRaw('lower(code) = lower(?)', [$code])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))
            ->exists();

        if ($taken) {
            throw InventoryException::make('code', 'Nomor inventaris ini sudah dipakai barang lain di asrama ini.');
        }
    }

    /**
     * @param  Counts|null  $before
     * @param  Counts|null  $after
     */
    private function event(Room $room, string $itemId, string $kind, ?array $before, ?array $after, string $actorId, ?string $checkId): void
    {
        DB::table('dm_inventory_events')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $room->tenant_id, 'item_id' => $itemId, 'room_id' => $room->id, 'check_id' => $checkId,
            'kind' => $kind, 'before' => $before === null ? null : json_encode($before), 'after' => $after === null ? null : json_encode($after),
            'actor_id' => $actorId, 'created_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * @param  array<string, string|int>  $changes
     */
    private function log(string $action, Room $room, string $itemId, array $changes): void
    {
        // Catatan barang & alasan hapus tidak dicatat di audit.
        $this->audit->record($action, DormitoryAuditAction::SUBJECT_INVENTORY_ITEM, $itemId, ['kamar' => $room->code] + $changes,
            organizationId: $room->organization_id, tenantId: $room->tenant_id);
    }
}
