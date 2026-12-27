<?php

namespace Modules\Inventory\Domain\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Penerimaan barang: satu nota/dokumen dengan banyak barang (PRD-013 §6.2). Tidak diubah, hanya dibatalkan.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $location_id
 * @property CarbonImmutable $received_on
 * @property AcquisitionSource $source
 * @property ReceiptKind $kind
 * @property string|null $document_number
 * @property string|null $supplier
 * @property string|null $note
 * @property string|null $fund_source_id IV-17a sumber dana (aset tetap)
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $created_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 * @property string|null $expense_id pengeluaran Keuangan yang bertaut (IV-13)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Receipt extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_receipts';

    protected $fillable = [
        'tenant_id', 'organization_id', 'location_id', 'received_on', 'source', 'document_number', 'supplier', 'note',
        'file_path', 'file_name', 'created_by', 'kind', 'fund_source_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['source' => AcquisitionSource::class, 'kind' => ReceiptKind::class, 'received_on' => 'immutable_date', 'voided_at' => 'immutable_datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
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
