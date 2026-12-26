<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Application\Fee\Rupiah;

/**
 * Tarif & potongan untuk membuat tagihan (PRD-003 §4, FN-2a/FN-2b), dipakai bersama tagihan bulanan dan
 * sekali bayar.
 *
 * - Tarif: bila jenis biaya punya tarif per angkatan di lembaga ini (FN-10a, §25.3), dipakai tarif angkatan santri
 *   (angkatan tanpa tarif = tidak ditagih). Tarif angkatan sekolah santri didahulukan, lalu tarif angkatan semua sekolah
 *   (FN-11, §26.3, OD-FN-29); selain itu tingkat kelas siswa didahulukan, lalu "semua tingkat".
 * - Potongan: persen dibulatkan ke bawah ke rupiah; nominal maks. sebesar tarif. Potongan dengan bulan mulai berlaku
 *   (FN-7a, §24.2) hanya dipasang pada tagihan bulanan sejak bulan itu.
 */
final class InvoicePricing
{
    /** @var array<int|string, int> tingkat → nominal; 'all' = semua tingkat */
    private array $rates = [];

    /** @var array<int, array<string, int>> angkatan → sekolah ('' = semua sekolah, FN-11) → nominal; kosong = tarif biasa */
    private array $cohortRates = [];

    /** @var array<string, array{percent: int|null, amount: int|null, starts_on: string|null}> pendaftaran → potongan */
    private array $discounts = [];

    public static function load(string $typeId, string $organizationId, string $yearId): self
    {
        $pricing = new self;

        foreach (DB::table('fn_fee_rates')->where('fee_type_id', $typeId)->where('organization_id', $organizationId)->where('academic_year_id', $yearId)->get(['grade', 'amount']) as $rate) {
            $pricing->rates[$rate->grade === null ? 'all' : (int) $rate->grade] = (int) $rate->amount;
        }

        foreach (DB::table('fn_fee_cohort_rates')->where('fee_type_id', $typeId)->where('organization_id', $organizationId)->get(['cohort', 'school_organization_id', 'amount']) as $rate) {
            $pricing->cohortRates[(int) $rate->cohort][(string) ($rate->school_organization_id ?? '')] = (int) $rate->amount;
        }

        foreach (DB::table('fn_discounts')->where('fee_type_id', $typeId)->where('organization_id', $organizationId)->where('academic_year_id', $yearId)->get(['enrollment_id', 'percent', 'amount', 'starts_on']) as $discount) {
            $pricing->discounts[(string) $discount->enrollment_id] = [
                'percent' => $discount->percent === null ? null : (int) $discount->percent,
                'amount' => $discount->amount === null ? null : (int) $discount->amount,
                'starts_on' => $discount->starts_on === null ? null : substr((string) $discount->starts_on, 0, 10),
            ];
        }

        return $pricing;
    }

    /**
     * Jenis biaya ini memakai tarif per angkatan di lembaga ini (FN-10a).
     */
    public function byCohort(): bool
    {
        return $this->cohortRates !== [];
    }

    /**
     * Harga satu tagihan, atau null bila tidak ada tarif untuk tingkat ini (atau, bila bertarif angkatan, untuk
     * angkatan `$cohort` di sekolah `$school` maupun semua sekolah). `$period` = tanggal 1 bulan tagihan bulanan
     * (null untuk sekali bayar): potongan yang mulai berlaku sesudah bulan itu tidak dipasang.
     *
     * @return array{base_amount: int, discount_amount: int, discount_label: string|null, amount: int}|null
     */
    public function price(string $enrollmentId, ?int $grade, ?string $period = null, ?int $cohort = null, ?string $school = null): ?array
    {
        $base = $this->byCohort()
            ? ($cohort === null ? null : (($school !== null ? ($this->cohortRates[$cohort][$school] ?? null) : null) ?? $this->cohortRates[$cohort][''] ?? null))
            : (($grade !== null ? ($this->rates[$grade] ?? null) : null) ?? ($this->rates['all'] ?? null));

        if ($base === null) {
            return null;
        }

        $discount = $this->discounts[$enrollmentId] ?? null;

        if ($discount !== null && $period !== null && $discount['starts_on'] !== null && $period < $discount['starts_on']) {
            $discount = null;
        }

        return ['base_amount' => $base] + self::discounted($base, $discount);
    }

    /**
     * Potongan atas satu tarif (dipakai juga saat menerapkan potongan ke tagihan yang sudah dibuat, FN-7a).
     *
     * @param  array{percent: int|null, amount: int|null}|null  $discount
     * @return array{discount_amount: int, discount_label: string|null, amount: int}
     */
    public static function discounted(int $base, ?array $discount): array
    {
        $amount = 0;
        $label = null;

        if ($discount !== null && $discount['percent'] !== null) {
            $amount = intdiv($base * $discount['percent'], 100);
            $label = "{$discount['percent']}%";
        } elseif ($discount !== null && $discount['amount'] !== null) {
            $amount = min($discount['amount'], $base);
            $label = Rupiah::format($discount['amount']);
        }

        return ['discount_amount' => $amount, 'discount_label' => $label, 'amount' => $base - $amount];
    }
}
