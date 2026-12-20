<?php

namespace Modules\Inventory\Domain\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Barang habis pakai di katalog yayasan (PRD-013 §8.1), mis. "Kertas HVS A4 70 gsm" bersatuan rim.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $category_id
 * @property string $name
 * @property string $unit
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Supply extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_supplies';

    protected $fillable = ['tenant_id', 'category_id', 'name', 'unit', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
