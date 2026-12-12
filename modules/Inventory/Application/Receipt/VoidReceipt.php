<?php

namespace Modules\Inventory\Application\Receipt;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\InventoryException;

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

            $assets = Asset::query()->withoutGlobalScope('tenant')->where('receipt_id', $target->id)->lockForUpdate()->get();
            $ids = array_values($assets->map(fn (Asset $asset): string => $asset->id)->all());

            if ($this->history->hasOtherEvents($ids, [AssetEventType::Received, AssetEventType::Updated, AssetEventType::ConditionCorrected])) {
                throw InventoryException::make('reason', 'Sebagian barang sudah dipakai dalam transaksi lain (mis. mutasi atau peminjaman), jadi penerimaan tidak bisa dibatalkan.');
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
}
