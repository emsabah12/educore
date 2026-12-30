<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Organization\AssignmentStatus;
use Modules\Core\Domain\Organization\OrganizationStatus;

/**
 * Siapa pemegang izin di satu lembaga, untuk memilih penerima notifikasi email (PRD-010 DM-15). Aturannya mengikuti
 * cakupan PRD-000 §7 tanpa konteks kerja (penerima tidak sedang login):
 * - role tingkat Yayasan berisi izin itu → penerima di lembaga mana pun;
 * - penugasan aktif di lembaga itu atau induknya (closure) dengan role berisi izin itu; penugasan tingkat Yayasan
 *   (tanpa lembaga) mencakup semua.
 * - [ASUMSI DM-15] Penugasan fungsional berfilter jenjang tidak ikut, karena jenjang tidak berlaku untuk asrama.
 */
final class EmailRecipients
{
    /**
     * @param  string|null  $organizationId  null = tingkat Yayasan: hanya pemegang role tingkat Yayasan (penugasan selalu
     *                                       melekat ke lembaga atau jenjang)
     * @return list<string> keanggotaan aktif
     */
    public function holders(string $tenantId, string $permission, ?string $organizationId): array
    {
        $tenantWide = DB::table('membership_roles as mr')
            ->join('role_permission as rp', 'rp.role_id', '=', 'mr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.tenant_id', $tenantId)
            ->where('p.key', $permission)
            ->select('mr.membership_id');

        if ($organizationId === null) {
            return $this->activeOnly($tenantId, $tenantWide->pluck('membership_id')->all());
        }

        $assigned = DB::table('organizational_assignments as oa')
            ->join('organizational_assignment_roles as ar', function (JoinClause $join): void {
                $join->on('ar.tenant_id', '=', 'oa.tenant_id')->on('ar.organizational_assignment_id', '=', 'oa.id');
            })
            ->join('role_permission as rp', 'rp.role_id', '=', 'ar.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->leftJoin('organizations as o', 'o.id', '=', 'oa.organization_id')
            ->where('oa.tenant_id', $tenantId)
            ->where('oa.status', AssignmentStatus::Active->value)
            ->whereNull('oa.jenjang_filter')
            ->where('p.key', $permission)
            ->where(function ($query) use ($tenantId, $organizationId): void {
                $query->whereNull('oa.organization_id')
                    ->orWhere(function ($inner) use ($tenantId, $organizationId): void {
                        $inner->where('o.status', OrganizationStatus::Active->value)
                            ->whereIn('oa.organization_id', DB::table('organization_closure')
                                ->where('tenant_id', $tenantId)
                                ->where('descendant_id', $organizationId)
                                ->select('ancestor_id'));
                    });
            })
            ->select('oa.membership_id');

        return $this->activeOnly($tenantId, $tenantWide->union($assigned)->pluck('membership_id')->all());
    }

    /**
     * Apakah keanggotaan ini memegang izin di lembaga mana pun (untuk menampilkan sakelar di pengaturan).
     */
    public function holdsAnywhere(string $tenantId, string $membershipId, string $permission): bool
    {
        $tenantWide = DB::table('membership_roles as mr')
            ->join('role_permission as rp', 'rp.role_id', '=', 'mr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.tenant_id', $tenantId)->where('mr.membership_id', $membershipId)->where('p.key', $permission)
            ->exists();

        return $tenantWide || DB::table('organizational_assignments as oa')
            ->join('organizational_assignment_roles as ar', function (JoinClause $join): void {
                $join->on('ar.tenant_id', '=', 'oa.tenant_id')->on('ar.organizational_assignment_id', '=', 'oa.id');
            })
            ->join('role_permission as rp', 'rp.role_id', '=', 'ar.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('oa.tenant_id', $tenantId)->where('oa.membership_id', $membershipId)
            ->where('oa.status', AssignmentStatus::Active->value)->whereNull('oa.jenjang_filter')
            ->where('p.key', $permission)
            ->exists();
    }

    /**
     * @param  array<mixed>  $membershipIds
     * @return list<string>
     */
    private function activeOnly(string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('memberships')->where('tenant_id', $tenantId)->whereIn('id', $membershipIds)->where('status', 'ACTIVE')->orderBy('id')->pluck('id') as $id) {
            $result[] = (string) $id;
        }

        return $result;
    }
}
