<?php

namespace Modules\Inventory\Application\Depreciation;

use Modules\Inventory\Domain\Depreciation\DepreciationMethod;

/**
 * Mesin hitung penyusutan per satuan (PRD-013 IV-14 §18.3). Murni (tanpa database), rupiah bulat.
 *
 * - Garis lurus: tiap bulan = sisa dasar ÷ sisa bulan (dibulatkan ke bawah); bulan terakhir menghabiskan sisa, sehingga
 *   nilai buku akhir tepat = residu. Bentuk "sisa ÷ sisa bulan" membuat perubahan pengaturan otomatis prospektif.
 * - Saldo menurun ganda: tarif tahunan 2 ÷ masa manfaat (tahun); tiap bulan = nilai buku awal tahun buku × tarif ÷ 12,
 *   tidak melewati residu; 12 bulan terakhir masa manfaat menghabiskan sisa rata per bulan.
 *
 * Bulan dinyatakan sebagai indeks (tahun × 12 + bulan − 1).
 */
final class DepreciationSchedule
{
    /**
     * @param  array{accumulated: int, months_done: int, book_at_fiscal_start: int|null}|null  $state  keadaan sebelum `$fromIndex`
     * @return array{accumulated: int, months_done: int, book_at_fiscal_start: int|null, amounts: array<int, int>}
     *                                                                                                             `amounts`: indeks bulan → penyusutan
     */
    public static function run(int $unitValue, int $residual, DepreciationMethod $method, int $lifeMonths, int $fromIndex, int $throughIndex, int $fiscalStartMonth, ?array $state = null): array
    {
        $accumulated = $state['accumulated'] ?? 0;
        $done = $state['months_done'] ?? 0;
        $bookAtFiscalStart = $state['book_at_fiscal_start'] ?? null;
        $base = max(0, $unitValue - max(0, $residual));
        $amounts = [];

        if ($method === DepreciationMethod::None || $lifeMonths < 1 || $base === 0) {
            return ['accumulated' => $accumulated, 'months_done' => $done, 'book_at_fiscal_start' => $bookAtFiscalStart, 'amounts' => []];
        }

        for ($index = $fromIndex; $index <= $throughIndex; $index++) {
            $remaining = $base - $accumulated;
            $monthsLeft = $lifeMonths - $done;

            if ($remaining <= 0 || $monthsLeft <= 0) {
                break;
            }

            if ($bookAtFiscalStart === null || ($index % 12) + 1 === $fiscalStartMonth) {
                $bookAtFiscalStart = $unitValue - $accumulated;
            }

            if ($method === DepreciationMethod::DecliningBalance && $monthsLeft > 12) {
                $amount = min($remaining, intdiv($bookAtFiscalStart * 2, $lifeMonths));
            } else {
                $amount = intdiv($remaining, $monthsLeft);
            }

            $accumulated += $amount;
            $done++;
            $amounts[$index] = $amount;
        }

        return ['accumulated' => $accumulated, 'months_done' => $done, 'book_at_fiscal_start' => $bookAtFiscalStart, 'amounts' => $amounts];
    }

    public static function index(int $year, int $month): int
    {
        return $year * 12 + $month - 1;
    }

    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** "Desember 2026" dari indeks. */
    public static function monthName(int $index): string
    {
        return self::MONTHS[$index % 12].' '.intdiv($index, 12);
    }

    /** Indeks dari "2026-12" atau "2026-12-01"; null bila tidak sah. */
    public static function parse(string $value): ?int
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])(-01)?$/', $value, $match) !== 1) {
            return null;
        }

        return self::index((int) $match[1], (int) $match[2]);
    }

    /** "2026-12-01" (hari pertama) dari indeks. */
    public static function firstDay(int $index): string
    {
        return self::label($index).'-01';
    }

    /** "2026-12-31" (hari terakhir) dari indeks. */
    public static function lastDay(int $index): string
    {
        $month = $index % 12 + 1;
        $year = intdiv($index, 12);

        return sprintf('%04d-%02d-%02d', $year, $month, (int) gmdate('t', (int) gmmktime(0, 0, 0, $month, 1, $year)));
    }

    /** "2026-12" dari indeks. */
    public static function label(int $index): string
    {
        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }
}
