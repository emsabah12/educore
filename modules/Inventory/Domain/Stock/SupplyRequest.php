<?php

namespace Modules\Inventory\Domain\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Permintaan barang habis pakai oleh pegawai (PRD-013 §8.5), ditujukan ke petugas sarpras satu lembaga.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $requester_id
 * @property RequestStatus $status
 * @property string|null $note
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reject_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SupplyRequest extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_supply_requests';

    protected $fillable = ['tenant_id', 'organization_id', 'requester_id', 'status', 'note', 'decided_by', 'decided_at', 'reject_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => RequestStatus::class, 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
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
