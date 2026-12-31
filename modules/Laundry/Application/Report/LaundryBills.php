<?php

namespace Modules\Laundry\Application\Report;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeAudiences;

/**
 * Tagihan laundry beserta mitranya: satu baris per santri per bulan (PRD-014 §10, LD-3). Bila sebuah bulan punya
 * tagihan yang dibatalkan lalu diterbitkan ulang, yang berlaku yang dipakai.
 *
 * @phpstan-type Bill array{id: string, enrollment_id: string, partner_id: string, period: string, due_date: string, amount: int, paid_amount: int, status: 'LUNAS'|'TERBUKA'|'BATAL'}
 */
final class LaundryBills
{
    public function __construct(private readonly AudienceFees $fees) {}

    /**
     * @param  list<string>  $months
     * @return list<Bill>
     */
    public function forMonths(string $tenantId, string $organizationId, array $months): array
    {
        if ($months === []) {
            return [];
        }

        $bills = $this->fees->bills($tenantId, FeeAudiences::LAUNDRY, $organizationId, $months[0], $months[count($months) - 1]);
        $partners = [];

        foreach (array_chunk(array_column($bills, 'id'), 1000) as $ids) {
            foreach (DB::table('ld_invoice_partners')->whereIn('invoice_id', $ids)->pluck('partner_id', 'invoice_id') as $invoiceId => $partnerId) {
                $partners[(string) $invoiceId] = is_string($partnerId) ? $partnerId : '';
            }
        }

        $rows = [];

        foreach ($bills as $bill) {
            $key = "{$bill['enrollment_id']}:{$bill['period']}";

            if (! isset($partners[$bill['id']]) || ($bill['status'] === 'BATAL' && isset($rows[$key]) && $rows[$key]['status'] !== 'BATAL')) {
                continue;
            }

            $rows[$key] = [
                'id' => $bill['id'], 'enrollment_id' => $bill['enrollment_id'], 'partner_id' => $partners[$bill['id']], 'period' => $bill['period'], 'due_date' => $bill['due_date'],
                'amount' => $bill['amount'], 'paid_amount' => $bill['paid_amount'], 'status' => $bill['status'],
            ];
        }

        return array_values($rows);
    }
}
