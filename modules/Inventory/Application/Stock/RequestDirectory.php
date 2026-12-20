<?php

namespace Modules\Inventory\Application\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Stock\SupplyRequest;

/**
 * Bacaan permintaan barang (PRD-013 §8.5): antrean petugas (lembaga dalam cakupan `inventory.items.manage`; §8.5: hanya pengaju & petugas yang melihat), daftar
 * milik pengaju sendiri, dan detail (beserta saldo gudang untuk membantu penyerahan).
 */
final class RequestDirectory
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * Antrean petugas; status null = semua. Diajukan dulu, lalu terbaru.
     *
     * @return list<array{id: string, created_at: string|null, status: string, status_label: string, requester: string, organization: string, lines: int}>
     */
    public function queue(string $tenantId, ?RequestStatus $status): array
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        if ($organizations === []) {
            return [];
        }

        $rows = $this->base($tenantId)
            ->whereIn('r.organization_id', $organizations)
            ->when($status !== null, fn ($query) => $query->where('r.status', $status?->value))
            ->orderByRaw("CASE WHEN r.status = 'DIAJUKAN' THEN 0 ELSE 1 END")
            ->orderByDesc('r.created_at')
            ->limit(100)
            ->get();

        return $this->map($rows);
    }

    public function pendingCount(string $tenantId): int
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        return $organizations === [] ? 0 : DB::table('inv_supply_requests')
            ->where('tenant_id', $tenantId)
            ->whereIn('organization_id', $organizations)
            ->where('status', RequestStatus::Submitted->value)
            ->count();
    }

    /**
     * @return list<array{id: string, created_at: string|null, status: string, status_label: string, requester: string, organization: string, lines: int}>
     */
    public function mine(string $tenantId, string $membershipId): array
    {
        return $this->map($this->base($tenantId)->where('r.requester_id', $membershipId)->orderByDesc('r.created_at')->limit(100)->get());
    }

    /**
     * @return array{request: array{id: string, status: string, status_label: string, organization_id: string, organization: string, requester: string, requester_id: string, note: string|null, created_at: string|null, decided_by: string|null, decided_at: string|null, reject_reason: string|null, issue_id: string|null}, lines: list<array{id: string, supply_id: string, supply: string, unit: string, quantity: int, quantity_given: int|null}>}
     */
    public function show(SupplyRequest $request): array
    {
        $names = DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('m.id', array_values(array_filter([$request->requester_id, $request->decided_by])))
            ->pluck('p.name', 'm.id')->all();
        $lines = DB::table('inv_supply_request_lines as l')
            ->join('inv_supplies as s', 's.id', '=', 'l.supply_id')
            ->where('l.request_id', $request->id)
            ->orderBy('l.id')
            ->get(['l.id', 'l.supply_id', 's.name', 's.unit', 'l.quantity', 'l.quantity_given']);
        $issue = DB::table('inv_stock_issues')->where('request_id', $request->id)->whereNull('voided_at')->value('id');

        return [
            'request' => [
                'id' => $request->id,
                'status' => $request->status->value,
                'status_label' => $request->status->label(),
                'organization_id' => $request->organization_id,
                'organization' => (string) DB::table('organizations')->where('id', $request->organization_id)->value('name'),
                'requester' => (string) ($names[$request->requester_id] ?? '—'),
                'requester_id' => $request->requester_id,
                'note' => $request->note,
                'created_at' => $request->created_at?->setTimezone(BusinessClock::timezone())->toIso8601String(),
                'decided_by' => $request->decided_by === null ? null : ($names[$request->decided_by] ?? null),
                'decided_at' => $request->decided_at?->setTimezone(BusinessClock::timezone())->toIso8601String(),
                'reject_reason' => $request->reject_reason,
                'issue_id' => $issue === null ? null : (string) $issue,
            ],
            'lines' => array_values($lines->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'supply_id' => (string) $row->supply_id,
                'supply' => (string) $row->name,
                'unit' => (string) $row->unit,
                'quantity' => (int) $row->quantity,
                'quantity_given' => $row->quantity_given === null ? null : (int) $row->quantity_given,
            ])->all()),
        ];
    }

    /**
     * Saldo barang permintaan di gudang-gudang milik lembaga permintaan: [gudang => [barang => jumlah]].
     *
     * @param  list<string>  $supplyIds
     * @return array<string, array<string, int>>
     */
    public function stockFor(string $organizationId, array $supplyIds): array
    {
        $rows = DB::table('inv_stock_balances')->where('organization_id', $organizationId)->whereIn('supply_id', $supplyIds)->get(['location_id', 'supply_id', 'quantity']);
        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->location_id][(string) $row->supply_id] = (int) $row->quantity;
        }

        return $result;
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('inv_supply_requests as r')
            ->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->join('memberships as m', 'm.id', '=', 'r.requester_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('r.tenant_id', $tenantId)
            ->select(['r.id', 'r.created_at', 'r.status', 'o.name as organization', 'p.name as requester'])
            ->selectSub(fn ($sub) => $sub->from('inv_supply_request_lines as l')->whereColumn('l.request_id', 'r.id')->selectRaw('count(*)'), 'lines');
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<array{id: string, created_at: string|null, status: string, status_label: string, requester: string, organization: string, lines: int}>
     */
    private function map($rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $status = RequestStatus::from((string) $row->status);
            $result[] = [
                'id' => (string) $row->id,
                // Tanggal pengajuan menurut jam sekolah (kolom disimpan UTC).
                'created_at' => $row->created_at === null ? null : CarbonImmutable::parse((string) $row->created_at, 'UTC')->setTimezone(BusinessClock::timezone())->toDateString(),
                'status' => $status->value,
                'status_label' => $status->label(),
                'requester' => (string) $row->requester,
                'organization' => (string) $row->organization,
                'lines' => (int) $row->lines,
            ];
        }

        return $result;
    }
}
