<?php

namespace Modules\Laundry\Application\Billing;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Partner\Contracts\PartnerBillings;

/**
 * Bagian mitra dari tagihan laundry (PRD-014 §8, PRD-015 §7.2 MT-4), dari salinan di tiap tagihan. Keuangan hanya
 * ditanya tagihan yang batal dan yang belum lunas, supaya tetap cepat walau riwayatnya bertahun-tahun.
 */
final class LaundryPartnerBillings implements PartnerBillings
{
    public function __construct(private readonly AudienceFees $fees) {}

    public function totals(string $tenantId, ?array $organizationIds, ?string $partnerId, string $asOf): array
    {
        $invoices = fn (): Builder => DB::table('ld_invoice_partners')->where('tenant_id', $tenantId)->where('period', '<=', $asOf)
            ->when($organizationIds !== null, fn (Builder $query) => $query->whereIn('organization_id', $organizationIds ?? []))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('partner_id', $partnerId));
        $unsettled = $this->fees->unsettled($tenantId, FeeAudiences::LAUNDRY, $organizationIds, $asOf);
        $sumOf = function (array $invoiceIds) use ($invoices): array {
            $sums = [];

            foreach (array_chunk($invoiceIds, 1000) as $ids) {
                foreach ($this->sums($invoices()->whereIn('invoice_id', $ids)) as $key => $amount) {
                    $sums[$key] = ($sums[$key] ?? 0) + $amount;
                }
            }

            return $sums;
        };
        $void = $sumOf($unsettled['void']);
        $unpaid = $sumOf($unsettled['open']);
        $rows = [];

        foreach ($this->sums($invoices()) as $key => $amount) {
            [$partner, $organization] = explode(':', $key);
            $rows[] = ['partner_id' => $partner, 'organization_id' => $organization, 'issued' => $amount - ($void[$key] ?? 0), 'unpaid' => $unpaid[$key] ?? 0];
        }

        return $rows;
    }

    /**
     * @return array<string, int> "mitra:lembaga" → bagian mitra
     */
    private function sums(Builder $query): array
    {
        $sums = [];

        foreach ($query->groupBy('partner_id', 'organization_id')->get(['partner_id', 'organization_id', DB::raw('sum(partner_amount) as total')]) as $row) {
            $sums["{$row->partner_id}:{$row->organization_id}"] = (int) $row->total;
        }

        return $sums;
    }
}
