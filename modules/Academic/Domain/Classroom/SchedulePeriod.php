<?php

namespace Modules\Academic\Domain\Classroom;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Periode jadwal khusus sebuah lembaga (PRD-002 AC-14c), mis. "Ramadan 1448". Hanya periode AKTIF yang
 * menggantikan jadwal reguler; DRAF belum dipakai modul mana pun.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $academic_year_id
 * @property string $name
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property string $status
 * @property string|null $slot_set_id paket jam periode ini (AC-14b); kosong = paket reguler
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SchedulePeriod extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    public const DRAFT = 'DRAF';

    public const ACTIVE = 'AKTIF';

    protected $table = 'ac_schedule_periods';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'academic_year_id',
        'name',
        'start_date',
        'end_date',
        'status',
        'slot_set_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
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
