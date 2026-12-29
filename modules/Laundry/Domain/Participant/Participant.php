<?php

namespace Modules\Laundry\Domain\Participant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Peserta laundry (PRD-014 §4). Jangan membuat/mengubah langsung; pakai
 * Modules\Laundry\Application\Participant\ManageParticipants.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $enrollment_id
 * @property string $partner_id
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable|null $end_on hari terakhir menjadi peserta
 * @property EndKind|null $end_kind
 * @property string|null $end_reason
 * @property string|null $created_by
 * @property string|null $ended_by
 */
class Participant extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'ld_participants';

    protected $fillable = [
        'tenant_id', 'organization_id', 'enrollment_id', 'partner_id', 'start_on', 'end_on', 'end_kind', 'end_reason',
        'created_by', 'ended_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_on' => 'immutable_date', 'end_on' => 'immutable_date', 'end_kind' => EndKind::class];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function statusOn(string $today): ParticipantStatus
    {
        return ParticipantStatus::on($today, $this->start_on->toDateString(), $this->end_on?->toDateString());
    }

    /** Ganti mitra hanya dari kepesertaan yang belum punya tanggal akhir. */
    public function canSwitch(): bool
    {
        return $this->end_on === null;
    }

    /** Boleh dihentikan, atau digeser tanggal berhentinya selama belum lewat. */
    public function canStop(string $today): bool
    {
        return $this->end_on === null
            || ($this->end_kind === EndKind::Stopped && $this->end_on->toDateString() >= $today);
    }

    /** Salah input: hanya sebelum atau tepat di hari mulainya. */
    public function canCancel(string $today): bool
    {
        return $this->end_on === null && $this->start_on->toDateString() >= $today;
    }
}
