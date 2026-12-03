<?php

namespace Modules\Dormitory\Application\Violation;

use Modules\Academic\Contracts\AcademicYears;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Placement\ResidentEligibility;

/**
 * Tahun ajaran untuk poin pelanggaran (PRD-010 DM-11): tahun ajaran kalender lembaga pemilik asrama dan lembaga di
 * bawahnya. Nama sama digabung (mulai paling awal, akhir paling akhir), terbaru dulu.
 *
 * @phpstan-type ViolationYear array{name: string, start: string, end: string}
 */
final class ViolationYears
{
    /** @var array<string, list<ViolationYear>> */
    private array $cache = [];

    public function __construct(
        private readonly AcademicYears $years,
        private readonly ResidentEligibility $eligibility,
    ) {}

    /**
     * @return list<ViolationYear>
     */
    public function forOwner(string $tenantId, string $ownerId): array
    {
        $key = $tenantId.'|'.$ownerId;

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $byName = [];

        foreach ($this->eligibility->ownerNodeIds($tenantId, $ownerId) as $organizationId) {
            foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
                $current = $byName[$year['name']] ?? null;
                $byName[$year['name']] = [
                    'name' => $year['name'],
                    'start' => $current === null ? $year['start_date'] : min($current['start'], $year['start_date']),
                    'end' => $current === null ? $year['end_date'] : max($current['end'], $year['end_date']),
                ];
            }
        }

        $list = array_values($byName);
        usort($list, fn (array $a, array $b): int => [$b['start'], $b['name']] <=> [$a['start'], $a['name']]);

        return $this->cache[$key] = $list;
    }

    /**
     * Tahun ajaran yang memuat tanggal itu; null bila tidak ada.
     */
    public function nameFor(string $tenantId, string $ownerId, string $date): ?string
    {
        foreach ($this->forOwner($tenantId, $ownerId) as $year) {
            if ($year['start'] <= $date && $date <= $year['end']) {
                return $year['name'];
            }
        }

        return null;
    }

    /**
     * Tahun ajaran berjalan (memuat hari ini); bila tidak ada, yang terbaru yang sudah mulai.
     */
    public function current(string $tenantId, string $ownerId): ?string
    {
        $today = BusinessClock::todayString();

        foreach ($this->forOwner($tenantId, $ownerId) as $year) {
            if ($year['start'] <= $today) {
                return $year['name'];
            }
        }

        return null;
    }
}
