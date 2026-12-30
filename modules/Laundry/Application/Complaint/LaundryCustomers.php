<?php

namespace Modules\Laundry\Application\Complaint;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Contracts\PartnerCustomers;

/**
 * Santri yang dilayani mitra laundry, untuk komplain (PRD-015 §8a, MT-3): peserta yang sudah mulai dan belum berhenti,
 * atau berhenti paling lama 30 hari lalu [ASUMSI], supaya masalah cucian terakhir masih bisa disampaikan.
 */
final class LaundryCustomers implements PartnerCustomers
{
    public const GRACE_DAYS = 30;

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly GuardianChildren $children,
    ) {}

    public function search(string $tenantId, string $organizationId, string $partnerId, string $query, int $limit): array
    {
        $enrollmentIds = [];

        foreach ($this->served($tenantId)->where('organization_id', $organizationId)->where('partner_id', $partnerId)->distinct()->pluck('enrollment_id') as $id) {
            $enrollmentIds[] = is_string($id) ? $id : '';
        }

        $text = mb_strtolower($query);
        $matches = array_filter($this->students->describe($tenantId, $enrollmentIds), fn (array $student): bool => str_contains(mb_strtolower($student['name']), $text)
            || str_starts_with(mb_strtolower((string) $student['student_number']), $text));
        uasort($matches, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $matches = array_slice($matches, 0, $limit, true);
        $entries = $this->students->enrollmentEntries($tenantId, array_keys($matches));
        $rows = [];

        foreach ($matches as $enrollmentId => $student) {
            if (isset($entries[$enrollmentId])) {
                $rows[] = ['membership_id' => $entries[$enrollmentId]['membership_id'], 'name' => $student['name'], 'student_number' => $student['student_number'], 'class' => $student['class']];
            }
        }

        return $rows;
    }

    public function serves(string $tenantId, string $organizationId, string $partnerId, string $studentMembershipId): bool
    {
        $enrollmentIds = $this->students->enrollmentIdsOfMember($tenantId, $studentMembershipId);

        return $this->served($tenantId)->where('organization_id', $organizationId)->where('partner_id', $partnerId)->whereIn('enrollment_id', $enrollmentIds)->exists();
    }

    public function guardianComplaintPath(string $tenantId, string $studentMembershipId): ?string
    {
        $studentId = $this->children->guardiansOfMember($tenantId, $studentMembershipId)['student_id'];

        return $studentId === null ? null : "/anak-saya/{$studentId}/komplain-laundry";
    }

    /**
     * Mitra laundry yang melayani santri ini (biasanya satu; dua bila baru saja ganti), terbaru dulu.
     *
     * @return list<array{partner_id: string, organization_id: string}>
     */
    public function partnersOf(string $tenantId, string $studentMembershipId): array
    {
        $rows = [];

        foreach ($this->served($tenantId)->whereIn('enrollment_id', $this->students->enrollmentIdsOfMember($tenantId, $studentMembershipId))
            ->orderByDesc('start_on')->get(['partner_id', 'organization_id']) as $row) {
            $rows["{$row->partner_id}:{$row->organization_id}"] = ['partner_id' => (string) $row->partner_id, 'organization_id' => (string) $row->organization_id];
        }

        return array_values($rows);
    }

    private function served(string $tenantId): Builder
    {
        $today = BusinessClock::today();

        return DB::table('ld_participants')->where('tenant_id', $tenantId)->where('start_on', '<=', $today->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('end_on')
                ->orWhere(fn (Builder $ended) => $ended->whereColumn('end_on', '>=', 'start_on')->where('end_on', '>=', $today->subDays(self::GRACE_DAYS)->toDateString())));
    }
}
