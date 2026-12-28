<?php

namespace Modules\Partner\Domain\Partner;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Tempat usaha mitra: jenis usaha di satu lembaga (PRD-015 §4). Tarif, tagihan, dan settlement mengikuti lembaga ini.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $partner_id
 * @property string $organization_id
 * @property BusinessKind $kind
 * @property bool $is_active
 */
class PartnerUnit extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pt_partner_units';

    protected $fillable = ['tenant_id', 'partner_id', 'organization_id', 'kind', 'is_active'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => BusinessKind::class, 'is_active' => 'boolean'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
