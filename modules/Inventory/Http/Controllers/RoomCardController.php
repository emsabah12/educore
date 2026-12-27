<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Report\RoomCards;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Kartu Inventaris Ruangan (PRD-013 §13.5, IV-9b): pilih ruangan lalu cetak A4 (simpan PDF lewat dialog cetak
 * browser). Pemegang izin lihat sesuai cakupan; PIC ruangan untuk ruangannya (§13.8). Format pemerintah (§21.4, IV-17b)
 * dengan hak akses yang sama.
 */
final class RoomCardController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly RoomCards $cards,
    ) {}

    public function index(): Response
    {
        $rooms = $this->cards->rooms($this->tenantId());
        $canView = $this->authorization->allows(InventoryAccess::VIEW);

        if (! $canView && $rooms === []) {
            abort(403);
        }

        return Inertia::render('inventory/reports/room-cards', [
            'rooms' => $rooms,
            'max' => RoomCards::MAX_ROOMS,
            // PIC ruangan tanpa izin lihat hanya membuka KIR (tanpa tautan Ringkasan aset).
            'canViewReports' => $canView,
        ]);
    }

    public function print(Request $request, AuditLogger $audit): Response
    {
        $raw = $request->query('ruang');
        $ids = array_values(array_unique(array_filter(is_array($raw) ? $raw : [$raw], fn (mixed $id): bool => is_string($id) && Str::isUuid($id))));

        if ($ids === [] || count($ids) > RoomCards::MAX_ROOMS) {
            abort(404);
        }

        if (! $this->cards->allows($this->tenantId(), $ids)) {
            abort(404);
        }

        // IV-17b §21.4: ?format=pemerintah = KIR format pemerintah (A4 mendatar, dengan nilai & identitas cetak).
        $government = $request->query('format') === 'pemerintah';
        $audit->record(InventoryAuditAction::ROOM_CARDS_PRINTED, InventoryAuditAction::SUBJECT_REPORT, null, ['ruangan' => count($ids), 'format' => $government ? 'pemerintah' : 'sederhana'], tenantId: $this->tenantId());
        $backUrl = count($ids) === 1 && $request->query('dari') === 'lokasi' ? '/sarpras/lokasi' : '/sarpras/laporan/kir';

        if ($government) {
            return Inertia::render('print/room-cards-government', [
                'cards' => $this->cards->governmentCards($this->tenantId(), $ids),
                'printedOn' => BusinessClock::todayString(),
                'backUrl' => $backUrl,
            ]);
        }

        return Inertia::render('print/room-cards', [
            'tenant' => (string) DB::table('tenants')->where('id', $this->tenantId())->value('name'),
            'cards' => $this->cards->cards($ids),
            'printedOn' => BusinessClock::todayString(),
            'backUrl' => $backUrl,
        ]);
    }
}
