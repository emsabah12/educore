<?php

namespace Modules\Partner\Domain\Member;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Tautan orang ↔ mitra (PRD-015 §6). Aktif selama end_on kosong. Jangan membuat/mengubah langsung; pakai
 * Modules\Partner\Application\Member\ManagePartnerMembers.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $partner_id
 * @property string $membership_id
 * @property MemberRole $role
 * @property bool $account_created_by_partner
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable|null $end_on
 * @property string|null $created_by
 * @property string|null $ended_by
 */
class PartnerMember extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pt_partner_members';

    protected $fillable = [
        'tenant_id', 'partner_id', 'membership_id', 'role', 'account_created_by_partner', 'start_on', 'end_on',
        'created_by', 'ended_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'account_created_by_partner' => 'boolean',
            'start_on' => 'immutable_date',
            'end_on' => 'immutable_date',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function isActive(): bool
    {
        return $this->end_on === null;
    }
}
