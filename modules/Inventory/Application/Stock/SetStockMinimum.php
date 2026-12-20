<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;

/**
 * Atur stok minimum satu baris saldo (lembaga × gudang × barang), PRD-013 §8.6 (IV-4c). Kosong = tanpa minimum.
 * Hak akses (izin kelola di lembaga pemilik) dicek pemanggil.
 *
 * [ASUMSI IV-4c] Bila saldo sudah ≤ minimum saat minimum diatur, tidak ada email (petugas sedang melihatnya sendiri);
 * penanda ditandai agar penurunan berikutnya juga tidak mengirim email sampai saldo naik lagi di atas minimum.
 */
final class SetStockMinimum
{
    public const MAX = 1_000_000;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws InventoryException
     */
    public function handle(string $tenantId, string $balanceId, mixed $minimum, string $actorId): void
    {
        $value = $this->parse($minimum);

        DB::transaction(function () use ($tenantId, $balanceId, $value): void {
            $row = DB::table('inv_stock_balances')->where('tenant_id', $tenantId)->where('id', $balanceId)->lockForUpdate()->first(['id', 'organization_id', 'quantity', 'minimum']);

            if ($row === null) {
                throw InventoryException::make('minimum', 'Baris stok tidak ditemukan.');
            }

            $low = $value !== null && (int) $row->quantity <= $value;
            DB::table('inv_stock_balances')->where('id', $balanceId)->update([
                'minimum' => $value,
                'low_notified_at' => $low ? now() : null,
                'updated_at' => now(),
            ]);

            $this->audit->record(
                InventoryAuditAction::STOCK_MINIMUM_SET,
                InventoryAuditAction::SUBJECT_BALANCE,
                $balanceId,
                ['minimum' => ['dari' => $row->minimum === null ? null : (int) $row->minimum, 'ke' => $value]],
                organizationId: (string) $row->organization_id,
                tenantId: $tenantId,
            );
        });
    }

    private function parse(mixed $minimum): ?int
    {
        if ($minimum === null || (is_string($minimum) && trim($minimum) === '')) {
            return null;
        }

        $text = is_int($minimum) ? (string) $minimum : (is_string($minimum) ? trim($minimum) : '');

        if (preg_match('/^\d{1,7}$/', $text) !== 1 || (int) $text > self::MAX) {
            throw InventoryException::make('minimum', 'Isi stok minimum dengan bilangan bulat 0–1.000.000, atau kosongkan.');
        }

        return (int) $text;
    }
}
