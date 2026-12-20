<?php

namespace Modules\Inventory\Domain\Transfer;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Mutasi lokasi (PRD-013 §7.1): satu kali pindah ke satu ruangan tujuan, berisi satu atau banyak barang
 * (`inv_transfer_items`). Tidak bisa diubah/dihapus (trigger database).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $to_location_id
 * @property CarbonImmutable $moved_on
 * @property string $reason
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 */
class Transfer extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'inv_transfers';

    protected $fillable = ['tenant_id', 'to_location_id', 'moved_on', 'reason', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['moved_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
