<?php

namespace Modules\Partner\Application\Settlement;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Partner\Contracts\PartnerEntitlements;
use Modules\Partner\Domain\Settlement\SettlementStatus;
use stdClass;

/**
 * Isi kontrak PartnerEntitlements (PRD-015 §7 butir 1 & 7, MT-2).
 */
final class EntitlementLedger implements PartnerEntitlements
{
    public function record(string $tenantId, string $partnerId, string $organizationId, string $kind, string $sourceId, string $description, int $gross, int $fee, string $availableOn): ?string
    {
        // Seluruh tarif menjadi fee pesantren: tidak ada yang perlu dibayarkan.
        if ($gross - $fee <= 0) {
            return null;
        }

        $values = [
            'partner_id' => $partnerId, 'organization_id' => $organizationId, 'description' => mb_substr($description, 0, 300),
            'gross' => $gross, 'fee' => $fee, 'net' => $gross - $fee, 'available_on' => $availableOn, 'withdrawn_at' => null, 'updated_at' => now(),
        ];
        // Dua transaksi bersamaan untuk sumber yang sama: yang kedua menunggu, lalu memperbarui barisnya.
        DB::table('pt_entitlements')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'kind' => $kind, 'source_id' => $sourceId, 'created_at' => now(),
        ] + $values);
        $current = $this->lock($tenantId, $kind, $sourceId);

        if ($current === null) {
            return null;
        }

        if ($current->settlement_id !== null) {
            return $this->numberOf((string) $current->settlement_id);
        }

        DB::table('pt_entitlements')->where('id', $current->id)->update($values);

        return null;
    }

    public function withdraw(string $tenantId, string $kind, string $sourceId): ?string
    {
        $current = $this->lock($tenantId, $kind, $sourceId);

        if ($current === null || $current->withdrawn_at !== null) {
            return null;
        }

        if ($current->settlement_id !== null) {
            return $this->numberOf((string) $current->settlement_id);
        }

        DB::table('pt_entitlements')->where('id', $current->id)->update(['withdrawn_at' => now(), 'updated_at' => now()]);

        return null;
    }

    public function payouts(string $tenantId, string $kind, array $sourceIds): array
    {
        $payouts = [];

        foreach (array_chunk($sourceIds, 1000) as $ids) {
            foreach (DB::table('pt_entitlements as e')->leftJoin('pt_settlements as s', 's.id', '=', 'e.settlement_id')
                ->where('e.tenant_id', $tenantId)->where('e.kind', $kind)->whereIn('e.source_id', $ids)->whereNull('e.withdrawn_at')
                ->get(['e.source_id', 'e.settlement_id', 's.status', 's.paid_on']) as $row) {
                $paid = $row->status === SettlementStatus::Paid->value;
                $payouts[(string) $row->source_id] = [
                    'status' => $row->settlement_id === null ? self::PAYOUT_READY : ($paid ? self::PAYOUT_PAID : self::PAYOUT_IN_PROCESS),
                    'paid_on' => $paid ? substr((string) $row->paid_on, 0, 10) : null,
                ];
            }
        }

        return $payouts;
    }

    private function lock(string $tenantId, string $kind, string $sourceId): ?stdClass
    {
        return DB::table('pt_entitlements')->where('tenant_id', $tenantId)->where('kind', $kind)->where('source_id', $sourceId)
            ->lockForUpdate()->first(['id', 'settlement_id', 'withdrawn_at']);
    }

    private function numberOf(string $settlementId): string
    {
        return (string) DB::table('pt_settlements')->where('id', $settlementId)->value('number');
    }
}
