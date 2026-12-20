<?php

namespace Modules\Inventory\Application\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Domain\Stock\SupplyRequest;

/**
 * Batalkan barang keluar yang salah catat (PRD-013 §8.4): stok kembali lewat riwayat **Batal keluar** (riwayat lama
 * tetap). Bila barang keluar itu penyerahan permintaan, permintaannya kembali **Diajukan** agar bisa diserahkan
 * ulang atau ditolak.
 */
final class VoidIssue
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws InventoryException
     */
    public function handle(StockIssue $issue, mixed $reason, string $actorId): StockIssue
    {
        $text = is_string($reason) ? trim((string) preg_replace('/\s+/u', ' ', $reason)) : '';

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan pembatalan 5–300 karakter.');
        }

        return DB::transaction(function () use ($issue, $text, $actorId): StockIssue {
            $target = StockIssue::query()->withoutGlobalScope('tenant')->whereKey($issue->id)->lockForUpdate()->firstOrFail();

            if ($target->isVoided()) {
                throw InventoryException::make('reason', 'Barang keluar ini sudah dibatalkan.');
            }

            $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
            $lines = DB::table('inv_stock_movements')
                ->where('issue_id', $target->id)
                ->whereIn('type', [StockMovementType::Out->value, StockMovementType::Handed->value])
                ->orderBy('supply_id')
                ->get(['supply_id', 'quantity']);

            foreach ($lines as $line) {
                $this->ledger->apply(
                    $target->tenant_id,
                    $target->organization_id,
                    $target->location_id,
                    (string) $line->supply_id,
                    StockMovementType::OutVoided,
                    -(int) $line->quantity,
                    $today,
                    $actorId,
                    issueId: $target->id,
                );
            }

            $target->forceFill(['voided_at' => now(), 'voided_by' => $actorId, 'void_reason' => $text])->save();

            if ($target->request_id !== null) {
                SupplyRequest::query()->withoutGlobalScope('tenant')->whereKey($target->request_id)->update([
                    'status' => RequestStatus::Submitted->value,
                    'decided_by' => null,
                    'decided_at' => null,
                    'updated_at' => now(),
                ]);
                DB::table('inv_supply_request_lines')->where('request_id', $target->request_id)->update(['quantity_given' => null]);
            }

            $this->audit->record(
                InventoryAuditAction::STOCK_ISSUE_VOIDED,
                InventoryAuditAction::SUBJECT_ISSUE,
                $target->id,
                ['baris' => $lines->count(), 'permintaan' => $target->request_id !== null],
                organizationId: $target->organization_id,
                tenantId: $target->tenant_id,
            );

            return $target;
        });
    }
}
