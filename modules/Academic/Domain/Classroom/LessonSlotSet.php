<?php

namespace Modules\Academic\Domain\Classroom;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Paket jam pelajaran satu lembaga (PRD-002 §27.3, AC-14a), mis. "Reguler" atau "Ramadan".
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $name
 * @property bool $is_regular paket untuk jadwal reguler (tepat satu per lembaga); paket lain untuk periode khusus
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class LessonSlotSet extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'ac_lesson_slot_sets';

    protected $fillable = ['tenant_id', 'organization_id', 'name', 'is_regular'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_regular' => 'boolean'];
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
