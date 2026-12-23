<?php

namespace Modules\Inventory\Domain\Damage;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;
use Modules\Inventory\Domain\Asset\AssetCondition;

/**
 * Laporan kerusakan aset tetap (PRD-013 §10.1, IV-6a). `severity`/`quantity` = isian pelapor; `accepted_*` = hasil
 * verifikasi petugas (hanya bila Diterima).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $asset_id
 * @property string $reporter_id
 * @property AssetCondition $severity
 * @property int $quantity
 * @property string $description
 * @property DamageStatus $status
 * @property AssetCondition|null $accepted_severity
 * @property int|null $accepted_quantity
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reject_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class DamageReport extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_damage_reports';

    protected $fillable = [
        'tenant_id', 'organization_id', 'asset_id', 'reporter_id', 'severity', 'quantity', 'description', 'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => AssetCondition::class,
            'accepted_severity' => AssetCondition::class,
            'status' => DamageStatus::class,
            'quantity' => 'integer',
            'accepted_quantity' => 'integer',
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
