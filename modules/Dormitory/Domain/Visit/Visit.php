<?php

namespace Modules\Dormitory\Domain\Visit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Kunjungan wali santri (PRD-010 DM-10). Pemilik otorisasi = lembaga pemilik asrama. Jangan membuat/mengubah
 * langsung; pakai Modules\Dormitory\Application\Visit\ManageVisits.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $dormitory_id
 * @property string $room_id
 * @property string $placement_id
 * @property string $membership_id
 * @property string|null $guardian_membership_id
 * @property string $visitor_name
 * @property VisitRelation $visitor_relation
 * @property int $visitor_count
 * @property CarbonImmutable $arrived_at
 * @property CarbonImmutable|null $left_at
 * @property bool $outside_schedule
 * @property string|null $note
 * @property string|null $recorded_by
 * @property string|null $left_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Visit extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'dm_visits';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'dormitory_id',
        'room_id',
        'placement_id',
        'membership_id',
        'guardian_membership_id',
        'visitor_name',
        'visitor_relation',
        'visitor_count',
        'arrived_at',
        'outside_schedule',
        'note',
        'recorded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visitor_relation' => VisitRelation::class,
            'visitor_count' => 'integer',
            'outside_schedule' => 'boolean',
            'arrived_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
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
