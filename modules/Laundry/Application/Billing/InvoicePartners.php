<?php

namespace Modules\Laundry\Application\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeAudiences;

/**
 * Mitra per tagihan laundry (PRD-014 §6.2): mitra bulan itu = mitra pada akhir bulan, atau mitra terakhirnya bila
 * santri berhenti di tengah bulan.
 *
 * @phpstan-type Period array{partner_id: string, start: string, end: string|null}
 */
final class InvoicePartners
{
    public const VOID_REASON = 'Berhenti laundry (dibatalkan otomatis)';

    public function __construct(
        private readonly AudienceFees $fees,
    ) {}

    /**
     * Catat mitra tagihan yang baru terbit (di transaksi pembuatan tagihan).
     *
     * @param  list<array{id: string, enrollment_id: string, period: string, base_amount: int, partner_amount: int}>  $invoices
     */
    public function record(string $tenantId, string $organizationId, array $invoices): void
    {
        $periods = $this->periods($tenantId, array_values(array_unique(array_column($invoices, 'enrollment_id'))));
        $now = now();

        foreach (array_chunk($invoices, 500) as $chunk) {
            $rows = [];

            foreach ($chunk as $invoice) {
                $rows[] = [
                    'invoice_id' => $invoice['id'],
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'enrollment_id' => $invoice['enrollment_id'],
                    'partner_id' => self::partnerIn($periods[$invoice['enrollment_id']] ?? [], $invoice['period'])
                        ?? throw new LogicException('Tagihan laundry terbit untuk santri yang bukan peserta.'),
                    'period' => $invoice['period'],
                    'tariff' => $invoice['base_amount'],
                    'fee' => $invoice['base_amount'] - $invoice['partner_amount'],
                    'partner_amount' => $invoice['partner_amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('ld_invoice_partners')->insert($rows);
        }
    }

    /**
     * Samakan tagihan yang sudah terbit dengan kepesertaan terbaru santri ini (sesudah ganti mitra, berhenti, atau
     * batal): bulan yang masih diikuti → mitranya diperbarui, nominal tetap (§6.2 butir 4); bulan yang tidak lagi
     * diikuti dan belum ada pembayarannya → dibatalkan (butir 5). Mengembalikan jumlah tagihan yang dibatalkan.
     */
    public function sync(string $tenantId, string $enrollmentId): int
    {
        // Menunggu pembuatan tagihan yang sedang berjalan (LaundryFeeAudience), supaya tidak ada tagihan yang terlewat.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::lockKey($tenantId)]);
        $invoices = $this->fees->lockOpen($tenantId, FeeAudiences::LAUNDRY, $enrollmentId);

        if ($invoices === []) {
            return 0;
        }

        $periods = $this->periods($tenantId, [$enrollmentId])[$enrollmentId] ?? [];
        $void = [];

        foreach ($invoices as $invoice) {
            $partnerId = self::partnerIn($periods, $invoice['period']);

            if ($partnerId === null) {
                $void[] = $invoice['id'];

                continue;
            }

            DB::table('ld_invoice_partners')
                ->where('invoice_id', $invoice['id'])
                ->where('partner_id', '!=', $partnerId)
                ->update(['partner_id' => $partnerId, 'updated_at' => now()]);
        }

        return $this->fees->voidUnpaid($tenantId, FeeAudiences::LAUNDRY, $enrollmentId, $void, self::VOID_REASON);
    }

    public static function lockKey(string $tenantId): string
    {
        return "laundry-participants:{$tenantId}";
    }

    /**
     * @param  list<Period>  $periods  terbaru dulu
     * @param  string  $month  tanggal 1 bulan tagihan
     */
    private static function partnerIn(array $periods, string $month): ?string
    {
        $end = CarbonImmutable::parse($month)->endOfMonth()->toDateString();

        foreach ($periods as $period) {
            if ($period['start'] <= $end && ($period['end'] === null || $period['end'] >= $month)) {
                return $period['partner_id'];
            }
        }

        return null;
    }

    /**
     * Periode kepesertaan yang pernah berlaku, terbaru dulu.
     *
     * @param  list<string>  $enrollmentIds
     * @return array<string, list<Period>>
     */
    private function periods(string $tenantId, array $enrollmentIds): array
    {
        $periods = [];

        foreach (DB::table('ld_participants')
            ->where('tenant_id', $tenantId)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->where(fn ($query) => $query->whereNull('end_on')->orWhereColumn('end_on', '>=', 'start_on'))
            ->orderByDesc('start_on')
            ->get(['enrollment_id', 'partner_id', 'start_on', 'end_on']) as $row) {
            $periods[(string) $row->enrollment_id][] = [
                'partner_id' => (string) $row->partner_id,
                'start' => substr((string) $row->start_on, 0, 10),
                'end' => $row->end_on === null ? null : substr((string) $row->end_on, 0, 10),
            ];
        }

        return $periods;
    }
}
