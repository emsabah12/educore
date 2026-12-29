<?php

namespace Modules\Partner\Domain\Complaint;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;
use Modules\Partner\Domain\Partner\BusinessKind;

/**
 * Komplain kinerja mitra (PRD-015 §8a).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $partner_id
 * @property string $organization_id
 * @property BusinessKind $kind
 * @property ComplaintSource $source
 * @property string $reporter_id
 * @property string|null $student_membership_id
 * @property string $body
 * @property ComplaintStatus $status
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reject_reason
 * @property string|null $response
 * @property string|null $responded_by
 * @property CarbonImmutable|null $responded_at
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 */
class Complaint extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pt_complaints';

    protected $fillable = ['tenant_id', 'partner_id', 'organization_id', 'kind', 'source', 'reporter_id', 'student_membership_id', 'body', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => BusinessKind::class, 'source' => ComplaintSource::class, 'status' => ComplaintStatus::class,
            'reviewed_at' => 'immutable_datetime', 'responded_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
