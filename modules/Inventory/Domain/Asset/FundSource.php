<?php

namespace Modules\Inventory\Domain\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Sumber dana aset milik yayasan (PRD-013 §21.2, OD-IV-74), mis. BOS, Komite, Yayasan. Berbeda dari sumber perolehan
 * (§6.2): sumber dana = dari mana uangnya. Tidak dihapus bila sudah dipakai; nonaktif = tidak bisa dipilih lagi.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class FundSource extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_fund_sources';

    protected $fillable = ['tenant_id', 'code', 'name', 'is_active'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
