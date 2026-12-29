<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Report\LaundryCard;
use Modules\Laundry\Application\Report\SchoolYearMonths;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Modules\Partner\Contracts\CurrentPartner;

/**
 * Usaha saya → Kartu Laundri (PRD-014 §9, LD-3): mitra dan pegawainya melihat kartu santri yang dilayaninya. Id mitra
 * selalu dari akun yang login; isian `mitra` di alamat diabaikan (LD-U7).
 */
final class MyCardController
{
    use WorksWithLaundry;

    public function __construct(
        private readonly CurrentPartner $current,
        private readonly LaundryCard $card,
        private readonly SchoolYearMonths $years,
    ) {}

    public function index(Request $request): Response
    {
        $partner = $this->partner();
        $organizations = $this->servedOrganizations($partner['id']);
        $organizationId = $this->choose(array_column($organizations, 'value'), $request->query('lembaga'), $organizations[0]['value'] ?? null);
        $years = $organizationId === null ? ['options' => [], 'current' => null] : $this->years->options($this->tenantId(), $organizationId);
        $yearId = $this->choose(array_column($years['options'], 'value'), $request->query('tahun'), $years['current']);
        $year = $organizationId === null || $yearId === null ? null : $this->years->find($this->tenantId(), $organizationId, $yearId);

        return Inertia::render('laundry/my-cards', [
            'filters' => ['organization' => $organizationId, 'year' => $yearId],
            'options' => ['organizations' => $organizations, 'years' => $years['options']],
            'months' => $year['months'] ?? [],
            'rows' => $organizationId === null || $year === null ? [] : $this->card->rows($this->tenantId(), $organizationId, $partner['id'], $year['months']),
        ]);
    }

    public function print(Request $request): Response
    {
        $partner = $this->partner();
        $organizationId = $this->choose(array_column($this->servedOrganizations($partner['id']), 'value'), $request->query('lembaga')) ?? abort(404);
        $yearId = $request->query('tahun');
        $year = is_string($yearId) ? $this->years->find($this->tenantId(), $organizationId, $yearId) : null;
        $year ?? abort(404);

        return Inertia::render('print/laundry-card', [
            'tenantName' => Tenant::query()->findOrFail($this->tenantId())->name,
            'organization' => Organization::query()->findOrFail($organizationId)->name,
            'partnerName' => $partner['name'],
            'year' => $year['name'],
            'printedOn' => BusinessClock::todayString(),
            'months' => $year['months'],
            'rows' => $this->card->rows($this->tenantId(), $organizationId, $partner['id'], $year['months']),
            'backUrl' => route('laundry.my-cards.index', ['lembaga' => $organizationId, 'tahun' => $yearId], false),
        ]);
    }

    /**
     * @return array{id: string, name: string, is_manager: bool}
     */
    private function partner(): array
    {
        return $this->current->of($this->tenantId(), $this->actorId()) ?? abort(404);
    }

    /**
     * Lembaga yang pesertanya pernah dilayani mitra ini.
     *
     * @return list<array{value: string, label: string}>
     */
    private function servedOrganizations(string $partnerId): array
    {
        $ids = DB::table('ld_participants')->where('tenant_id', $this->tenantId())->where('partner_id', $partnerId)->distinct()->pluck('organization_id');
        $options = [];

        foreach (Organization::query()->whereIn('id', $ids->all())->orderBy('name')->get() as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }
}
