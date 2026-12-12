<?php

namespace Modules\Inventory\Domain\Location;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Penugasan PIC ruangan (PRD-013 §5.3). Satu yang aktif per ruangan; tidak dihapus, diakhiri dengan end_on.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $location_id
 * @property string $membership_id
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable|null $end_on
 * @property string|null $note
 * @property string|null $created_by
 * @property string|null $ended_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class RoomPic extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_room_pics';

    protected $fillable = ['tenant_id', 'organization_id', 'location_id', 'membership_id', 'start_on', 'end_on', 'note', 'created_by', 'ended_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_on' => 'immutable_date', 'end_on' => 'immutable_date'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function isActive(): bool
    {
        return $this->end_on === null;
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
