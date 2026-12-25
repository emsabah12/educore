<?php

namespace Modules\Inventory\Domain\Location;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Satu simpul pohon lokasi (PRD-013 §5.2). Milik node lembaga `organization_id` yang sama dengan induknya.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string|null $parent_id
 * @property LocationLevel $level
 * @property string $code
 * @property string $name
 * @property RoomType|null $room_type
 * @property bool $is_active
 * @property string|null $dormitory_building_id gedung asrama tertaut (IV-10)
 * @property string|null $dormitory_room_id kamar asrama tertaut (IV-10)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Location extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_locations';

    protected $fillable = ['tenant_id', 'organization_id', 'parent_id', 'level', 'code', 'name', 'room_type', 'is_active'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['level' => LocationLevel::class, 'room_type' => RoomType::class, 'is_active' => 'boolean'];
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
