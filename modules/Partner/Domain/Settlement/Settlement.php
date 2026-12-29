<?php

namespace Modules\Partner\Domain\Settlement;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Settlement: pembayaran hak satu mitra di satu lembaga sampai tanggal cutoff (PRD-015 §7).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $partner_id
 * @property string $organization_id
 * @property string $number
 * @property CarbonImmutable $cutoff_on
 * @property int $total
 * @property int $item_count
 * @property SettlementStatus $status
 * @property string $expense_request_id
 * @property CarbonImmutable|null $paid_on
 * @property string|null $cancel_reason
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 */
class Settlement extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pt_settlements';

    protected $fillable = [
        'id', 'tenant_id', 'partner_id', 'organization_id', 'number', 'cutoff_on', 'total', 'item_count', 'status',
        'expense_request_id', 'paid_on', 'cancel_reason', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cutoff_on' => 'immutable_date', 'paid_on' => 'immutable_date', 'total' => 'integer', 'item_count' => 'integer',
            'status' => SettlementStatus::class,
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [SettlementStatus::Waiting, SettlementStatus::Approved], true);
    }
}
