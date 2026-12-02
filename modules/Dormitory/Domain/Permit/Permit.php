<?php

namespace Modules\Dormitory\Domain\Permit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Izin keluar/pulang santri (PRD-010 DM-9). Pemilik otorisasi = lembaga pemilik asrama. Jangan membuat/mengubah
 * langsung; pakai Modules\Dormitory\Application\Permit\ManagePermits.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $dormitory_id
 * @property string $room_id
 * @property string $placement_id
 * @property string $membership_id
 * @property PermitKind $kind
 * @property string $purpose
 * @property string|null $destination
 * @property CarbonImmutable $planned_out_at
 * @property CarbonImmutable $planned_return_at
 * @property string|null $pickup_name
 * @property string|null $pickup_relation
 * @property PermitStatus $status
 * @property string|null $requested_by
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable|null $out_at
 * @property string|null $out_by
 * @property CarbonImmutable|null $returned_at
 * @property string|null $returned_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Permit extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'dm_permits';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'dormitory_id',
        'room_id',
        'placement_id',
        'membership_id',
        'kind',
        'purpose',
        'destination',
        'planned_out_at',
        'planned_return_at',
        'pickup_name',
        'pickup_relation',
        'status',
        'requested_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PermitKind::class,
            'status' => PermitStatus::class,
            'planned_out_at' => 'immutable_datetime',
            'planned_return_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'out_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function owningTenantId(): string
    {
        return $this->tenant_id;
    }

    public function owningOrganizationId(): string
    {
        return $this->organization_id;
    }
}
