<?php

namespace Modules\Inventory\Application\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Satu-satunya jalan mengubah stok habis pakai (PRD-013 §8.2): baris saldo (lembaga × gudang × barang) dikunci
 * `FOR UPDATE`, saldo baru dihitung, ditolak bila minus, lalu saldo & baris riwayat (dengan saldo sesudahnya) ditulis
 * di transaksi pemanggil. Dua petugas yang mengurangi stok bersamaan diurutkan oleh kunci baris ini; database juga
 * menjaga saldo ≥ 0 (CHECK). Wajib dipanggil di dalam `DB::transaction`.
 */
final class StockLedger
{
    /**
     * @param  int  $delta  + menambah, − mengurangi
     * @param  string  $field  isian untuk pesan salah (mis. `lines.2.quantity`)
     * @param  string  $label  nama barang untuk pesan salah
     * @return int saldo sesudahnya
     *
     * @throws InventoryException
     */
    public function apply(
        string $tenantId,
        string $organizationId,
        string $locationId,
        string $supplyId,
        StockMovementType $type,
        int $delta,
        CarbonImmutable $date,
        string $actorId,
        ?string $receiptId = null,
        ?string $issueId = null,
        ?int $unitPrice = null,
        string $field = 'quantity',
        string $label = 'Barang',
        string $unit = '',
    ): int {
        if ($delta === 0) {
            return $this->balance($organizationId, $locationId, $supplyId);
        }

        // Baris saldo dibuat bila belum ada, lalu dikunci (aman bila dua transaksi membuat bersamaan).
        DB::statement(
            'INSERT INTO inv_stock_balances (id, tenant_id, organization_id, location_id, supply_id, quantity) VALUES (?, ?, ?, ?, ?, 0) ON CONFLICT (organization_id, location_id, supply_id) DO NOTHING',
            [(string) Str::uuid7(), $tenantId, $organizationId, $locationId, $supplyId],
        );

        $current = (int) DB::table('inv_stock_balances')
            ->where('organization_id', $organizationId)
            ->where('location_id', $locationId)
            ->where('supply_id', $supplyId)
            ->lockForUpdate()
            ->value('quantity');
        $after = $current + $delta;

        if ($after < 0) {
            throw InventoryException::make($field, trim("Stok {$label} di gudang ini tinggal {$current} {$unit}").'; tidak cukup.');
        }

        DB::table('inv_stock_balances')
            ->where('organization_id', $organizationId)
            ->where('location_id', $locationId)
            ->where('supply_id', $supplyId)
            ->update(['quantity' => $after, 'updated_at' => now()]);

        DB::table('inv_stock_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'organization_id' => $organizationId,
            'location_id' => $locationId,
            'supply_id' => $supplyId,
            'type' => $type->value,
            'quantity' => $delta,
            'balance_after' => $after,
            'happened_on' => $date->toDateString(),
            'receipt_id' => $receiptId,
            'issue_id' => $issueId,
            'unit_price' => $unitPrice,
            'created_by' => $actorId,
        ]);

        return $after;
    }

    public function balance(string $organizationId, string $locationId, string $supplyId): int
    {
        return (int) DB::table('inv_stock_balances')
            ->where('organization_id', $organizationId)
            ->where('location_id', $locationId)
            ->where('supply_id', $supplyId)
            ->value('quantity');
    }
}
