<?php

namespace Modules\Finance\Application\Fee;

use Modules\Core\Support\BusinessClock;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;

/**
 * Angkatan tarif (PRD-003 §25.3, FN-10a): tahun awal tahun ajaran masuk, mis. 2023 = "2023/2024".
 * Disimpan sebagai angka agar angkatan lama tidak perlu ada di kalender akademik.
 */
final class Cohort
{
    public const MIN = 2000;

    public const MAX = 2100;

    /** Pilihan angkatan di form: tahun ajaran berjalan s.d. sekian tahun ke belakang. */
    public const OPTIONS_BACK = 15;

    public static function label(int $cohort): string
    {
        return $cohort.'/'.($cohort + 1);
    }

    /**
     * Angkatan untuk tanggal masuk: tahun ajaran kalender lembaga yang memuat tanggal itu; di luar kalender,
     * memakai batas awal tahun ajaran (bulan-tanggal) dari tahun ajaran terbaru. Lembaga tanpa kalender → null.
     *
     * @param  list<array{start_date: string, end_date: string}>  $years  tahun ajaran kalender lembaga, terbaru dulu
     */
    public static function forDate(string $date, array $years): ?int
    {
        foreach ($years as $year) {
            if ($year['start_date'] <= $date && $date <= $year['end_date']) {
                return (int) substr($year['start_date'], 0, 4);
            }
        }

        if ($years === []) {
            return null;
        }

        $boundary = substr($years[0]['start_date'], 5, 5);
        $calendarYear = (int) substr($date, 0, 4);
        $cohort = substr($date, 5, 5) >= $boundary ? $calendarYear : $calendarYear - 1;

        return $cohort >= self::MIN && $cohort <= self::MAX ? $cohort : null;
    }

    /**
     * Pilihan angkatan: dari tahun ajaran berjalan (atau tahun kalender ini) mundur {@see OPTIONS_BACK} tahun.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(?int $current): array
    {
        $current ??= (int) substr(BusinessClock::todayString(), 0, 4);
        $options = [];

        for ($cohort = $current + 1; $cohort >= max(self::MIN, $current - self::OPTIONS_BACK); $cohort--) {
            $options[] = ['value' => (string) $cohort, 'label' => self::label($cohort)];
        }

        return $options;
    }

    /**
     * @throws FinanceException
     */
    public static function parse(mixed $value, string $field = 'cohort'): int
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        if (preg_match('/^\d{4}$/', $text) !== 1 || (int) $text < self::MIN || (int) $text > self::MAX) {
            throw FinanceException::make($field, 'Pilih angkatan (tahun ajaran masuk).');
        }

        return (int) $text;
    }
}
