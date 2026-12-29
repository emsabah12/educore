<?php

namespace Modules\Laundry\Application\Report;

use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Laporan tagihan dan tunggakan laundry per mitra (PRD-014 §10, LD-3). Tagihan batal tidak dihitung. Tunggakan =
 * belum lunas dan sudah lewat jatuh tempo, sama dengan PRD-003 §17. Fee dan hak mitra sengaja tidak ada di sini,
 * karena izinnya berbeda (§9).
 *
 * @phpstan-type PartnerTotal array{partner_id: string, partner: string, students: int, invoices: int, amount: int, paid: int, outstanding: int, overdue: int}
 * @phpstan-type OverdueRow array{enrollment_id: string, name: string, student_number: string|null, partner_id: string, partner: string, months: list<string>, total: int}
 * @phpstan-type Report array{partners: list<PartnerTotal>, total: array{students: int, invoices: int, amount: int, paid: int, outstanding: int, overdue: int}, overdue: list<OverdueRow>}
 */
final class LaundryReport
{
    public function __construct(
        private readonly LaundryBills $bills,
        private readonly EnrolledStudents $students,
        private readonly PartnerUnits $partners,
    ) {}

    /**
     * @param  list<string>  $months
     * @return Report
     */
    public function build(string $tenantId, string $organizationId, array $months): array
    {
        $today = BusinessClock::todayString();
        $empty = ['invoices' => 0, 'amount' => 0, 'paid' => 0, 'outstanding' => 0, 'overdue' => 0];
        $total = $empty;
        $partners = [];
        $people = [];
        $overdue = [];

        foreach ($this->bills->forMonths($tenantId, $organizationId, $months) as $bill) {
            if ($bill['status'] === 'BATAL') {
                continue;
            }

            $partnerId = $bill['partner_id'];
            $left = $bill['amount'] - $bill['paid_amount'];
            $late = $left > 0 && $bill['due_date'] < $today ? $left : 0;
            $people[$partnerId][$bill['enrollment_id']] = true;
            $partners[$partnerId] ??= $empty;

            foreach (['invoices' => 1, 'amount' => $bill['amount'], 'paid' => $bill['paid_amount'], 'outstanding' => $left, 'overdue' => $late] as $key => $value) {
                $partners[$partnerId][$key] += $value;
                $total[$key] += $value;
            }

            if ($late > 0) {
                $key = "{$bill['enrollment_id']}:{$partnerId}";
                $overdue[$key] ??= ['enrollment_id' => $bill['enrollment_id'], 'partner_id' => $partnerId, 'months' => [], 'total' => 0];
                $overdue[$key]['months'][] = SchoolYearMonths::label($bill['period']);
                $overdue[$key]['total'] += $late;
            }
        }

        $names = $this->partners->names($tenantId, array_keys($partners));
        $students = $this->students->describe($tenantId, array_values(array_unique(array_column($overdue, 'enrollment_id'))));
        $partnerRows = [];

        foreach ($partners as $partnerId => $sums) {
            $partnerRows[] = ['partner_id' => $partnerId, 'partner' => $names[$partnerId] ?? '', 'students' => count($people[$partnerId])] + $sums;
        }

        $overdueRows = [];

        foreach ($overdue as $row) {
            $student = $students[$row['enrollment_id']] ?? null;
            $overdueRows[] = $row + ['name' => $student['name'] ?? '(santri tidak ditemukan)', 'student_number' => $student['student_number'] ?? null, 'partner' => $names[$row['partner_id']] ?? ''];
        }

        usort($partnerRows, fn (array $a, array $b): int => strcasecmp($a['partner'], $b['partner']));
        usort($overdueRows, fn (array $a, array $b): int => strcasecmp($a['partner'], $b['partner']) ?: strcasecmp($a['name'], $b['name']));

        // Santri yang ganti mitra dihitung di kedua mitra, tetapi satu orang di total.
        return ['partners' => $partnerRows, 'total' => ['students' => count(array_replace([], ...array_values($people)))] + $total, 'overdue' => $overdueRows];
    }
}
