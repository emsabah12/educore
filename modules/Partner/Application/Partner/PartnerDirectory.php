<?php

namespace Modules\Partner\Application\Partner;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;

/**
 * Data mitra yang boleh dilihat pengguna (PRD-015 §9 "Siapa melihat mitra"):
 *
 * - izin lihat di tingkat Yayasan → semua mitra & semua tempat usahanya;
 * - selain itu → hanya mitra yang punya usaha di lembaga dalam cakupan, dan hanya tempat usaha di lembaga itu.
 *
 * Disaring di query, bukan di tampilan. Mitra di luar cakupan → null (halaman menjawab 404).
 *
 * @phpstan-type UnitRow array{id: string, kind: string, kind_label: string, organization: string, is_active: bool}
 */
final class PartnerDirectory
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * @return list<array{id: string, name: string, contact_name: string, phone: string, is_active: bool, units: list<UnitRow>}>
     */
    public function list(string $tenantId): array
    {
        $partners = $this->visible($tenantId)->orderByDesc('is_active')->orderByRaw('lower(name)')->get();
        $units = $this->units($tenantId, array_values($partners->map(fn (Partner $partner): string => $partner->id)->all()), $this->scope());

        return array_values($partners->map(fn (Partner $partner): array => [
            'id' => $partner->id,
            'name' => $partner->name,
            'contact_name' => $partner->contact_name,
            'phone' => $partner->phone,
            'is_active' => $partner->is_active,
            'units' => $units[$partner->id] ?? [],
        ])->all());
    }

    public function find(string $tenantId, string $partnerId): ?Partner
    {
        return Str::isUuid($partnerId) ? $this->visible($tenantId)->whereKey($partnerId)->first() : null;
    }

    /**
     * @return list<UnitRow>
     */
    public function unitsOf(Partner $partner): array
    {
        return $this->units($partner->tenant_id, [$partner->id], $this->scope())[$partner->id] ?? [];
    }

    /**
     * Semua tempat usaha tanpa saringan lembaga; hanya untuk mitra itu sendiri (Usaha saya, §6.3).
     *
     * @return list<UnitRow>
     */
    public function allUnitsOf(Partner $partner): array
    {
        return $this->units($partner->tenant_id, [$partner->id], null)[$partner->id] ?? [];
    }

    /**
     * Lembaga aktif untuk form Tambah tempat usaha.
     *
     * @return list<array{value: string, label: string}>
     */
    public function organizationOptions(string $tenantId): array
    {
        return array_values(Organization::query()->where('tenant_id', $tenantId)
            ->where('type', OrganizationType::Lembaga->value)->where('status', OrganizationStatus::Active->value)
            ->orderBy('code')->get()
            ->map(fn (Organization $organization): array => ['value' => $organization->id, 'label' => "{$organization->code} — {$organization->name}"])
            ->all());
    }

    /**
     * @return Builder<Partner>
     */
    private function visible(string $tenantId): Builder
    {
        $query = Partner::query()->where('tenant_id', $tenantId);
        $nodes = $this->scope();

        return $nodes === null ? $query : $query->whereExists(fn ($units) => $units->select(DB::raw(1))
            ->from('pt_partner_units as u')
            ->whereColumn('u.partner_id', 'pt_partners.id')
            ->whereIn('u.organization_id', $nodes));
    }

    /**
     * Lembaga yang boleh dilihat; null = tingkat Yayasan (tanpa batas).
     *
     * @return list<string>|null
     */
    private function scope(): ?array
    {
        return $this->authorization->inspectTarget(PartnerAccess::VIEW, null, null)->allowed()
            ? null
            : $this->authorization->visibleNodeIds(PartnerAccess::VIEW);
    }

    /**
     * @param  list<string>  $partnerIds
     * @param  list<string>|null  $nodes  null = tanpa saringan lembaga
     * @return array<string, list<UnitRow>>
     */
    private function units(string $tenantId, array $partnerIds, ?array $nodes): array
    {
        $rows = DB::table('pt_partner_units as u')
            ->join('organizations as o', 'o.id', '=', 'u.organization_id')
            ->where('u.tenant_id', $tenantId)
            ->whereIn('u.partner_id', $partnerIds)
            ->when($nodes !== null, fn ($query) => $query->whereIn('u.organization_id', $nodes ?? []))
            ->orderByDesc('u.is_active')->orderBy('o.code')->orderBy('u.kind')
            ->get(['u.id', 'u.partner_id', 'u.kind', 'u.is_active', 'o.code', 'o.name']);

        $units = [];

        foreach ($rows as $row) {
            $units[(string) $row->partner_id][] = [
                'id' => (string) $row->id,
                'kind' => (string) $row->kind,
                'kind_label' => BusinessKind::from((string) $row->kind)->label(),
                'organization' => "{$row->code} — {$row->name}",
                'is_active' => (bool) $row->is_active,
            ];
        }

        return $units;
    }
}
