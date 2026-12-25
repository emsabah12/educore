<?php

namespace Modules\Inventory\Application\SupplyCount;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\StockMovementType;
use stdClass;

/**
 * Hitung stok barang habis pakai (PRD-013 IV-11 §15, OD-IV-49 s.d. OD-IV-52). Hak akses dicek controller.
 *
 * - Sesi = satu gudang × lembaga; baris awal = barang bersaldo > 0. Gudang tidak dikunci.
 * - Isian jumlah fisik merekam saldo sistem saat itu (tidak ditampilkan ke penghitung).
 * - Tutup: selisih (fisik − saldo saat diisi) diterapkan sebagai gerakan Penyesuaian opname lewat StockLedger, dibatasi
 *   sampai saldo 0. Barang yang belum dihitung tidak diubah.
 */
final class ManageSupplyCounts
{
    public const NOTE_MAX = 200;

    public const MAX_QUANTITY = 1_000_000;

    public function __construct(
        private readonly Warehouses $warehouses,
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws InventoryException
     */
    public function start(string $tenantId, string $organizationId, mixed $warehouseId, ?string $note, string $actorId): string
    {
        $note = self::note($note, 'note');

        try {
            return DB::transaction(function () use ($tenantId, $organizationId, $warehouseId, $note, $actorId): string {
                $warehouse = $this->warehouses->assertWarehouse($tenantId, $warehouseId, $organizationId, 'warehouse_id');

                if (! $warehouse->is_active) {
                    throw InventoryException::make('warehouse_id', "{$warehouse->name} nonaktif.");
                }

                if (DB::table('inv_supply_counts')->where('organization_id', $organizationId)->where('warehouse_id', $warehouse->id)->where('status', SupplyCountDirectory::RUNNING)->exists()) {
                    throw InventoryException::make('warehouse_id', "Masih ada sesi hitung stok berjalan untuk {$warehouse->name}. Tutup atau batalkan dulu.");
                }

                $id = (string) Str::uuid7();
                $now = now();
                DB::table('inv_supply_counts')->insert([
                    'id' => $id, 'tenant_id' => $tenantId, 'number' => $this->nextNumber($tenantId),
                    'organization_id' => $organizationId, 'warehouse_id' => $warehouse->id, 'note' => $note,
                    'status' => SupplyCountDirectory::RUNNING, 'started_on' => BusinessClock::todayString(), 'created_by' => $actorId,
                    'created_at' => $now, 'updated_at' => $now,
                ]);

                $items = [];

                foreach (DB::table('inv_stock_balances')->where('organization_id', $organizationId)->where('location_id', $warehouse->id)->where('quantity', '>', 0)->pluck('supply_id') as $supplyId) {
                    $items[] = ['id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'count_id' => $id, 'supply_id' => (string) $supplyId, 'created_at' => $now, 'updated_at' => $now];
                }

                if ($items !== []) {
                    DB::table('inv_supply_count_items')->insert($items);
                }

                $this->audit->record(InventoryAuditAction::SUPPLY_COUNT_STARTED, InventoryAuditAction::SUBJECT_SUPPLY_COUNT, $id, [
                    'gudang' => $warehouse->code, 'barang' => count($items),
                ], organizationId: $organizationId, tenantId: $tenantId);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('warehouse_id', 'Sesi hitung stok untuk gudang ini baru saja dibuat. Muat ulang halaman.');
        }
    }

    /**
     * Isi atau kosongkan jumlah fisik satu barang. Saldo sistem saat itu direkam ulang (hitung buta).
     *
     * @throws InventoryException
     */
    public function record(stdClass $count, string $itemId, mixed $quantity, mixed $note, string $actorId): void
    {
        $note = self::note(is_string($note) ? $note : null, 'note');
        $text = is_int($quantity) ? (string) $quantity : (is_string($quantity) ? trim(str_replace('.', '', $quantity)) : '');

        if ($text !== '' && (! ctype_digit($text) || (int) $text > self::MAX_QUANTITY)) {
            throw InventoryException::make('counted_qty', 'Jumlah fisik harus bilangan bulat 0–1.000.000.');
        }

        DB::transaction(function () use ($count, $itemId, $text, $note, $actorId): void {
            $this->lockRunning($count);
            $item = Str::isUuid($itemId) ? DB::table('inv_supply_count_items')->where('count_id', $count->id)->where('id', $itemId)->lockForUpdate()->first() : null;

            if ($item === null) {
                throw InventoryException::make('form', 'Barang tidak ada di lembar ini. Muat ulang halaman.');
            }

            $update = $text === ''
                ? ['counted_qty' => null, 'system_qty' => null, 'counted_by' => null, 'counted_at' => null]
                : [
                    'counted_qty' => (int) $text,
                    'system_qty' => $this->ledger->balance((string) $count->organization_id, (string) $count->warehouse_id, (string) $item->supply_id),
                    'counted_by' => $actorId,
                    'counted_at' => now(),
                ];

            DB::table('inv_supply_count_items')->where('id', $item->id)->update($update + ['note' => $note, 'updated_at' => now()]);
        });
    }

    /**
     * Tambah barang katalog aktif yang belum ada di lembar.
     *
     * @throws InventoryException
     */
    public function addSupply(stdClass $count, mixed $supplyId): void
    {
        DB::transaction(function () use ($count, $supplyId): void {
            $this->lockRunning($count);
            $supply = is_string($supplyId) && Str::isUuid($supplyId)
                ? DB::table('inv_supplies')->where('tenant_id', $count->tenant_id)->where('id', $supplyId)->where('is_active', true)->first()
                : null;

            if ($supply === null) {
                throw InventoryException::make('supply_id', 'Pilih barang aktif dari katalog.');
            }

            if (DB::table('inv_supply_count_items')->where('count_id', $count->id)->where('supply_id', $supply->id)->exists()) {
                throw InventoryException::make('supply_id', "{$supply->name} sudah ada di lembar.");
            }

            DB::table('inv_supply_count_items')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $count->tenant_id, 'count_id' => $count->id, 'supply_id' => $supply->id,
                'added' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /**
     * Tandai / buka lagi "Selesai dihitung".
     *
     * @throws InventoryException
     */
    public function markDone(stdClass $count, bool $done, string $actorId): void
    {
        DB::transaction(function () use ($count, $done, $actorId): void {
            $this->lockRunning($count);
            DB::table('inv_supply_counts')->where('id', $count->id)->update($done
                ? ['done_at' => now(), 'done_by' => $actorId, 'updated_at' => now()]
                : ['done_at' => null, 'done_by' => null, 'updated_at' => now()]);
        });
    }

    /**
     * Tutup & terapkan (OD-IV-49).
     *
     * @return array{adjusted: int, capped: int, uncounted: int}
     *
     * @throws InventoryException
     */
    public function close(stdClass $count, string $actorId): array
    {
        return DB::transaction(function () use ($count, $actorId): array {
            $this->lockRunning($count);
            $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
            $adjusted = 0;
            $capped = 0;
            $uncounted = 0;

            foreach (DB::table('inv_supply_count_items as i')->join('inv_supplies as s', 's.id', '=', 'i.supply_id')
                ->where('i.count_id', $count->id)->orderBy('s.name')->lockForUpdate()
                ->get(['i.*', 's.name as supply', 's.unit']) as $item) {
                if ($item->counted_qty === null) {
                    $uncounted++;

                    continue;
                }

                $difference = (int) $item->counted_qty - (int) $item->system_qty;
                $current = $this->ledger->balance((string) $count->organization_id, (string) $count->warehouse_id, (string) $item->supply_id);
                $isCapped = $current + $difference < 0;
                $delta = $isCapped ? -$current : $difference;

                if ($delta !== 0) {
                    $this->ledger->apply(
                        (string) $count->tenant_id, (string) $count->organization_id, (string) $count->warehouse_id, (string) $item->supply_id,
                        StockMovementType::Adjustment, $delta, $today, $actorId,
                        label: (string) $item->supply, unit: (string) $item->unit, supplyCountId: (string) $count->id,
                    );
                    $adjusted++;
                }

                $capped += $isCapped ? 1 : 0;
                DB::table('inv_supply_count_items')->where('id', $item->id)->update(['adjustment' => $delta, 'capped' => $isCapped, 'updated_at' => now()]);
            }

            DB::table('inv_supply_counts')->where('id', $count->id)->update([
                'status' => SupplyCountDirectory::CLOSED, 'closed_by' => $actorId, 'closed_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record(InventoryAuditAction::SUPPLY_COUNT_CLOSED, InventoryAuditAction::SUBJECT_SUPPLY_COUNT, (string) $count->id, [
                'nomor' => (string) $count->number, 'disesuaikan' => $adjusted, 'dibatasi' => $capped, 'belum_dihitung' => $uncounted,
            ], organizationId: (string) $count->organization_id, tenantId: (string) $count->tenant_id);

            return ['adjusted' => $adjusted, 'capped' => $capped, 'uncounted' => $uncounted];
        });
    }

    /**
     * @throws InventoryException
     */
    public function cancel(stdClass $count, mixed $reason, string $actorId): void
    {
        $text = is_string($reason) ? trim((string) preg_replace('/\s+/u', ' ', $reason)) : '';

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Alasan pembatalan 5–300 karakter.');
        }

        DB::transaction(function () use ($count, $text, $actorId): void {
            $this->lockRunning($count);
            DB::table('inv_supply_counts')->where('id', $count->id)->update([
                'status' => SupplyCountDirectory::CANCELLED, 'cancel_reason' => $text, 'closed_by' => $actorId, 'closed_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record(InventoryAuditAction::SUPPLY_COUNT_CANCELLED, InventoryAuditAction::SUBJECT_SUPPLY_COUNT, (string) $count->id, [
                'nomor' => (string) $count->number,
            ], organizationId: (string) $count->organization_id, tenantId: (string) $count->tenant_id);
        });
    }

    /**
     * @throws InventoryException
     */
    private function lockRunning(stdClass $count): void
    {
        $status = DB::table('inv_supply_counts')->where('id', $count->id)->lockForUpdate()->value('status');

        if ($status !== SupplyCountDirectory::RUNNING) {
            throw InventoryException::make('form', 'Sesi hitung stok ini sudah '.($status === SupplyCountDirectory::CLOSED ? 'ditutup' : 'dibatalkan').'.');
        }
    }

    /** Nomor `HS-{tahun}-{urut 4}` per yayasan per tahun (advisory lock, pola nomor opname). */
    private function nextNumber(string $tenantId): string
    {
        $year = substr(BusinessClock::todayString(), 0, 4);
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["inv_supply_count:{$tenantId}:{$year}"]);
        $last = DB::table('inv_supply_counts')->where('tenant_id', $tenantId)->where('number', 'like', "HS-{$year}-%")->max('number');
        $next = is_string($last) ? ((int) substr($last, 8)) + 1 : 1;

        return sprintf('HS-%s-%04d', $year, $next);
    }

    /**
     * @throws InventoryException
     */
    private static function note(?string $note, string $field): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $note));

        if (mb_strlen($text) > self::NOTE_MAX) {
            throw InventoryException::make($field, 'Catatan paling panjang '.self::NOTE_MAX.' karakter.');
        }

        return $text === '' ? null : $text;
    }
}
