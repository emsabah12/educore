<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Daftar & detail barang keluar (PRD-013 §8.4): lembaga pemilik dalam cakupan `inventory.items.view`.
 */
final class IssueDirectory
{
    public const PER_PAGE = 25;

    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * @return array{rows: list<array{id: string, issued_on: string, warehouse: string, organization: string, recipient: string, purpose: string, lines: int, from_request: bool, voided: bool}>, page: array{current: int, last: int, total: int}}
     */
    public function list(string $tenantId, int $page): array
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);

        if ($organizations === []) {
            return ['rows' => [], 'page' => ['current' => 1, 'last' => 1, 'total' => 0]];
        }

        $query = DB::table('inv_stock_issues as i')
            ->join('inv_locations as l', 'l.id', '=', 'i.location_id')
            ->join('organizations as o', 'o.id', '=', 'i.organization_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'i.recipient_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('i.tenant_id', $tenantId)
            ->whereIn('i.organization_id', $organizations);
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, $page), $last);
        $rows = $query
            ->select(['i.id', 'i.issued_on', 'i.purpose', 'i.recipient_name', 'i.request_id', 'i.voided_at', 'l.name as warehouse', 'o.name as organization', 'p.name as person'])
            ->selectSub(fn ($sub) => $sub->from('inv_stock_movements as sm')->whereColumn('sm.issue_id', 'i.id')->whereIn('sm.type', [StockMovementType::Out->value, StockMovementType::Handed->value])->selectRaw('count(*)'), 'lines')
            ->orderByDesc('i.issued_on')
            ->orderByDesc('i.id')
            ->forPage($current, self::PER_PAGE)
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'issued_on' => (string) $row->issued_on,
                'warehouse' => (string) $row->warehouse,
                'organization' => (string) $row->organization,
                'recipient' => (string) ($row->person ?? $row->recipient_name ?? '—'),
                'purpose' => (string) $row->purpose,
                'lines' => (int) $row->lines,
                'from_request' => $row->request_id !== null,
                'voided' => $row->voided_at !== null,
            ];
        }

        return ['rows' => $result, 'page' => ['current' => $current, 'last' => $last, 'total' => $total]];
    }

    /**
     * @return array{issue: array{id: string, issued_on: string, warehouse: string, organization: string, recipient: string, recipient_is_employee: bool, purpose: string, request_id: string|null, created_by: string|null, voided: bool, voided_at: string|null, voided_by: string|null, void_reason: string|null}, lines: list<array{supply: string, unit: string, quantity: int, balance_id: string|null}>}
     */
    public function show(StockIssue $issue): array
    {
        $names = DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('m.id', array_values(array_filter([$issue->recipient_id, $issue->created_by, $issue->voided_by])))
            ->pluck('p.name', 'm.id')->all();
        $lines = DB::table('inv_stock_movements as sm')
            ->join('inv_supplies as s', 's.id', '=', 'sm.supply_id')
            ->leftJoin('inv_stock_balances as b', function ($join): void {
                $join->on('b.organization_id', '=', 'sm.organization_id')->on('b.location_id', '=', 'sm.location_id')->on('b.supply_id', '=', 'sm.supply_id');
            })
            ->where('sm.issue_id', $issue->id)
            ->whereIn('sm.type', [StockMovementType::Out->value, StockMovementType::Handed->value])
            ->orderBy('s.name')
            ->get(['s.name', 's.unit', 'sm.quantity', 'b.id as balance_id']);

        return [
            'issue' => [
                'id' => $issue->id,
                'issued_on' => $issue->issued_on->toDateString(),
                'warehouse' => (string) DB::table('inv_locations')->where('id', $issue->location_id)->value('name'),
                'organization' => (string) DB::table('organizations')->where('id', $issue->organization_id)->value('name'),
                'recipient' => (string) ($issue->recipient_id !== null ? ($names[$issue->recipient_id] ?? '—') : $issue->recipient_name),
                'recipient_is_employee' => $issue->recipient_id !== null,
                'purpose' => $issue->purpose,
                'request_id' => $issue->request_id,
                'created_by' => $issue->created_by === null ? null : ($names[$issue->created_by] ?? null),
                'voided' => $issue->isVoided(),
                'voided_at' => $issue->voided_at?->setTimezone(BusinessClock::timezone())->toIso8601String(),
                'voided_by' => $issue->voided_by === null ? null : ($names[$issue->voided_by] ?? null),
                'void_reason' => $issue->void_reason,
            ],
            'lines' => array_values($lines->map(fn (object $row): array => [
                'supply' => (string) $row->name,
                'unit' => (string) $row->unit,
                'quantity' => abs((int) $row->quantity),
                'balance_id' => $row->balance_id === null ? null : (string) $row->balance_id,
            ])->all()),
        ];
    }
}
