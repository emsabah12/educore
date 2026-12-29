<?php

namespace Modules\Laundry\Application\Participant;

use Illuminate\Database\Eloquent\Builder;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Laundry\Domain\Participant\ParticipantStatus;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Daftar peserta laundry (PRD-014 §10), untuk petugas (per lembaga) dan untuk mitra (hanya pesertanya sendiri, §9).
 * Nama, NIS, dan kelas dibaca lewat kontrak Academic, sehingga saringan & halaman dihitung sesudah datanya lengkap;
 * jumlahnya ratusan sampai beberapa ribu per lembaga.
 *
 * @phpstan-type School array{organization_id: string, name: string, class_id: string|null, class: string|null}
 * @phpstan-type Row array{id: string, organization_id: string, enrollment_id: string, name: string, nisn: string|null, student_number: string|null, schools: list<School>, partner_id: string, partner: string, start_on: string, end_on: string|null, status: string, status_label: string, end_label: string|null, end_reason: string|null, can_switch: bool, can_stop: bool, can_cancel: bool}
 * @phpstan-type Page array{rows: list<Row>, total: int, people: int, page: int, last_page: int}
 */
final class ParticipantDirectory
{
    public const PER_PAGE = 50;

    public const STATUS_CURRENT = 'BERJALAN';

    public const STATUS_ENDED = 'SELESAI';

    public const STATUS_ALL = 'SEMUA';

    public const STATUSES = [self::STATUS_CURRENT, self::STATUS_ENDED, self::STATUS_ALL];

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly PartnerUnits $partners,
    ) {}

    /**
     * Semua peserta satu lembaga menurut status, urut nama.
     *
     * @return list<Row>
     */
    public function forOrganization(string $tenantId, string $organizationId, string $status): array
    {
        return $this->rows($tenantId, $status, fn (Builder $query): Builder => $query->where('organization_id', $organizationId));
    }

    /**
     * Peserta milik satu mitra di semua lembaganya. Yang batal tidak pernah dilayani mitra, jadi tidak ditampilkan.
     *
     * @return list<Row>
     */
    public function forPartner(string $tenantId, string $partnerId, string $status): array
    {
        return $this->rows($tenantId, $status, fn (Builder $query): Builder => $query->where('partner_id', $partnerId)
            ->where(fn (Builder $valid): Builder => $valid->whereNull('end_on')->orWhereColumn('end_on', '>=', 'start_on')));
    }

    /**
     * Cari pada nama, NISN, atau nomor induk.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    public static function search(array $rows, string $text): array
    {
        $text = mb_strtolower(trim($text));

        return $text === '' ? $rows : array_values(array_filter($rows, fn (array $row): bool => str_contains(mb_strtolower($row['name']), $text)
            || str_starts_with(mb_strtolower((string) $row['student_number']), $text)
            || str_starts_with((string) $row['nisn'], $text)));
    }

    /**
     * @param  list<Row>  $rows
     * @return Page
     */
    public static function page(array $rows, int $page): array
    {
        $last = max(1, (int) ceil(count($rows) / self::PER_PAGE));
        $page = max(1, min($page, $last));

        // `people`: santri yang ganti mitra punya dua periode tetapi dihitung satu orang.
        $people = count(array_unique(array_column($rows, 'enrollment_id')));

        return ['rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), 'total' => count($rows), 'people' => $people, 'page' => $page, 'last_page' => $last];
    }

    /**
     * @param  callable(Builder<Participant>): Builder<Participant>  $scope
     * @return list<Row>
     */
    private function rows(string $tenantId, string $status, callable $scope): array
    {
        $today = BusinessClock::todayString();
        $participants = $scope(Participant::query()->where('tenant_id', $tenantId))->orderByDesc('start_on')->orderByDesc('id')->get()
            ->filter(fn (Participant $row): bool => match ($status) {
                self::STATUS_CURRENT => $row->statusOn($today)->isCurrent(),
                self::STATUS_ENDED => ! $row->statusOn($today)->isCurrent(),
                default => true,
            });

        $enrollmentIds = array_values(array_unique($participants->map(fn (Participant $row): string => $row->enrollment_id)->all()));
        $students = $this->students->describe($tenantId, $enrollmentIds);
        $memberships = array_map(fn (array $entry): string => $entry['membership_id'], $this->students->enrollmentEntries($tenantId, $enrollmentIds));
        $schools = $this->students->schoolsOn($tenantId, array_values($memberships), $today);
        $partners = $this->partners->names($tenantId, array_values(array_unique($participants->map(fn (Participant $row): string => $row->partner_id)->all())));
        $organizations = Organization::query()->where('tenant_id', $tenantId)->pluck('name', 'id');
        $rows = [];

        foreach ($participants as $row) {
            $student = $students[$row->enrollment_id] ?? null;

            if ($student === null) {
                continue;
            }

            $labels = [];

            foreach ($schools[$memberships[$row->enrollment_id] ?? ''] ?? [] as $school) {
                // Lembaga penagih sendiri hanya ditulis bila memang punya kelas.
                if ($school['organization_id'] !== $row->organization_id || $school['class'] !== null) {
                    $labels[] = $school + ['name' => (string) ($organizations[$school['organization_id']] ?? '')];
                }
            }

            $current = $row->statusOn($today);
            $rows[] = [
                'id' => $row->id,
                'organization_id' => $row->organization_id,
                'enrollment_id' => $row->enrollment_id,
                'name' => $student['name'],
                'nisn' => $student['nisn'],
                'student_number' => $student['student_number'],
                'schools' => $labels,
                'partner_id' => $row->partner_id,
                'partner' => $partners[$row->partner_id] ?? '',
                'start_on' => $row->start_on->toDateString(),
                'end_on' => $current === ParticipantStatus::Void ? null : $row->end_on?->toDateString(),
                'status' => $current->value,
                'status_label' => $current->label(),
                'end_label' => $row->end_kind?->label(),
                'end_reason' => $row->end_reason,
                'can_switch' => $row->canSwitch(),
                'can_stop' => $row->canStop($today),
                'can_cancel' => $row->canCancel($today),
            ];
        }

        // Urut nama; periode terbaru lebih dulu untuk santri yang sama (urutan query dipertahankan, usort stabil).
        usort($rows, fn (array $a, array $b): int => strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return $rows;
    }
}
