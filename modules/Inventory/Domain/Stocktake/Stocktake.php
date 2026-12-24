<?php

namespace Modules\Inventory\Domain\Stocktake;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Sesi stok opname aset tetap (PRD-013 §12, IV-8a).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $number
 * @property string $title
 * @property StocktakeStatus $status
 * @property CarbonImmutable $started_on
 * @property string|null $created_by
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property string|null $cancel_reason
 * @property string|null $writeoff_id
 * @property array<string, mixed>|null $summary
 * @property CarbonImmutable|null $created_at
 */
class Stocktake extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_stocktakes';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StocktakeStatus::class,
            'started_on' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
            'summary' => 'array',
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
