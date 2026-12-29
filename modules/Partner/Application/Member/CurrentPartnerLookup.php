<?php

namespace Modules\Partner\Application\Member;

use Modules\Partner\Contracts\CurrentPartner;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Partner\Partner;

/**
 * Isi kontrak CurrentPartner; aturannya satu sumber dengan Usaha saya (PartnerMembers::current).
 */
final class CurrentPartnerLookup implements CurrentPartner
{
    public function __construct(private readonly PartnerMembers $members) {}

    public function of(string $tenantId, string $membershipId): ?array
    {
        $member = $this->members->current($tenantId, $membershipId);
        $partner = $member === null ? null : Partner::query()->withoutGlobalScope('tenant')->find($member->partner_id);

        return $member === null || $partner === null
            ? null
            : ['id' => $partner->id, 'name' => $partner->name, 'is_manager' => $member->role === MemberRole::Manager];
    }
}
