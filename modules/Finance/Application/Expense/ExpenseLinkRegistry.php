<?php

namespace Modules\Finance\Application\Expense;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Contracts\ExpenseLinks;
use Modules\Finance\Contracts\ExpenseLinkUnavailable;
use Modules\Finance\Domain\Cash\ExpenseStatus;
use stdClass;

/**
 * Implementasi `ExpenseLinks` (PRD-013 IV-13 §17.1–17.2): pengeluaran Direalisasi dari kas lembaga pemilik atau kas
 * Yayasan; jumlah nilai bertaut ≤ jumlah realisasi (OD-IV-60), diperiksa dengan mengunci baris pengeluaran.
 */
final class ExpenseLinkRegistry implements ExpenseLinks
{
    public function candidates(string $tenantId, string $organizationId, ?string $search, int $limit = 30): array
    {
        $term = $search === null ? '' : trim($search);
        $rows = [];

        foreach ($this->base($tenantId)
            ->where(fn (Builder $where) => $where->whereNull('r.organization_id')->orWhere('r.organization_id', $organizationId))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $where) => $where
                ->where('r.description', 'ilike', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('c.name', 'ilike', '%'.addcslashes($term, '%_\\').'%')))
            ->orderByDesc('e.entry_date')->orderByDesc('r.created_at')->limit(max(1, min(100, $limit)))
            ->get() as $row) {
            $rows[] = $this->row($row);
        }

        return $rows;
    }

    public function find(string $tenantId, string $expenseId): ?array
    {
        if (! Str::isUuid($expenseId)) {
            return null;
        }

        $row = $this->base($tenantId)->where('r.id', $expenseId)->first();

        return $row instanceof stdClass ? $this->row($row) : null;
    }

    public function link(string $tenantId, string $expenseId, string $organizationId, string $source, string $referenceId, string $label, string $url, int $value, ?string $actorId): void
    {
        if (! Str::isUuid($expenseId)) {
            throw new ExpenseLinkUnavailable('Pilih pengeluaran yang sudah direalisasi.');
        }

        // Kunci pengeluaran dulu: dua tautan bersamaan ke pengeluaran yang sama dijalankan bergantian.
        $request = DB::table('fn_expense_requests')->where('tenant_id', $tenantId)->where('id', $expenseId)->lockForUpdate()
            ->whereNull('source')->first(['id', 'organization_id', 'status', 'realized_entry_id']);

        if ($request === null || (string) $request->status !== ExpenseStatus::Realized->value || $request->realized_entry_id === null) {
            throw new ExpenseLinkUnavailable('Pengeluaran itu belum direalisasi; hanya pengeluaran yang uangnya sudah keluar yang bisa ditautkan.');
        }

        if ($request->organization_id !== null && (string) $request->organization_id !== $organizationId) {
            throw new ExpenseLinkUnavailable('Pengeluaran itu milik kas lembaga lain. Pilih pengeluaran kas lembaga pemilik barang atau kas Yayasan.');
        }

        $realized = (int) DB::table('fn_cash_entries')->where('id', $request->realized_entry_id)->value('amount');
        $linked = (int) DB::table('fn_expense_links')->where('expense_request_id', $expenseId)
            ->where(fn (Builder $where) => $where->where('source', '!=', $source)->orWhere('reference_id', '!=', $referenceId))->sum('value');
        $remaining = $realized - $linked;

        if ($value > $remaining) {
            throw new ExpenseLinkUnavailable('Nilai penerimaan '.Rupiah::format($value).' melebihi sisa pengeluaran '.Rupiah::format(max(0, $remaining)).' (realisasi '.Rupiah::format($realized).').');
        }

        DB::table('fn_expense_links')->where('source', $source)->where('reference_id', $referenceId)->delete();
        DB::table('fn_expense_links')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'expense_request_id' => $expenseId,
            'source' => $source,
            'reference_id' => $referenceId,
            'label' => mb_substr($label, 0, 200),
            'url' => mb_substr($url, 0, 200),
            'value' => max(0, $value),
            'linked_by_membership_id' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unlink(string $tenantId, string $source, string $referenceId): void
    {
        DB::table('fn_expense_links')->where('tenant_id', $tenantId)->where('source', $source)->where('reference_id', $referenceId)->delete();
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('fn_expense_requests as r')
            ->join('fn_cash_entries as e', 'e.id', '=', 'r.realized_entry_id')
            ->join('fn_cash_categories as c', 'c.id', '=', 'r.category_id')
            ->leftJoin('organizations as o', 'o.id', '=', 'r.organization_id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.status', ExpenseStatus::Realized->value)
            // Pembayaran hak mitra bukan pembelian barang (§17).
            ->whereNull('r.source')
            ->select(['r.id', 'r.organization_id', 'r.description', 'o.name as cash', 'c.name as category', 'e.entry_date', 'e.amount'])
            ->selectSub(fn (Builder $sub) => $sub->from('fn_expense_links')->whereColumn('expense_request_id', 'r.id')->selectRaw('coalesce(sum(value), 0)'), 'linked');
    }

    /**
     * @return array{id: string, organization_id: string|null, cash: string, category: string, description: string, realized_on: string, amount: int, linked: int, remaining: int}
     */
    private function row(stdClass $row): array
    {
        $amount = (int) $row->amount;
        $linked = (int) $row->linked;

        return [
            'id' => (string) $row->id,
            'organization_id' => $row->organization_id === null ? null : (string) $row->organization_id,
            'cash' => $row->organization_id === null ? 'Kas Yayasan' : 'Kas '.$row->cash,
            'category' => (string) $row->category,
            'description' => (string) $row->description,
            'realized_on' => substr((string) $row->entry_date, 0, 10),
            'amount' => $amount,
            'linked' => $linked,
            'remaining' => $amount - $linked,
        ];
    }
}
