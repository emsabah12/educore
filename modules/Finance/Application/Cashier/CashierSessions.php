<?php

namespace Modules\Finance\Application\Cashier;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\LinkedExpenseApprovers;
use Modules\Finance\Domain\Cash\CashEntrySource;
use Modules\Finance\Domain\Cash\ExpenseStatus;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Domain\Payment\PaymentStatus;
use Modules\Finance\Domain\Savings\SavingsEntryKind;
use stdClass;

/**
 * Baca sesi kasir untuk halaman, laporan, dan kartu Beranda (PRD-017 §9, TK-1 & TK-2). Hak akses dicek pemanggil.
 *
 * @phpstan-type SessionRow array{id: string, organization_id: string, organization: string, cashier: string, cashier_membership_id: string, date: string, status: string, status_label: string, stale: bool, opening_amount: int, cash_in: int|null, cash_out: int|null, expected_amount: int|null, counted_amount: int|null, difference: int|null, final_difference: int|null}
 * @phpstan-type SessionDetail array{id: string, organization_id: string, organization: string, cashier: string, cashier_membership_id: string, date: string, status: string, status_label: string, stale: bool, opening_amount: int, cash_in: int|null, cash_out: int|null, expected_amount: int|null, counted_amount: int|null, difference: int|null, final_difference: int|null, counts: list<array{value: int, pieces: int}>, first_counted_amount: int|null, count_attempts: int, difference_note: string|null, opened_time: string, closed_time: string|null, current_expected: int|null, verified_amount: int|null, verified_note: string|null, verified_by: string|null, verified_on: string|null, returned_note: string|null, returned_by: string|null, return_count: int}
 * @phpstan-type SessionMove array{id: string, label: string, number: string|null, name: string, method: string, cash: bool, amount: int, time: string, status: string, corrected: bool, url: string|null}
 */
final class CashierSessions
{
    public const PER_PAGE = 20;

