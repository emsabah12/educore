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
 * Settlement mitra (PRD-015 §7, §9; MT-2). Lihat: `partner.partners.view` di lembaganya; buat/batalkan:
 * `partner.settlements.manage` di lembaganya. Lembaga di luar cakupan → 404 (MT-U15, MT-U16).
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
        $this->toast("Settlement {$settlement->number} dibuat dan diajukan ke Pengeluaran.");

        return to_route('partner.settlements.show', ['settlement' => $settlement->id]);
    }

    public function show(string $settlement): Response
    {
        Gate::authorize(PartnerAccess::VIEW);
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
        ]);
    }

    public function cancel(Request $request, string $settlement): RedirectResponse
    {
        $target = $this->find($settlement);
        abort_unless($this->authorization->allows(PartnerAccess::SETTLEMENTS_MANAGE, $target->organization_id), 403);
        $this->attempt(fn () => $this->settlements->cancel($target, $this->text($request, 'reason')), 'cancel');

        return $this->done("Settlement {$target->number} dibatalkan. Haknya bisa masuk settlement berikutnya.");
    }

    private function find(string $id): Settlement
    {
        $settlement = $this->directory->find($this->tenantId(), $id) ?? abort(404);
        abort_unless($this->authorization->allows(PartnerAccess::VIEW, $settlement->organization_id), 404);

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
