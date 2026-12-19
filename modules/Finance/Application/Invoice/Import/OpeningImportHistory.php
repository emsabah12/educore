<?php

namespace Modules\Finance\Application\Invoice\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Domain\Invoice\InvoiceStatus;

/**
 * Riwayat impor tunggakan awal satu lembaga (PRD-003 §23, FN-9b): 20 terbaru, dengan jumlah tagihan yang sudah
 * dibatalkan dan yang sudah lunas sesudahnya.
 *
 * @phpstan-type HistoryRow array{id: string, created_at: string, file_name: string, invoice_count: int, total_amount: int, imported_by: string|null, voided: int, paid: int}
 */
final class OpeningImportHistory
{
    public const LIMIT = 20;

    /**
     * @return list<HistoryRow>
     */
    public function recent(string $tenantId, string $organizationId): array
    {
        $rows = DB::table('fn_invoice_imports as i')
            ->leftJoin('memberships as m', 'm.id', '=', 'i.imported_by_membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.organization_id', $organizationId)
            ->orderByDesc('i.created_at')
            ->orderByDesc('i.id')
            ->limit(self::LIMIT)
            ->get(['i.id', 'i.created_at', 'i.file_name', 'i.invoice_count', 'i.total_amount', 'p.name as imported_by']);

        if ($rows->isEmpty()) {
            return [];
        }

        $summaries = [];

        foreach (DB::table('fn_invoices')
            ->whereIn('import_id', $rows->pluck('id')->all())
            ->groupBy('import_id')
            ->get([
                'import_id',
                DB::raw("COUNT(*) FILTER (WHERE status = '".InvoiceStatus::Void->value."') AS voided"),
                DB::raw("COUNT(*) FILTER (WHERE status = '".InvoiceStatus::Paid->value."') AS paid"),
            ]) as $summary) {
            $summaries[(string) $summary->import_id] = $summary;
        }

        $result = [];

        foreach ($rows as $row) {
            $summary = $summaries[(string) $row->id] ?? null;
            $result[] = [
                'id' => (string) $row->id,
                // Waktu dikirim ISO 8601 dengan offset (sesi database UTC, lihat STATUS § Catatan teknis).
                'created_at' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
                'file_name' => (string) $row->file_name,
                'invoice_count' => (int) $row->invoice_count,
                'total_amount' => (int) $row->total_amount,
                'imported_by' => $row->imported_by === null ? null : (string) $row->imported_by,
                'voided' => $summary === null ? 0 : (int) $summary->voided,
                'paid' => $summary === null ? 0 : (int) $summary->paid,
            ];
        }

        return $result;
    }
}
