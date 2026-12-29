<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Application\Report\LaundryCard;
use Modules\Laundry\Application\Report\SchoolYearMonths;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Laundry → Kartu Laundri (PRD-014 §10, LD-3) untuk petugas: `laundry.participants.view`, per lembaga dalam cakupan.
 */
final class CardController
{
    use WorksWithLaundry;

    public function __construct(
        private readonly LaundryCard $card,
        private readonly SchoolYearMonths $years,
        private readonly PartnerUnits $partners,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize(LaundryAccess::VIEW);
        $organizations = $this->organizations();
        $organizationId = $this->choose(array_column($organizations, 'value'), $request->query('lembaga'), $organizations[0]['value'] ?? null);
        $partners = $organizationId === null ? [] : $this->partnerOptions($organizationId);
        $partnerId = $this->choose(array_column($partners, 'value'), $request->query('mitra'), $partners[0]['value'] ?? null);
        $years = $organizationId === null ? ['options' => [], 'current' => null] : $this->years->options($this->tenantId(), $organizationId);
        $yearId = $this->choose(array_column($years['options'], 'value'), $request->query('tahun'), $years['current']);
        $year = $organizationId === null || $yearId === null ? null : $this->years->find($this->tenantId(), $organizationId, $yearId);

        return Inertia::render('laundry/cards', [
            'filters' => ['organization' => $organizationId, 'partner' => $partnerId, 'year' => $yearId],
            'options' => ['organizations' => $organizations, 'partners' => $partners, 'years' => $years['options']],
            'months' => $year['months'] ?? [],
            'rows' => $organizationId === null || $partnerId === null || $year === null ? [] : $this->card->rows($this->tenantId(), $organizationId, $partnerId, $year['months']),
        ]);
    }

    public function print(Request $request): Response
    {
        Gate::authorize(LaundryAccess::VIEW);
        // Halaman cetak tidak menebak: lembaga, mitra, dan tahun harus tepat dan dalam cakupan.
        $organizationId = $this->choose(array_column($this->organizations(), 'value'), $request->query('lembaga')) ?? abort(404);
        $partnerId = $this->choose(array_column($this->partnerOptions($organizationId), 'value'), $request->query('mitra')) ?? abort(404);
        $yearId = $request->query('tahun');
        $year = is_string($yearId) ? $this->years->find($this->tenantId(), $organizationId, $yearId) : null;
        $year ?? abort(404);

        return Inertia::render('print/laundry-card', [
            'tenantName' => Tenant::query()->findOrFail($this->tenantId())->name,
            'organization' => Organization::query()->findOrFail($organizationId)->name,
            'partnerName' => $this->partners->names($this->tenantId(), [$partnerId])[$partnerId] ?? '',
            'year' => $year['name'],
            'printedOn' => BusinessClock::todayString(),
            'months' => $year['months'],
            'rows' => $this->card->rows($this->tenantId(), $organizationId, $partnerId, $year['months']),
            'backUrl' => route('laundry.cards.index', ['lembaga' => $organizationId, 'mitra' => $partnerId, 'tahun' => $yearId], false),
        ]);
    }

    /**
     * Mitra yang pernah melayani lembaga ini, termasuk yang sudah berhenti (kartunya masih riwayat), urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    private function partnerOptions(string $organizationId): array
    {
        $ids = [];

        foreach (DB::table('ld_participants')->where('tenant_id', $this->tenantId())->where('organization_id', $organizationId)->distinct()->pluck('partner_id') as $id) {
            $ids[] = is_string($id) ? $id : '';
        }

        $names = $this->partners->names($this->tenantId(), $ids);
        asort($names, SORT_FLAG_CASE | SORT_STRING);

        return array_map(fn (string $id, string $name): array => ['value' => $id, 'label' => $name], array_keys($names), array_values($names));
    }
}
