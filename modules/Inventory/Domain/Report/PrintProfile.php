<?php

namespace Modules\Inventory\Domain\Report;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Identitas cetak per lembaga (PRD-013 §21.3, OD-IV-75): kepala kartu & penanda tangan KIR format pemerintah.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string|null $title
 * @property list<array{label: string, value: string}> $header_lines
 * @property string|null $location_code
 * @property string|null $city
 * @property string|null $left_title
 * @property string|null $left_name
 * @property string|null $left_number
 * @property string|null $right_title
 * @property string|null $right_name
 * @property string|null $right_number
 * @property string|null $footer_note
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PrintProfile extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_print_profiles';

    protected $fillable = [
        'tenant_id', 'organization_id', 'title', 'header_lines', 'location_code', 'city',
        'left_title', 'left_name', 'left_number', 'right_title', 'right_name', 'right_number', 'footer_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['header_lines' => 'array'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