    /** Saringan daftar: menunggu diperiksa atau lupa ditutup, bukan sesi sendiri. */
    public const FILTER_PENDING = 'PERLU';

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly CashierDrawer $drawer,
        private readonly LinkedExpenseApprovers $approvers,
    ) {}

    /**
     * Sesi milik $membershipId, ditambah semua sesi di $verifyIds; terbaru dulu.
     *
     * @param  list<string>  $verifyIds  lembaga yang boleh diperiksa
     * @param  array{date?: string|null, cashier?: string|null, status?: string|null}  $filters
     * @return array{rows: list<SessionRow>, total: int, page: int, last_page: int}
     */
    public function list(string $tenantId, string $membershipId, array $verifyIds, int $page, array $filters = []): array
    {
        $status = $filters['status'] ?? null;
        $query = $this->visible($tenantId, $membershipId, $verifyIds)
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->where('s.business_date', $date))
            ->when($filters['cashier'] ?? null, fn (Builder $query, string $cashier) => $query->where('s.cashier_membership_id', $cashier))
            ->when($status !== null && $status !== self::FILTER_PENDING, fn (Builder $query) => $query->where('s.status', $status))
            ->when($status === self::FILTER_PENDING, fn (Builder $query) => $this->pending($query, $membershipId, $verifyIds));
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);
        $rows = [];

        foreach ($query->orderByDesc('s.opened_at')->orderByDesc('s.id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get(self::COLUMNS) as $row) {
            $rows[] = self::row($row);
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $last];
    }

    /**
     * Kasir yang punya sesi di daftar ini, untuk saringan.
     *
     * @param  list<string>  $verifyIds
     * @return list<array{value: string, label: string}>
     */
    public function cashiers(string $tenantId, string $membershipId, array $verifyIds): array
    {
        $options = [];

        foreach ($this->visible($tenantId, $membershipId, $verifyIds)->distinct()->orderBy('p.name')->get(['s.cashier_membership_id', 'p.name']) as $row) {
            $options[] = ['value' => (string) $row->cashier_membership_id, 'label' => (string) $row->name];
        }

        return $options;
    }

    /**
     * Untuk kartu Beranda bendahara: sesi yang menunggu diperiksa dan yang lupa ditutup.
     *
     * @param  list<string>  $verifyIds
     * @return array{closed: int, stale: int}
     */
    public function pendingCounts(string $tenantId, string $membershipId, array $verifyIds): array
    {
        $rows = $this->pending($this->query($tenantId), $membershipId, $verifyIds);

        return ['closed' => (clone $rows)->where('s.status', CashierSessionStatus::Closed->value)->count(), 'stale' => $rows->where('s.status', '!=', CashierSessionStatus::Closed->value)->count()];
    }

    /**
     * Sesi milik kasir ini yang dikembalikan bendahara dan harus dihitung ulang.
     *
     * @return list<array{id: string, date: string, organization: string}>
     */
    public function returned(string $tenantId, string $membershipId): array
    {
        $rows = [];

        foreach ($this->query($tenantId)->where('s.cashier_membership_id', $membershipId)->where('s.status', CashierSessionStatus::Returned->value)->orderBy('s.business_date')->get(['s.id', 's.business_date', 'o.name']) as $row) {
            $rows[] = ['id' => (string) $row->id, 'date' => substr((string) $row->business_date, 0, 10), 'organization' => (string) $row->name];
        }

        return $rows;
    }

    /**
     * @return SessionDetail|null
     */
    public function find(string $tenantId, string $sessionId): ?array
    {
        $row = Str::isUuid($sessionId)
            ? $this->query($tenantId)->where('s.id', $sessionId)->first([...self::COLUMNS, 's.counts', 's.first_counted_amount', 's.count_attempts', 's.difference_note', 's.opened_at', 's.closed_at', 's.verified_note', 's.verified_at', 's.verified_by_membership_id', 's.returned_note', 's.returned_by_membership_id', 's.return_count'])
            : null;

        if ($row === null) {
            return null;
        }

        $decoded = $row->counts === null ? [] : json_decode((string) $row->counts, true);
        $counts = [];

        foreach (ManageCashierSessions::DENOMINATIONS as $denomination) {
            $pieces = is_array($decoded) ? (int) ($decoded[$denomination] ?? 0) : 0;

            if ($pieces > 0) {
                $counts[] = ['value' => $denomination, 'pieces' => $pieces];
            }
        }

        return self::row($row) + [
            'counts' => $counts,
            'first_counted_amount' => $row->first_counted_amount === null ? null : (int) $row->first_counted_amount,
            'count_attempts' => (int) $row->count_attempts,
            'difference_note' => $row->difference_note === null ? null : (string) $row->difference_note,
            'opened_time' => self::time((string) $row->opened_at),
            'closed_time' => $row->closed_at === null ? null : self::time((string) $row->closed_at),
            // Angka sistem sesudah koreksi; dibekukan saat diperiksa. Selama uangnya belum dihitung tetap null (§4).
            'current_expected' => match (true) {
                $row->verified_expected !== null => (int) $row->verified_expected,
                $row->expected_amount === null => null,
                default => $this->drawer->totals((string) $row->id)['expected'],
            },
            'verified_amount' => $row->verified_amount === null ? null : (int) $row->verified_amount,
            'verified_note' => $row->verified_note === null ? null : (string) $row->verified_note,
            'verified_by' => $this->memberName($row->verified_by_membership_id),
            'verified_on' => $row->verified_at === null ? null : CarbonImmutable::parse((string) $row->verified_at)->setTimezone(BusinessClock::timezone())->toDateString(),
            'returned_note' => $row->returned_note === null ? null : (string) $row->returned_note,
            'returned_by' => $this->memberName($row->returned_by_membership_id),
            'return_count' => (int) $row->return_count,
        ];
    }

    /**
     * Semua transaksi sesi, urut waktu dicatat. `amount` bertanda: + masuk, − keluar. `corrected` = dibatalkan sesudah
     * sesi ditutup, jadi hitungan sesi masih memuatnya (§6).
     *
     * @return list<SessionMove>
     */
    public function moves(string $tenantId, string $sessionId): array
    {
        $closedAt = DB::table('fn_cashier_sessions')->where('id', $sessionId)->value('closed_at');
        $payments = DB::table('fn_payments')->where('tenant_id', $tenantId)->where('cashier_session_id', $sessionId)->get(['id', 'enrollment_id', 'receipt_number', 'method', 'amount', 'status', 'voided_at', 'created_at']);
        $savings = DB::table('fn_savings_entries')->where('tenant_id', $tenantId)->where('cashier_session_id', $sessionId)->get(['id', 'enrollment_id', 'slip_number', 'kind', 'method', 'amount', 'status', 'voided_at', 'created_at']);
        $expenses = DB::table('fn_cash_entries')->where('tenant_id', $tenantId)->where('cashier_session_id', $sessionId)->where('source', CashEntrySource::Expense->value)->get(['id', 'description', 'amount', 'status', 'voided_at', 'created_at']);
        $enrollmentIds = array_values(array_unique(array_map(fn (mixed $id): string => (string) $id, [...$payments->pluck('enrollment_id')->all(), ...$savings->pluck('enrollment_id')->all()])));
        $names = $enrollmentIds === [] ? [] : $this->students->describe($tenantId, $enrollmentIds);
        $moves = [];

        foreach ($payments as $row) {
            $moves[(string) $row->created_at.$row->id] = $this->move($row, 'Pembayaran', (string) $row->receipt_number, $names[(string) $row->enrollment_id]['name'] ?? 'Siswa', (string) $row->method, 1, "/keuangan/kuitansi/{$row->id}", $closedAt);
        }

        foreach ($savings as $row) {
            $deposit = (string) $row->kind === SavingsEntryKind::Deposit->value;
            $moves[(string) $row->created_at.$row->id] = $this->move($row, $deposit ? 'Setor tabungan' : 'Tarik tabungan', (string) $row->slip_number, $names[(string) $row->enrollment_id]['name'] ?? 'Siswa', (string) $row->method, $deposit ? 1 : -1, "/keuangan/slip-tabungan/{$row->id}", $closedAt);
        }

        foreach ($expenses as $row) {
            $moves[(string) $row->created_at.$row->id] = $this->move($row, 'Pengeluaran', null, preg_replace('/^Pengeluaran — /u', '', (string) $row->description) ?? '', PaymentMethod::Cash->value, -1, null, $closedAt);
        }

        ksort($moves);

        return array_values($moves);
    }

    /**
     * Pengajuan lembaga ini yang sudah disetujui dan belum dibayar, yang menunggu terlama dulu.
     *
     * @return list<array{id: string, description: string, amount: int, requested_by: string|null, own_decision: bool, linked: bool, source_url: string|null, proof_required: bool}>
     */
    public function payable(string $tenantId, string $organizationId, string $membershipId): array
    {
        $rows = [];

        foreach (DB::table('fn_expense_requests as r')->leftJoin('memberships as m', 'm.id', '=', 'r.requested_by_membership_id')->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('r.tenant_id', $tenantId)->where('r.organization_id', $organizationId)->where('r.status', ExpenseStatus::Approved->value)
            ->orderBy('r.decided_at')->orderBy('r.id')->limit(100)
            ->get(['r.id', 'r.description', 'r.approved_amount', 'r.source', 'r.source_url', 'r.decided_by_membership_id', 'r.first_decided_by_membership_id', 'p.name']) as $row) {
            $rows[] = [
                'id' => (string) $row->id, 'description' => (string) $row->description, 'amount' => (int) $row->approved_amount,
                'requested_by' => $row->name === null ? null : (string) $row->name,
                // Yang menyetujui tidak boleh membayarnya (§6).
                'own_decision' => in_array($membershipId, [$row->decided_by_membership_id, $row->first_decided_by_membership_id], true),
                'linked' => $row->source !== null,
                'source_url' => $row->source_url === null ? null : (string) $row->source_url,
                'proof_required' => $this->approvers->permission($row->source === null ? null : (string) $row->source) !== null,
            ];
        }

        return $rows;
    }

    private const COLUMNS = ['s.id', 's.organization_id', 'o.name as organization', 'p.name as cashier', 's.cashier_membership_id', 's.business_date', 's.status', 's.opening_amount', 's.cash_in', 's.cash_out', 's.expected_amount', 's.counted_amount', 's.verified_amount', 's.verified_expected'];

    /**
     * @param  list<string>  $verifyIds
     */
    private function visible(string $tenantId, string $membershipId, array $verifyIds): Builder
    {
        return $this->query($tenantId)->where(fn (Builder $where) => $where->where('s.cashier_membership_id', $membershipId)->orWhereIn('s.organization_id', $verifyIds));
    }

    /**
     * Sesi sendiri tidak dihitung, karena tidak bisa diperiksa sendiri (§6).
     *
     * @param  list<string>  $verifyIds
     */
    private function pending(Builder $query, string $membershipId, array $verifyIds): Builder
    {
        return $query->whereIn('s.organization_id', $verifyIds)->where('s.cashier_membership_id', '!=', $membershipId)
            ->where(fn (Builder $where) => $where->where('s.status', CashierSessionStatus::Closed->value)
                ->orWhere(fn (Builder $stale) => $stale->whereIn('s.status', CashierSessionStatus::RUNNING)->where('s.business_date', '<', BusinessClock::todayString())));
    }

    private function memberName(mixed $membershipId): ?string
    {
        $name = $membershipId === null ? null : DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $membershipId)->value('p.name');

        return $name === null ? null : (string) $name;
    }

    private function query(string $tenantId): Builder
    {
        return DB::table('fn_cashier_sessions as s')->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->join('memberships as m', 'm.id', '=', 's.cashier_membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')->where('s.tenant_id', $tenantId);
    }

    /**
     * @return SessionRow
     */
    private static function row(stdClass $row): array
    {
        $status = CashierSessionStatus::from((string) $row->status);
        $date = substr((string) $row->business_date, 0, 10);
        $number = fn (mixed $value): ?int => $value === null ? null : (int) $value;

        return [
            'id' => (string) $row->id, 'organization_id' => (string) $row->organization_id, 'organization' => (string) $row->organization,
            'cashier' => (string) $row->cashier, 'cashier_membership_id' => (string) $row->cashier_membership_id, 'date' => $date,
            'status' => $status->value, 'status_label' => $status->label(), 'stale' => $status->running() && $date !== BusinessClock::todayString(),
            'opening_amount' => (int) $row->opening_amount, 'cash_in' => $number($row->cash_in), 'cash_out' => $number($row->cash_out),
            'expected_amount' => $number($row->expected_amount), 'counted_amount' => $number($row->counted_amount),
            'difference' => $row->counted_amount === null ? null : (int) $row->counted_amount - (int) $row->expected_amount,
            'final_difference' => $row->verified_amount === null ? null : (int) $row->verified_amount - (int) $row->verified_expected,
        ];
    }

    /**
     * @return SessionMove
     */
    private function move(stdClass $row, string $label, ?string $number, string $name, string $method, int $sign, ?string $url, mixed $closedAt): array
    {
        $void = (string) $row->status === PaymentStatus::Void->value;

        return [
            'id' => (string) $row->id, 'label' => $label, 'number' => $number, 'name' => $name,
            'method' => (PaymentMethod::tryFrom($method) ?? PaymentMethod::Cash)->label(), 'cash' => $method === PaymentMethod::Cash->value,
            'amount' => $sign * (int) $row->amount, 'time' => self::time((string) $row->created_at), 'status' => (string) $row->status,
            'corrected' => $void && $closedAt !== null && $row->voided_at !== null && CarbonImmutable::parse((string) $row->voided_at) > CarbonImmutable::parse((string) $closedAt),
            'url' => $url,
        ];
    }

    private static function time(string $timestamp): string
    {
        return CarbonImmutable::parse($timestamp)->setTimezone(BusinessClock::timezone())->format('H.i');
    }
}
