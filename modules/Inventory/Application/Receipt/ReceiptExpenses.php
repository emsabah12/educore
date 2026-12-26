<?php

namespace Modules\Inventory\Application\Receipt;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Contracts\ExpenseLinks;
use Modules\Finance\Contracts\ExpenseLinkUnavailable;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Asset\ReceiptKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Tautan penerimaan barang ke pengeluaran Keuangan (PRD-013 IV-13 §17, OD-IV-57 s.d. OD-IV-60) lewat kontrak publik
 * `Finance\Contracts\ExpenseLinks`. Hak akses (`inventory.items.manage` di lembaga pemilik) dicek pemanggil.
 *
 * Nilai tautan = nilai penerimaan saat ditautkan (aset: Σ nilai satuan × jumlah; habis pakai: Σ harga × jumlah).
 */
final class ReceiptExpenses
{
    public function __construct(
        private readonly ExpenseLinks $links,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Tautkan (atau ganti). Bisa dipanggil di dalam transaksi pencatatan penerimaan.
     *
     * @throws InventoryException
     */
    public function link(Receipt $receipt, mixed $expenseId, string $actorId, string $field = 'expense_id'): void
    {
        if (! is_string($expenseId) || $expenseId === '') {
            throw InventoryException::make($field, 'Pilih pengeluaran Keuangan.');
        }

        DB::transaction(function () use ($receipt, $expenseId, $actorId, $field): void {
            $target = Receipt::query()->withoutGlobalScope('tenant')->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($target->isVoided()) {
                throw InventoryException::make($field, 'Penerimaan ini sudah dibatalkan.');
            }

            if ($target->source !== AcquisitionSource::Purchase) {
                throw InventoryException::make($field, 'Hanya penerimaan bersumber Pembelian yang bisa ditautkan ke pengeluaran.');
            }

            $value = $this->value($target);
            [$count, $unit] = $this->size($target);

            try {
                $this->links->link(
                    $target->tenant_id,
                    $expenseId,
                    $target->organization_id,
                    ExpenseLinks::SOURCE_SARPRAS,
                    $target->id,
                    'Penerimaan barang '.self::shortDate($target->received_on->toDateString())." · {$count} {$unit}".($target->document_number ? " · nota {$target->document_number}" : ''),
                    "/sarpras/penerimaan/{$target->id}",
                    $value,
                    $actorId,
                );
            } catch (ExpenseLinkUnavailable $exception) {
                throw InventoryException::make($field, $exception->getMessage());
            }

            $previous = $target->expense_id;
            $target->forceFill(['expense_id' => $expenseId])->save();
            $this->audit->record(InventoryAuditAction::RECEIPT_EXPENSE_LINKED, InventoryAuditAction::SUBJECT_RECEIPT, $target->id, array_filter([
                'pengeluaran' => $expenseId, 'sebelumnya' => $previous !== $expenseId ? $previous : null, 'nilai' => $value,
            ], fn (mixed $item): bool => $item !== null), organizationId: $target->organization_id, tenantId: $target->tenant_id);
        });
    }

    /** Lepas tautan; `$silent` (penerimaan dibatalkan) tanpa audit tersendiri. */
    public function unlink(Receipt $receipt, string $actorId, bool $silent = false): void
    {
        DB::transaction(function () use ($receipt, $silent): void {
            $target = Receipt::query()->withoutGlobalScope('tenant')->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($target->expense_id === null) {
                return;
            }

            $previous = $target->expense_id;
            $this->links->unlink($target->tenant_id, ExpenseLinks::SOURCE_SARPRAS, $target->id);
            $target->forceFill(['expense_id' => null])->save();

            if (! $silent) {
                $this->audit->record(InventoryAuditAction::RECEIPT_EXPENSE_UNLINKED, InventoryAuditAction::SUBJECT_RECEIPT, $target->id, [
                    'pengeluaran' => $previous,
                ], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            }
        });
    }

    /**
     * Ringkasan pengeluaran bertaut (tanpa data rahasia Keuangan), atau null.
     *
     * @return array{id: string, organization_id: string|null, cash: string, category: string, description: string, realized_on: string, amount: int, linked: int, remaining: int}|null
     */
    public function summary(Receipt $receipt): ?array
    {
        return $receipt->expense_id === null ? null : $this->links->find($receipt->tenant_id, $receipt->expense_id);
    }

    /**
     * Calon pengeluaran untuk pop-up cari.
     *
     * @return list<array{id: string, organization_id: string|null, cash: string, category: string, description: string, realized_on: string, amount: int, linked: int, remaining: int}>
     */
    public function candidates(string $tenantId, string $organizationId, ?string $search): array
    {
        return $this->links->candidates($tenantId, $organizationId, $search);
    }

    public function value(Receipt $receipt): int
    {
        if ($receipt->kind === ReceiptKind::Supply) {
            return (int) DB::table('inv_stock_movements')->where('receipt_id', $receipt->id)->where('type', StockMovementType::In->value)
                ->selectRaw('coalesce(sum(coalesce(unit_price, 0) * quantity), 0) as value')->value('value');
        }

        return (int) DB::table('inv_assets')->where('receipt_id', $receipt->id)
            ->selectRaw('coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0) as value')->value('value');
    }

    /** "12 Des 2026" (label rujukan di Keuangan). */
    private static function shortDate(string $date): string
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return "{$day} {$months[$month - 1]} {$year}";
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function size(Receipt $receipt): array
    {
        if ($receipt->kind === ReceiptKind::Supply) {
            return [DB::table('inv_stock_movements')->where('receipt_id', $receipt->id)->where('type', StockMovementType::In->value)->count(), 'jenis barang'];
        }

        return [(int) DB::table('inv_assets')->where('receipt_id', $receipt->id)->sum(DB::raw('qty_good + qty_minor + qty_major')), 'barang'];
    }
}
