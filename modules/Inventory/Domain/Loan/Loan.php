<?php

namespace Modules\Inventory\Domain\Loan;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Peminjaman aset tetap (PRD-013 §9): satu lembaga pemilik, banyak barang (`inv_loan_items`). Tidak pernah dihapus.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $borrower_id
 * @property BorrowerKind $borrower_kind
 * @property string $responsible_id
 * @property string $purpose
 * @property CarbonImmutable|null $loaned_on
 * @property CarbonImmutable $due_on
 * @property LoanStatus $status
 * @property string|null $requested_by
 * @property string|null $created_by
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reject_reason
 * @property CarbonImmutable|null $late_notified_at
 * @property CarbonImmutable|null $finished_on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Loan extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_loans';

    protected $fillable = [
        'tenant_id', 'organization_id', 'borrower_id', 'borrower_kind', 'responsible_id', 'purpose', 'loaned_on', 'due_on',
        'status', 'requested_by', 'created_by', 'decided_by', 'decided_at', 'reject_reason', 'late_notified_at', 'finished_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'borrower_kind' => BorrowerKind::class,
            'status' => LoanStatus::class,
            'loaned_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'finished_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'late_notified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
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
