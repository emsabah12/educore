<?php

namespace Modules\Inventory\Domain\Maintenance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Perawatan / servis satu aset (PRD-013 §10.2, IV-6b). `qty_*` = jumlah yang dirawat per kondisi asal; `result_*` =
 * kondisi hasil (terisi saat Selesai). Biaya hanya catatan (OD-IV-31).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $asset_id
 * @property string|null $report_id
 * @property MaintenanceKind $kind
 * @property int $qty_good
 * @property int $qty_minor
 * @property int $qty_major
 * @property MaintenanceHandler $handled_by
 * @property string|null $vendor_name
 * @property CarbonImmutable $started_on
 * @property CarbonImmutable|null $finished_on
 * @property int|null $result_good
 * @property int|null $result_minor
 * @property int|null $result_major
 * @property int|null $cost
 * @property string|null $document_number
 * @property string|null $invoice_path
 * @property string|null $invoice_name
 * @property string|null $note
 * @property MaintenanceStatus $status
 * @property string|null $cancel_reason
 * @property string|null $created_by
 * @property string|null $finished_by
 * @property string|null $cancelled_by
 */
class Maintenance extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_maintenances';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MaintenanceKind::class,
            'handled_by' => MaintenanceHandler::class,
            'status' => MaintenanceStatus::class,
            'qty_good' => 'integer',
            'qty_minor' => 'integer',
            'qty_major' => 'integer',
            'result_good' => 'integer',
            'result_minor' => 'integer',
            'result_major' => 'integer',
            'cost' => 'integer',
            'started_on' => 'immutable_date',
            'finished_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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

    public function handlerText(): string
    {
        return $this->handled_by === MaintenanceHandler::Vendor ? 'Vendor '.(string) $this->vendor_name : 'Internal';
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
