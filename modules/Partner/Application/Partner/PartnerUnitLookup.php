<?php

namespace Modules\Partner\Application\Partner;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Isi kontrak PartnerUnits (PRD-014 §5 butir 2).
 */
final class PartnerUnitLookup implements PartnerUnits
{
    public function selectable(string $tenantId, string $organizationId, string $kind): array
    {
        if (! Str::isUuid($organizationId)) {
            return [];
        }

        $options = [];

        foreach ($this->active($tenantId, $organizationId, $kind)->orderByRaw('lower(p.name)')->get(['p.id', 'p.name']) as $row) {
            $options[] = ['id' => (string) $row->id, 'name' => (string) $row->name];
        }

        return $options;
    }

    public function lockSelectable(string $tenantId, string $organizationId, string $kind, string $partnerId): bool
    {
        return Str::isUuid($organizationId) && Str::isUuid($partnerId)
            && $this->active($tenantId, $organizationId, $kind)->where('p.id', $partnerId)->lock('for share')->first(['p.id']) !== null;
    }

    public function organizationIds(string $tenantId, string $kind): array
    {
        $ids = [];

        foreach (DB::table('pt_partner_units')->where('tenant_id', $tenantId)->where('kind', $kind)->distinct()->pluck('organization_id') as $id) {
            $ids[] = (string) $id;
        }

        return $ids;
    }

    public function names(string $tenantId, array $partnerIds): array
    {
        $names = [];

        foreach (DB::table('pt_partners')->where('tenant_id', $tenantId)->whereIn('id', $partnerIds)->get(['id', 'name']) as $row) {
            $names[(string) $row->id] = (string) $row->name;
        }

        return $names;
    }

    private function active(string $tenantId, string $organizationId, string $kind): Builder
    {
        return DB::table('pt_partner_units as u')
            ->join('pt_partners as p', 'p.id', '=', 'u.partner_id')
            ->where('u.tenant_id', $tenantId)
            ->where('u.organization_id', $organizationId)
            ->where('u.kind', $kind)
            ->where('u.is_active', true)
            ->where('p.is_active', true);
    }
}
