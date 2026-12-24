<?php

namespace Modules\Inventory\Domain\Writeoff;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Pengajuan penghapusan aset (PRD-013 §11, IV-7a). Barangnya di `inv_writeoff_items`.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $number
 * @property WriteoffReason $reason
 * @property string $explanation
 * @property WriteoffMethod|null $method
 * @property int|null $proceeds
 * @property int $total_value
 * @property WriteoffStatus $status
 * @property string|null $submitted_by
 * @property string|null $first_decided_by
 * @property CarbonImmutable|null $first_decided_at
 * @property string|null $first_note
 * @property int|null $limit_applied
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable|null $created_at
 */
class Writeoff extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_writeoffs';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => WriteoffReason::class,
            'method' => WriteoffMethod::class,
            'status' => WriteoffStatus::class,
            'proceeds' => 'integer',
            'total_value' => 'integer',
            'limit_applied' => 'integer',
            'first_decided_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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
