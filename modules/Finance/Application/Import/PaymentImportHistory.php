<?php

namespace Modules\Finance\Application\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat impor pembayaran satu lembaga (PRD-003 §22.1): 20 terbaru, dengan rentang nomor kuitansi yang dihasilkan dan
 * jumlah kuitansi yang sudah dibatalkan sesudahnya.
 *
 * @phpstan-type HistoryRow array{id: string, created_at: string, source: string, file_name: string, row_count: int, payment_count: int, total_amount: int, imported_by: string|null, first_receipt: string|null, last_receipt: string|null, voided: int}
 */
final class PaymentImportHistory
{
    public const LIMIT = 20;

    /**
     * @return list<HistoryRow>
     */
    public function recent(string $tenantId, string $organizationId): array
    {
        $rows = DB::table('fn_payment_imports as i')
            ->leftJoin('memberships as m', 'm.id', '=', 'i.imported_by_membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.organization_id', $organizationId)
            ->orderByDesc('i.created_at')
            ->orderByDesc('i.id')
            ->limit(self::LIMIT)
            ->get(['i.id', 'i.created_at', 'i.source', 'i.file_name', 'i.row_count', 'i.payment_count', 'i.total_amount', 'p.name as imported_by']);

        if ($rows->isEmpty()) {
            return [];
        }

        $receipts = [];

        foreach (DB::table('fn_payments')
            ->whereIn('import_id', $rows->pluck('id')->all())
            ->groupBy('import_id')
            ->get([
                'import_id',
                DB::raw('MIN(receipt_number) AS first_receipt'),
                DB::raw('MAX(receipt_number) AS last_receipt'),
                DB::raw("COUNT(*) FILTER (WHERE status = 'BATAL') AS voided"),
            ]) as $summary) {
            $receipts[(string) $summary->import_id] = $summary;
        }

        $result = [];

        foreach ($rows as $row) {
            $summary = $receipts[(string) $row->id] ?? null;
            $result[] = [
                'id' => (string) $row->id,
                // Waktu dikirim ISO 8601 dengan offset (sesi database UTC, lihat STATUS § Catatan teknis).
                'created_at' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
                'source' => (string) $row->source,
                'file_name' => (string) $row->file_name,
                'row_count' => (int) $row->row_count,
                'payment_count' => (int) $row->payment_count,
                'total_amount' => (int) $row->total_amount,
                'imported_by' => $row->imported_by === null ? null : (string) $row->imported_by,
                'first_receipt' => $summary === null ? null : (string) $summary->first_receipt,
                'last_receipt' => $summary === null ? null : (string) $summary->last_receipt,
                'voided' => $summary === null ? 0 : (int) $summary->voided,
            ];
        }

        return $result;
    }
}
