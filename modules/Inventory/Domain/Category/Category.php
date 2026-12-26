<?php

namespace Modules\Inventory\Domain\Category;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Kategori barang milik yayasan (PRD-013 §5.1). Kode tetap seumur hidup karena dipakai di kode barang (OD-IV-05).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property CategoryKind $kind
 * @property bool $is_active
 * @property string|null $depreciation_method IV-14 (kosong = garis lurus)
 * @property int|null $useful_life_months IV-14 (kosong = 48 bulan)
 * @property string|null $asset_account_id IV-14 akun Pembukuan (kosong = bawaan)
 * @property string|null $accumulated_account_id
 * @property string|null $expense_account_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Category extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_categories';

    protected $fillable = ['tenant_id', 'code', 'name', 'kind', 'is_active'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => CategoryKind::class, 'is_active' => 'boolean', 'useful_life_months' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
