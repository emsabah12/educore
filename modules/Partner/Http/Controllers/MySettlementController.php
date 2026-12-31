<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Partner\Application\Balance\PartnerBalances;
use Modules\Partner\Application\Settlement\SettlementDirectory;
use Modules\Partner\Contracts\CurrentPartner;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Usaha saya → Hak & settlement (PRD-015 §6.3, MT-2): hanya penanggung jawab, hanya lihat. Mitranya selalu dari akun
 * yang login; settlement mitra lain → 404 (MT-U1), pegawai → 403 (MT-U3).
 */
final class MySettlementController
{
    use HandlesPartnerActions;

    public function __construct(
        private readonly CurrentPartner $current,
        private readonly SettlementDirectory $directory,
        private readonly PartnerBalances $balances,
    ) {}

    public function index(Request $request): Response
    {
        $partnerId = $this->managedPartnerId();

        return Inertia::render('partner/my-settlements', [
            'balances' => $this->balances->rows($this->tenantId(), null, $partnerId),
            'history' => $this->balances->history($this->tenantId(), $partnerId, $request->integer('riwayat', 1)),
            'settlements' => $this->directory->list($this->tenantId(), null, $partnerId, null, $request->integer('halaman', 1)),
        ]);
    }

    public function show(string $settlement): Response
    {
        $partnerId = $this->managedPartnerId();
        $target = $this->directory->find($this->tenantId(), $settlement);

        if ($target === null || $target->partner_id !== $partnerId) {
            abort(404);
        }

        return Inertia::render('partner/my-settlement-show', [
            // Alasan pembatalan adalah catatan internal pesantren, jadi tidak dikirim.
            'settlement' => $this->directory->describe($target),
            'items' => $this->directory->items($target),
        ]);
    }

    private function managedPartnerId(): string
    {
        $partner = $this->current->of($this->tenantId(), $this->actorId()) ?? abort(404);
        abort_unless($partner['is_manager'], 403);

        return $partner['id'];
    }
}
