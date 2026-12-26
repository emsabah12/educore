<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Depreciation\DepreciationRuns;
use Modules\Inventory\Application\Depreciation\DepreciationSchedule;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Halaman Sarpras → Penyusutan (PRD-013 IV-14b §18.4–18.7). Memproses & membatalkan butuh `finance.ledger.manage`
 * tingkat Yayasan (pemegang buku); pemegang `inventory.items.view` melihat jadwal, riwayat, dan pratinjau lembaganya.
 */
final class DepreciationController
{
    use HandlesInventoryActions;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function index(DepreciationRuns $runs): Response
    {
        $canProcess = $this->canProcess();
        $visible = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        abort_unless($canProcess || $visible !== [], 403);

        $tenantId = $this->tenantId();
        $history = $runs->runs($tenantId);

        if (! $canProcess) {
            // Angka seluruh yayasan & jurnal hanya untuk pemegang buku.
            $history = array_map(fn (array $run): array => ['depreciation_total' => null, 'disposal_cost' => null, 'journals' => [], 'can_void' => false] + $run, $history);
        }

        return Inertia::render('inventory/depreciation', [
            'canProcess' => $canProcess,
            'schedule' => $runs->schedule($tenantId),
            'preview' => $runs->preview($tenantId, $canProcess ? null : $visible),
            'runs' => $history,
            // Saldo awal & cek kecocokan hanya untuk pemegang buku (§18.6).
            'opening' => $canProcess ? $runs->openingSummary($tenantId) : null,
            'reconciliation' => $canProcess ? $runs->reconciliation($tenantId) : null,
        ]);
    }

    public function process(Request $request, DepreciationRuns $runs): RedirectResponse
    {
        $this->authorizeProcess();
        $month = is_string($request->input('month')) ? $request->input('month') : '';
        $this->attempt(fn () => $runs->process($this->tenantId(), $month, $this->actorId()));
        $index = DepreciationSchedule::parse($month);

        return $this->done('Penyusutan '.($index === null ? '' : DepreciationSchedule::monthName($index)).' diproses dan dijurnal.');
    }

    public function void(Request $request, string $run, DepreciationRuns $runs): RedirectResponse
    {
        $this->authorizeProcess();
        $this->attempt(fn () => $runs->void($this->tenantId(), $run, $request->input('reason'), $this->actorId()), 'void');

        return $this->done('Proses penyusutan dibatalkan; jurnalnya berstatus BATAL.');
    }

    private function canProcess(): bool
    {
        return $this->authorization->inspectTarget(LedgerPostings::PERMISSION_MANAGE, null, null)->allowed();
    }

    private function authorizeProcess(): void
    {
        $this->authorization->inspectTarget(LedgerPostings::PERMISSION_MANAGE, null, null)->authorize();
    }
}
