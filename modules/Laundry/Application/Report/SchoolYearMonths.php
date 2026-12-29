<?php

namespace Modules\Laundry\Application\Report;

use Carbon\CarbonImmutable;
use Modules\Academic\Contracts\AcademicYears;

/**
 * Tahun ajaran sebuah lembaga dan bulan-bulannya, untuk Kartu Laundri dan laporan (PRD-014 §10, LD-3).
 *
 * @phpstan-type Year array{id: string, name: string, months: list<string>}
 */
final class SchoolYearMonths
{
    private const MAX_MONTHS = 12;

    private const NAMES = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(private readonly AcademicYears $years) {}

    /**
     * @return array{options: list<array{value: string, label: string}>, current: string|null}
     */
    public function options(string $tenantId, string $organizationId): array
    {
        $options = [];
        $current = null;

        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            $options[] = ['value' => $year['id'], 'label' => $year['name']];
            $current = $year['is_current'] ? $year['id'] : $current;
        }

        return ['options' => $options, 'current' => $current ?? ($options[0]['value'] ?? null)];
    }

    /**
     * @return Year|null `months` = tanggal 1 tiap bulan, urut
     */
    public function find(string $tenantId, string $organizationId, string $yearId): ?array
    {
        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            if ($year['id'] !== $yearId) {
                continue;
            }

            $months = [];
            $month = CarbonImmutable::parse($year['start_date'])->startOfMonth();
            $end = CarbonImmutable::parse($year['end_date']);

            while ($month <= $end && count($months) < self::MAX_MONTHS) {
                $months[] = $month->toDateString();
                $month = $month->addMonth();
            }

            return ['id' => $year['id'], 'name' => $year['name'], 'months' => $months];
        }

        return null;
    }

    /** "2026-12-01" → "Desember 2026". */
    public static function label(string $month): string
    {
        return self::NAMES[(int) substr($month, 5, 2) - 1].' '.substr($month, 0, 4);
    }
}
