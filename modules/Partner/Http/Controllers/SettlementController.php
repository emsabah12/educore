<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Partner\PartnerDirectory;
use Modules\Partner\Application\Settlement\ManageSettlements;
use Modules\Partner\Application\Settlement\SettlementDirectory;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\PartnerException;
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementStatus;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Penarikan mitra (PRD-015 §7, §7.2, §9; MT-2, MT-5). Lihat: `partner.partners.view` di lembaganya; buat/batalkan:
 * `partner.settlements.manage`; periksa per santri: `partner.withdrawals.check` (kasir; juga membuka rinciannya). Lembaga di luar cakupan → 404 (MT-U15, MT-U16).
 */
final class SettlementController
{
    use HandlesPartnerActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly PartnerDirectory $partners,
        private readonly SettlementDirectory $directory,
        private readonly ManageSettlements $settlements,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize(PartnerAccess::VIEW);
        $nodes = $this->partners->scope();
        $partners = $this->partners->list($this->tenantId());
        $partnerId = $this->query($request, 'mitra');
        $partnerId = in_array($partnerId, array_column($partners, 'id'), true) ? $partnerId : null;
        $status = SettlementStatus::tryFrom($this->query($request, 'status') ?? '');

        return Inertia::render('partner/settlements', [
            'ready' => array_map(
                fn (array $row): array => $row + ['can_create' => $row['ready'] > 0 && $this->authorization->allows(PartnerAccess::SETTLEMENTS_MANAGE, $row['organization_id'])],
                $this->directory->ready($this->tenantId(), $nodes, $partnerId),
            ),
            'settlements' => $this->directory->list($this->tenantId(), $nodes, $partnerId, $status, $request->integer('halaman', 1)),
            'filters' => ['partner' => $partnerId, 'status' => $status?->value],
            'options' => [
                'partners' => array_map(fn (array $row): array => ['value' => $row['id'], 'label' => $row['name']], $partners),
                'statuses' => array_map(fn (SettlementStatus $case): array => ['value' => $case->value, 'label' => $case->label()], SettlementStatus::cases()),
            ],
        ]);
    }

    /** Halaman kasir: penarikan yang diajukan mitra di lembaganya, yang menunggu diperiksa di atas. */
    public function requested(Request $request): Response
    {
        Gate::authorize(PartnerAccess::WITHDRAWALS_CHECK);

        return Inertia::render('partner/withdrawals', [
            'settlements' => $this->directory->list($this->tenantId(), $this->authorization->visibleNodeIds(PartnerAccess::WITHDRAWALS_CHECK), null, null, $request->integer('halaman', 1), true),
        ]);
    }

    /** Pratinjau: rincian hak sampai tanggal cutoff, sebelum disimpan. */
    public function create(Request $request): Response
    {
        Gate::authorize(PartnerAccess::VIEW);
        $organizationId = $this->authorizeManageAt($this->query($request, 'lembaga') ?? '');
        $partner = $this->partner($this->query($request, 'mitra') ?? '');
        $today = BusinessClock::todayString();

        try {
            $cutoff = ManageSettlements::cutoff($this->query($request, 'cutoff') ?? $today);
        } catch (PartnerException) {
            $cutoff = $today;
        }

        return Inertia::render('partner/settlement-create', [
            'target' => [
                'partner_id' => $partner->id, 'partner' => $partner->name, 'organization_id' => $organizationId,
                'organization' => Organization::query()->whereKey($organizationId)->firstOrFail()->name,
            ],
            'cutoff' => $cutoff,
            'today' => $today,
            'draft' => $this->settlements->draft($this->tenantId(), $partner->id, $organizationId, $cutoff),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizationId = $this->authorizeManageAt($this->text($request, 'organization_id'));
        $partner = $this->partner($this->text($request, 'partner_id'));
        $settlement = $this->attempt(fn (): Settlement => $this->settlements->create(
            $partner, $organizationId, $this->text($request, 'cutoff_on'), $request->integer('expected_total'), $this->actorId(),
        ), 'settlement');
        $this->toast("Penarikan {$settlement->number} dibuat dan diajukan ke Pengeluaran.");

        return to_route('partner.settlements.show', ['settlement' => $settlement->id]);
    }

    public function show(string $settlement): Response
    {
        abort_unless(Gate::any([PartnerAccess::VIEW, PartnerAccess::WITHDRAWALS_CHECK]), 403);
        $target = $this->find($settlement);
        $partner = Partner::query()->findOrFail($target->partner_id);
        $canManage = $this->authorization->allows(PartnerAccess::SETTLEMENTS_MANAGE, $target->organization_id);

        return Inertia::render('partner/settlement-show', [
            'settlement' => $this->directory->describe($target) + ['cancel_reason' => $target->cancel_reason],
            'items' => $this->directory->items($target),
            // Tujuan transfer: lengkap hanya untuk pengelola settlement (§5 butir 3).
            'bank' => [
                'name' => $partner->bank_name, 'holder' => $partner->account_holder,
                'number' => $canManage ? $partner->account_number : $partner->maskedAccountNumber(),
            ],
            'canCancel' => $canManage && $target->canCancel(),
            'canCheck' => $target->status === SettlementStatus::Requested && $this->authorization->allows(PartnerAccess::WITHDRAWALS_CHECK, $target->organization_id),
            // Kasir tanpa izin lihat mitra kembali ke daftarnya sendiri.
            'backUrl' => $this->authorization->allows(PartnerAccess::VIEW, $target->organization_id) ? '/mitra/settlement' : '/mitra/penarikan',
            'reasonMax' => ManageSettlements::REASON_MAX_LENGTH,
        ]);
    }

    /** Pemeriksaan kasir per santri (§7.2 butir 2, MT-5). */
    public function check(Request $request, string $settlement): RedirectResponse
    {
        $target = $this->find($settlement);
        abort_unless($this->authorization->allows(PartnerAccess::WITHDRAWALS_CHECK, $target->organization_id), 403);
        $accepted = array_values(array_filter((array) $request->input('accepted', []), is_string(...)));
        $submitted = $this->attempt(fn (): bool => $this->settlements->check($target->id, $accepted, (array) $request->input('reasons', []), $this->actorId()), 'check');

        return $this->done($submitted
            ? "Penarikan {$target->number} diperiksa dan diajukan untuk disetujui."
            : "Tidak ada hak yang lolos. Penarikan {$target->number} dibatalkan dan haknya kembali ke saldo mitra.");
    }

    public function cancel(Request $request, string $settlement): RedirectResponse
    {
        $target = $this->find($settlement);
        abort_unless($this->authorization->allows(PartnerAccess::SETTLEMENTS_MANAGE, $target->organization_id), 403);
        $this->attempt(fn () => $this->settlements->cancel($target, $this->text($request, 'reason')), 'cancel');

        return $this->done("Penarikan {$target->number} dibatalkan. Haknya kembali ke saldo mitra.");
    }

    private function find(string $id): Settlement
    {
        $settlement = $this->directory->find($this->tenantId(), $id) ?? abort(404);
        abort_unless($this->authorization->allows(PartnerAccess::VIEW, $settlement->organization_id) || $this->authorization->allows(PartnerAccess::WITHDRAWALS_CHECK, $settlement->organization_id), 404);

        return $settlement;
    }

    private function partner(string $id): Partner
    {
        return $this->partners->find($this->tenantId(), $id) ?? abort(404);
    }

    private function authorizeManageAt(string $organizationId): string
    {
        abort_unless(Str::isUuid($organizationId) && $this->authorization->allows(PartnerAccess::VIEW, $organizationId), 404);
        abort_unless($this->authorization->allows(PartnerAccess::SETTLEMENTS_MANAGE, $organizationId), 403);

        return $organizationId;
    }

    private function query(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
