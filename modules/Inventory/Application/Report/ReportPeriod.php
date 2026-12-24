<?php

namespace Modules\Inventory\Application\Report;

use Carbon\CarbonImmutable;
use Modules\Core\Support\BusinessClock;

/**
 * Periode rekap Sarpras (PRD-013 §13.6–§13.7): satu bulan (`bulan=YYYY-MM`) atau rentang tanggal (`dari`, `sampai`)
 * paling panjang 12 bulan. Bawaan = bulan berjalan sampai hari ini. Tanggal di masa depan dipotong ke hari ini; isian
 * yang tidak sah kembali ke bawaan (tanpa galat), dengan `notice` yang menjelaskan.
 */
final class ReportPeriod
{
    public const MAX_MONTHS = 12;

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?string $month,
        public readonly ?string $notice,
    ) {}

    public static function fromQuery(mixed $month, mixed $from, mixed $to): self
    {
        $today = BusinessClock::today();

        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1) {
            $start = CarbonImmutable::createFromFormat('!Y-m', $month, BusinessClock::timezone());

            if ($start !== null && $start->lessThanOrEqualTo($today)) {
                $end = $start->endOfMonth()->startOfDay();

                return new self($start, $end->greaterThan($today) ? $today : $end, $month, null);
            }
        }

        $start = self::date($from);
        $end = self::date($to);

        if ($start !== null && $end !== null) {
            $end = $end->greaterThan($today) ? $today : $end;

            if ($start->greaterThan($end)) {
                return self::current($today, 'Tanggal awal sesudah tanggal akhir; ditampilkan bulan berjalan.');
            }

            if ($start->addMonthsNoOverflow(self::MAX_MONTHS)->lessThanOrEqualTo($end)) {
                return self::current($today, 'Rentang paling panjang 12 bulan; ditampilkan bulan berjalan.');
            }

            return new self($start, $end, null, null);
        }

        return self::current($today, null);
    }

    /** @return array{bulan: string|null, dari: string, sampai: string, notice: string|null} */
    public function toArray(): array
    {
        return ['bulan' => $this->month, 'dari' => $this->from->toDateString(), 'sampai' => $this->to->toDateString(), 'notice' => $this->notice];
    }

    public function label(): string
    {
        return $this->from->format('d/m/Y').' – '.$this->to->format('d/m/Y');
    }

    private static function current(CarbonImmutable $today, ?string $notice): self
    {
        return new self($today->startOfMonth(), $today, $today->format('Y-m'), $notice);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, BusinessClock::timezone());

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}
