<?php

namespace Modules\Inventory\Domain\OwnershipTransfer;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Pengajuan pindah kepemilikan aset antar lembaga (PRD-013 §16, IV-12a). Barangnya di `inv_ownership_transfer_items`.
 * Punya dua lembaga (asal & tujuan), jadi hak akses dicek controller per lembaga (§16.4).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $from_organization_id
 * @property string $to_organization_id
 * @property string $reason
 * @property OwnershipTransferStatus $status
 * @property string $submitted_by
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reject_reason
 * @property string|null $to_location_id
 * @property CarbonImmutable|null $received_on
 * @property CarbonImmutable|null $created_at
 */
class OwnershipTransfer extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_ownership_transfers';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OwnershipTransferStatus::class,
            'decided_at' => 'immutable_datetime',
            'received_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
