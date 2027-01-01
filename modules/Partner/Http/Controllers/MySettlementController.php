<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Finance\Contracts\LinkedExpenses;
use Modules\Partner\Application\Balance\PartnerBalances;
use Modules\Partner\Application\Settlement\ManageSettlements;
use Modules\Partner\Application\Settlement\SettlementDirectory;
use Modules\Partner\Contracts\CurrentPartner;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Settlement\ReceiptStatus;
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementStatus;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;
use Modules\Partner\Http\Controllers\Concerns\SendsPaymentProof;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Usaha saya → Saldo & penarikan (PRD-015 §6.3, §7.2; MT-2, MT-5): hanya penanggung jawab. Mitranya selalu dari akun
 * yang login; settlement mitra lain → 404 (MT-U1), pegawai → 403 (MT-U3).
 */
final class MySettlementController
{
    use HandlesPartnerActions;
    use SendsPaymentProof;

    public function __construct(
        private readonly CurrentPartner $current,
        private readonly SettlementDirectory $directory,
        private readonly PartnerBalances $balances,
        private readonly ManageSettlements $settlements,
        private readonly LinkedExpenses $expenses,
    ) {}

    public function index(Request $request): Response
    {
        $partnerId = $this->managedPartnerId();

        return Inertia::render('partner/my-settlements', [
            'withdrawable' => $this->withdrawable($partnerId),
            'balances' => $this->balances->rows($this->tenantId(), null, $partnerId),
            'history' => $this->balances->history($this->tenantId(), $partnerId, $request->integer('riwayat', 1)),
            'settlements' => $this->directory->list($this->tenantId(), null, $partnerId, null, $request->integer('halaman', 1)),
        ]);
    }

    /** Ajukan penarikan semua saldo yang siap diambil di satu lembaga (§7.2 butir 1, MT-5). */
    public function store(Request $request): RedirectResponse
    {
        $partner = Partner::query()->findOrFail($this->managedPartnerId());
        $organizationId = $this->text($request, 'organization_id');
        abort_unless(Str::isUuid($organizationId), 404);
        $settlement = $this->attempt(fn (): Settlement => $this->settlements->request($partner, $organizationId, $request->integer('expected_total'), $this->actorId()), 'withdraw');
        $this->toast("Penarikan {$settlement->number} diajukan. Menunggu diperiksa kasir.");

        return to_route('partner.my-settlements.show', ['settlement' => $settlement->id]);
    }

    public function show(string $settlement): Response
    {
        $target = $this->own($settlement);
        $payment = $target->status === SettlementStatus::Paid ? $this->expenses->payment($target->tenant_id, LinkedExpenses::SOURCE_PARTNER, $target->id) : null;

        return Inertia::render('partner/my-settlement-show', [
            // Alasan pembatalan adalah catatan internal pesantren, jadi tidak dikirim.
            'settlement' => array_diff_key($this->directory->describe($target), ['checked_by' => true]),
            'items' => $this->directory->items($target),
            'payment' => $payment === null ? null : ['method' => $payment['method'], 'has_proof' => $payment['has_proof']],
            'reasonMax' => ManageSettlements::REASON_MAX_LENGTH,
        ]);
    }

    /** Bukti bayar penarikannya sendiri (§7.2 butir 5, MT-6). */
    public function proof(string $settlement): BinaryFileResponse
    {
        return $this->proofResponse($this->expenses, $this->own($settlement));
    }

    /** Uang sudah diterima, atau belum beserta alasannya (§7.2 butir 6, MT-6). */
    public function answer(Request $request, string $settlement): RedirectResponse
    {
        $target = $this->own($settlement);
        $answer = ReceiptStatus::tryFrom($this->text($request, 'answer')) ?? abort(422);
        $this->attempt(fn () => $this->settlements->answerReceipt($target->id, $answer, $this->text($request, 'reason'), $this->actorId()), 'receipt');

        return $this->done($answer === ReceiptStatus::Received ? 'Terima kasih. Uang tercatat sudah diterima.' : 'Laporan dikirim ke bendahara pesantren.');
    }

    /**
     * Lembaga yang punya saldo siap diambil; `open` = penarikan yang masih berjalan, jadi belum bisa mengajukan lagi.
     *
     * @return list<array{organization_id: string, organization: string, count: int, amount: int, open: string|null}>
     */
    private function withdrawable(string $partnerId): array
    {
        $open = $this->directory->openWithdrawals($this->tenantId(), $partnerId);
        $rows = [];

        foreach ($this->directory->ready($this->tenantId(), null, $partnerId) as $row) {
            if ($row['ready'] > 0) {
                $rows[] = ['organization_id' => $row['organization_id'], 'organization' => $row['organization'], 'count' => $row['ready_count'], 'amount' => $row['ready'], 'open' => $open[$row['organization_id']] ?? null];
            }
        }

        return $rows;
    }

    private function own(string $id): Settlement
    {
        $partnerId = $this->managedPartnerId();
        $settlement = $this->directory->find($this->tenantId(), $id);

        return $settlement === null || $settlement->partner_id !== $partnerId ? abort(404) : $settlement;
    }

    private function managedPartnerId(): string
    {
        $partner = $this->current->of($this->tenantId(), $this->actorId()) ?? abort(404);
        abort_unless($partner['is_manager'], 403);

        return $partner['id'];
    }
}
