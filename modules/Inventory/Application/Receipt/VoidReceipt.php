<?php

namespace Modules\Inventory\Application\Receipt;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Asset\ReceiptKind;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Batalkan penerimaan yang salah catat (PRD-013 §6.2, OD-IV-18). Barangnya menjadi Dibatalkan (tetap tersimpan
 * untuk riwayat; kodenya tidak dipakai ulang). Ditolak bila ada barang yang sudah punya kejadian selain diterima,
 * diubah, atau koreksi kondisi — mis. sudah dimutasi atau dipinjam (tahap berikutnya).
 */
final class VoidReceipt
{
    public const REASON_MIN = 5;

    public const REASON_MAX = 300;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssetHistory $history,
        private readonly StockLedger $ledger,
        private readonly ReceiptExpenses $expenses,
    ) {}

    /**
     * @throws InventoryException
     */
    public function handle(Receipt $receipt, ?string $reason, string $actorId): Receipt
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));

        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > self::REASON_MAX) {
            throw InventoryException::make('reason', 'Tulis alasan pembatalan '.self::REASON_MIN.'–'.self::REASON_MAX.' karakter.');
        }

        return DB::transaction(function () use ($receipt, $reason, $actorId): Receipt {
            $target = Receipt::query()->withoutGlobalScope('tenant')->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($target->isVoided()) {
                throw InventoryException::make('reason', 'Penerimaan ini sudah dibatalkan.');
            }

            // IV-13 §17.2 butir 7: tautan ke pengeluaran ikut lepas (sisa pengeluaran kembali). Ikut batal bila gagal.
            $this->expenses->unlink($target, $actorId, silent: true);

            if ($target->kind === ReceiptKind::Supply) {
                return $this->voidSupplies($target, $reason, $actorId);
            }

            $assets = Asset::query()->withoutGlobalScope('tenant')->where('receipt_id', $target->id)->lockForUpdate()->get();
            $ids = array_values($assets->map(fn (Asset $asset): string => $asset->id)->all());

            // OD-IV-18: barang yang sudah dilaporkan rusak (laporan masih menunggu) juga mengunci penerimaan (IV-6a).
            if ($this->history->hasOtherEvents($ids, [AssetEventType::Received, AssetEventType::Updated, AssetEventType::ConditionCorrected])
                || ($ids !== [] && DB::table('inv_damage_reports')->whereIn('asset_id', $ids)->whereIn('status', [DamageStatus::Reported->value, DamageStatus::Accepted->value])->exists())) {
                throw InventoryException::make('reason', 'Sebagian barang sudah dipakai dalam transaksi lain (mis. mutasi, peminjaman, atau laporan kerusakan), jadi penerimaan tidak bisa dibatalkan.');
            }

            $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();

            foreach ($assets as $asset) {
                $asset->status = AssetStatus::Voided;
                $asset->save();
                $this->history->record($asset->tenant_id, $asset->id, AssetEventType::Voided, $today, [], $actorId);
            }

            $target->forceFill(['voided_at' => now(), 'voided_by' => $actorId, 'void_reason' => $reason])->save();

            $this->audit->record(
                InventoryAuditAction::RECEIPT_VOIDED,
                InventoryAuditAction::SUBJECT_RECEIPT,
                $target->id,
                ['nota' => $target->document_number, 'barang' => count($ids)],
                organizationId: $target->organization_id,
                tenantId: $target->tenant_id,
            );

            return $target;
        });
    }

    /**
     * Penerimaan habis pakai (§8.3): stok dikurangi sebanyak yang diterima (riwayat Batal masuk). Ditolak bila
     * saldo gudang sudah tidak cukup karena barangnya terpakai.
     *
     * @throws InventoryException
     */
    private function voidSupplies(Receipt $receipt, string $reason, string $actorId): Receipt
    {
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
        $lines = DB::table('inv_stock_movements as m')
            ->join('inv_supplies as s', 's.id', '=', 'm.supply_id')
            ->where('m.receipt_id', $receipt->id)
            ->where('m.type', StockMovementType::In->value)
            ->orderBy('m.supply_id')
            ->get(['m.supply_id', 'm.quantity', 's.name', 's.unit']);

        foreach ($lines as $line) {
            try {
                $this->ledger->apply(
                    $receipt->tenant_id,
                    $receipt->organization_id,
                    $receipt->location_id,
                    (string) $line->supply_id,
                    StockMovementType::InVoided,
                    -(int) $line->quantity,
                    $today,
                    $actorId,
                    receiptId: $receipt->id,
                );
            } catch (InventoryException) {
                throw InventoryException::make('reason', "{$line->name} dari penerimaan ini sudah terpakai (stok gudang kurang dari {$line->quantity} {$line->unit}), jadi penerimaan tidak bisa dibatalkan.");
            }
        }

        $receipt->forceFill(['voided_at' => now(), 'voided_by' => $actorId, 'void_reason' => $reason])->save();

        $this->audit->record(
            InventoryAuditAction::SUPPLY_RECEIPT_VOIDED,
            InventoryAuditAction::SUBJECT_RECEIPT,
            $receipt->id,
            ['nota' => $receipt->document_number, 'baris' => $lines->count()],
            organizationId: $receipt->organization_id,
            tenantId: $receipt->tenant_id,
        );

        return $receipt;
    }
}
