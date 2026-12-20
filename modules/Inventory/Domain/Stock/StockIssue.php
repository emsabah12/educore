<?php

namespace Modules\Inventory\Domain\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Catatan barang keluar (PRD-013 §8.4): satu gudang, banyak baris (riwayat stok `issue_id`). Tidak diubah; salah
 * catat → dibatalkan.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $location_id
 * @property CarbonImmutable $issued_on
 * @property string|null $recipient_id
 * @property string|null $recipient_name
 * @property string $purpose
 * @property string|null $request_id
 * @property string|null $created_by
 * @property CarbonImmutable|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 * @property CarbonImmutable|null $created_at
 */
class StockIssue extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_stock_issues';

    protected $fillable = ['tenant_id', 'organization_id', 'location_id', 'issued_on', 'recipient_id', 'recipient_name', 'purpose', 'request_id', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['issued_on' => 'immutable_date', 'voided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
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

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
