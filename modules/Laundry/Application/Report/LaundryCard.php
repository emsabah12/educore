<?php

namespace Modules\Laundry\Application\Report;

use Carbon\CarbonImmutable;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Participant\ParticipantDirectory;

/**
 * Kartu Laundri (PRD-014 §10, LD-3; FR-101 dokumen Laundry): satu mitra di satu lembaga, santri × bulan dalam satu
 * tahun ajaran. Isinya hanya keadaan tagihan laundry, tanpa nominal, supaya boleh dilihat mitra (§9).
 *
 * @phpstan-type CardRow array{enrollment_id: string, name: string, student_number: string|null, class: string, cells: list<string>}
 */
final class LaundryCard
{
    public const PAID = 'LUNAS';

    public const OVERDUE = 'TERLAMBAT';

    /** Sudah ditagih, belum jatuh tempo. */
    public const OPEN = 'BELUM';

    public const VOID = 'BATAL';

    /** Peserta di bulan itu, tetapi tagihannya belum dibuat. */
    public const UNBILLED = 'BELUM_DITAGIH';

    /** Bukan peserta mitra ini di bulan itu. */
    public const NONE = '';

    public function __construct(
        private readonly LaundryBills $bills,
        private readonly ParticipantDirectory $participants,
    ) {}

    /**
     * @param  list<string>  $months
     * @return list<CardRow> urut nama; santri tanpa isi di tahun ini tidak ikut
     */
    public function rows(string $tenantId, string $organizationId, string $partnerId, array $months): array
    {
        $today = BusinessClock::todayString();
        $billed = [];

        foreach ($this->bills->forMonths($tenantId, $organizationId, $months) as $bill) {
            // Bulan yang ditagih atas nama mitra lain dicatat sebagai kosong, supaya tidak terbaca "belum ditagih".
            $billed[$bill['enrollment_id']][$bill['period']] = $bill['partner_id'] !== $partnerId ? self::NONE : match (true) {
                $bill['status'] === 'LUNAS' => self::PAID,
                $bill['status'] === 'BATAL' => self::VOID,
                $bill['due_date'] < $today => self::OVERDUE,
                default => self::OPEN,
            };
        }

        $students = [];
        $owners = [];

        foreach ($this->participants->forOrganization($tenantId, $organizationId, ParticipantDirectory::STATUS_ALL) as $row) {
            $id = $row['enrollment_id'];
            $students[$id] ??= [
                'enrollment_id' => $id, 'name' => $row['name'], 'student_number' => $row['student_number'],
                'class' => implode(', ', array_map(fn (array $school): string => trim($school['name'].' '.($school['class'] ?? '')), $row['schools'])),
            ];

            if ($row['status'] === 'BATAL') {
                continue;
            }

            foreach ($months as $month) {
                if ($row['start_on'] <= CarbonImmutable::parse($month)->endOfMonth()->toDateString() && ($row['end_on'] === null || $row['end_on'] >= $month)) {
                    // Periode terbaru lebih dulu: mitra bulan itu = mitra terakhirnya (§6.2 butir 3).
                    $owners[$id][$month] ??= $row['partner_id'];
                }
            }
        }

        $rows = [];

        foreach ($students as $id => $student) {
            $cells = [];

            foreach ($months as $month) {
                $cells[] = $billed[$id][$month] ?? (($owners[$id][$month] ?? null) === $partnerId ? self::UNBILLED : self::NONE);
            }

            if (array_filter($cells, fn (string $cell): bool => $cell !== self::NONE) !== []) {
                $rows[] = $student + ['cells' => $cells];
            }
        }

        return $rows;
    }
}
