<?php

namespace Modules\Inventory\Domain\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Aset tetap (PRD-013 §6.1): per unit atau kolektif. `organization_id` = lembaga pemilik (hak akses mengikuti kolom
 * ini); `location_id` = ruangan tempat barang berada.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $category_id
 * @property string $location_id
 * @property string|null $receipt_id
 * @property string $code
 * @property string $name
 * @property string|null $brand_model
 * @property string|null $serial_number
 * @property string|null $specification
 * @property AssetTracking $tracking
 * @property int $qty_good
 * @property int $qty_minor
 * @property int $qty_major
 * @property AssetStatus $status
 * @property AcquisitionSource $acquisition_source
 * @property CarbonImmutable $acquired_on
 * @property int|null $unit_value
 * @property string|null $document_number
 * @property string $verify_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Asset extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_assets';

    protected $fillable = [
        'tenant_id', 'organization_id', 'category_id', 'location_id', 'receipt_id', 'code', 'name', 'brand_model',
        'serial_number', 'specification', 'tracking', 'qty_good', 'qty_minor', 'qty_major', 'status',
        'acquisition_source', 'acquired_on', 'unit_value', 'document_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tracking' => AssetTracking::class,
            'status' => AssetStatus::class,
            'acquisition_source' => AcquisitionSource::class,
            'acquired_on' => 'immutable_date',
            'qty_good' => 'integer',
            'qty_minor' => 'integer',
            'qty_major' => 'integer',
            'unit_value' => 'integer',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function quantity(): int
    {
        return $this->qty_good + $this->qty_minor + $this->qty_major;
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
