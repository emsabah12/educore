<?php

namespace Modules\Finance\Application\Discount\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat impor potongan satu lembaga (PRD-003 §27.6, FN-12): 20 terbaru.
 *
 * @phpstan-type HistoryRow array{id: string, created_at: string, file_name: string, year: string|null, row_count: int, created_count: int, replaced_count: int, applied: bool, invoices_changed: int, invoices_skipped: int, imported_by: string|null}
 */
final class DiscountImportHistory
{
    public const LIMIT = 20;

    /**
     * @return list<HistoryRow>
     */
    public function recent(string $tenantId, string $organizationId): array
    {
        $result = [];

        foreach (DB::table('fn_discount_imports as i')
            ->leftJoin('ac_academic_years as y', 'y.id', '=', 'i.academic_year_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'i.imported_by_membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.organization_id', $organizationId)
            ->orderByDesc('i.created_at')
            ->orderByDesc('i.id')
            ->limit(self::LIMIT)
            ->get(['i.*', 'y.name as year', 'p.name as imported_by']) as $row) {
            $result[] = [
                'id' => (string) $row->id,
                // Waktu dikirim ISO 8601 dengan offset (sesi database UTC, lihat STATUS § Catatan teknis).
                'created_at' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
                'file_name' => (string) $row->file_name,
                'year' => $row->year === null ? null : (string) $row->year,
                'row_count' => (int) $row->row_count,
                'created_count' => (int) $row->created_count,
                'replaced_count' => (int) $row->replaced_count,
                'applied' => (bool) $row->applied,
                'invoices_changed' => (int) $row->invoices_changed,
                'invoices_skipped' => (int) $row->invoices_skipped,
                'imported_by' => $row->imported_by === null ? null : (string) $row->imported_by,
            ];
        }

        return $result;
    }
}
