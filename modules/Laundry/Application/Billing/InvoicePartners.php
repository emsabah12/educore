<?php

namespace Modules\Laundry\Application\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeAudience;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Contracts\FeeRejected;
use Modules\Partner\Contracts\PartnerEntitlements;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Mitra per tagihan laundry dan haknya (PRD-014 §6.2, §7): mitra bulan itu = mitra pada akhir bulan, atau mitra terakhirnya bila
 * santri berhenti di tengah bulan.
 *
 * @phpstan-import-type InvoiceState from FeeAudience
 *
 * @phpstan-type Period array{partner_id: string, start: string, end: string|null}
 */
final class InvoicePartners
{
    public const VOID_REASON = 'Berhenti laundry (dibatalkan otomatis)';

    public function __construct(
        private readonly AudienceFees $fees,
        private readonly PartnerEntitlements $entitlements,
        private readonly EnrolledStudents $students,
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
     * batal):
     *
     * - bulan yang masih diikuti → mitra dan haknya diperbarui, nominal tetap (§6.2 butir 4);
     * - bulan yang tidak lagi diikuti → haknya ditarik; tagihan yang belum ada pembayarannya dibatalkan (butir 5);
     * - tagihan yang haknya sudah masuk settlement tidak disentuh.
     *
     * @return array{voided: int, held: int} dibatalkan, dan sudah dibayar tetapi haknya ditahan
     */
    public function sync(string $tenantId, string $enrollmentId): array
    {
        // Menunggu pembuatan tagihan yang sedang berjalan (LaundryFeeAudience), supaya tidak ada tagihan yang terlewat.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::lockKey($tenantId)]);
        $void = [];
        $held = 0;

        foreach ($this->apply($tenantId, $this->fees->lockOpen($tenantId, FeeAudiences::LAUNDRY, $enrollmentId)) as $result) {
            if ($result['settlement'] === null && ! $result['participates']) {
                $result['invoice']['paid_amount'] === 0 ? $void[] = $result['invoice']['id'] : $held++;
            }
        }

        return ['voided' => $this->fees->voidUnpaid($tenantId, FeeAudiences::LAUNDRY, $enrollmentId, $void, self::VOID_REASON), 'held' => $held];
    }

    /**
     * Tagihan lunas, terbuka lagi, atau batal (PRD-014 §7).
     *
     * @param  list<InvoiceState>  $invoices
     *
     * @throws FeeRejected haknya sudah masuk settlement (PRD-015 §7 butir 7)
     */
    public function paymentChanged(string $tenantId, array $invoices): void
    {
        foreach ($this->apply($tenantId, $invoices) as $result) {
            if ($result['settlement'] !== null && ! $result['invoice']['paid']) {
                throw new FeeRejected('form', "Hak mitra dari {$result['invoice']['description']} sudah masuk penarikan {$result['settlement']}. Urutannya: batalkan realisasinya di Pengeluaran (bila sudah dibayar), batalkan penarikan itu, lalu ulangi di sini. Bila belum diperiksa, kasir cukup tidak mencentang hak ini.");
            }
        }
    }

    /**
     * Hak mitra ada hanya bila tagihannya lunas DAN santrinya peserta di bulan itu. Baru boleh dibayarkan sejak tanggal
     * lunas atau awal bulan tagihan, mana yang lebih akhir [OWNER 2026-12-29, OD-MT-10].
     *
     * @param  list<InvoiceState>  $invoices
     * @return list<array{invoice: InvoiceState, participates: bool, settlement: string|null}> `settlement` = nomor yang menahan perubahan
     */
    private function apply(string $tenantId, array $invoices): array
    {
        if ($invoices === []) {
            return [];
        }

        $enrollmentIds = array_values(array_unique(array_column($invoices, 'enrollment_id')));
        $periods = $this->periods($tenantId, $enrollmentIds);
        $copies = DB::table('ld_invoice_partners')->whereIn('invoice_id', array_column($invoices, 'id'))->get(['invoice_id', 'tariff', 'fee'])->keyBy('invoice_id');
        $students = array_filter($invoices, fn (array $invoice): bool => $invoice['paid']) === [] ? [] : $this->students->describe($tenantId, $enrollmentIds);
        $results = [];

        foreach ($invoices as $invoice) {
            $partnerId = self::partnerIn($periods[$invoice['enrollment_id']] ?? [], $invoice['period']);
            $copy = $copies->get($invoice['id']);

            if ($copy === null) {
                continue;
            }

            $settlement = $invoice['paid'] && $partnerId !== null
                ? $this->entitlements->record(
                    $tenantId, $partnerId, $invoice['organization_id'], PartnerUnits::LAUNDRY, $invoice['id'],
                    implode(' — ', array_filter([$students[$invoice['enrollment_id']]['name'] ?? null, $invoice['description']])),
                    (int) $copy->tariff, (int) $copy->fee, max((string) $invoice['paid_on'], $invoice['period']),
                )
                : $this->entitlements->withdraw($tenantId, PartnerUnits::LAUNDRY, $invoice['id']);

            if ($partnerId !== null && $settlement === null) {
                DB::table('ld_invoice_partners')->where('invoice_id', $invoice['id'])->where('partner_id', '!=', $partnerId)->update(['partner_id' => $partnerId, 'updated_at' => now()]);
            }

            $results[] = ['invoice' => $invoice, 'participates' => $partnerId !== null, 'settlement' => $settlement];
        }

        return $results;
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
