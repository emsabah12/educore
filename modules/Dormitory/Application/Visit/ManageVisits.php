<?php

namespace Modules\Dormitory\Application\Visit;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\ActiveStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use Modules\Dormitory\Domain\Visit\Visit;
use Modules\Dormitory\Domain\Visit\VisitException;
use Modules\Dormitory\Domain\Visit\VisitRelation;

/**
 * Kunjungan wali santri (PRD-010 DM-10, OD-DA-09 s.d. OD-DA-11). Hak akses diperiksa controller; di sini aturan isinya.
 *
 * - Hanya santri (penempatan kategori Penghuni) yang sedang Aktif. Satu kunjungan berlangsung per santri.
 * - Pengunjung dipilih dari orang tua/wali tercatat santri itu (nama & hubungan dari data siswa), atau tamu lain
 *   (nama 2–100 karakter + hubungan diketik/dipilih). Jumlah orang 1–20. Tanpa nomor KTP/HP.
 * - Datang & Pulang memakai jam sekarang. Di luar jadwal kunjungan asrama tetap dicatat, bertanda.
 */
final class ManageVisits
{
    public const NAME_MAX = 100;

    public const NOTE_MAX = 200;

    public const COUNT_MAX = 20;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ActiveStudents $students,
        private readonly VisitSchedules $schedules,
    ) {}

    /**
     * @param  array{guardian_membership_id: string|null, visitor_name: string|null, visitor_relation: string|null, visitor_count: string|int|null, note: string|null}  $input
     *
     * @throws VisitException
     */
    public function record(string $tenantId, string $placementId, array $input, string $actorId, CarbonImmutable $now): Visit
    {
        $count = filter_var($input['visitor_count'], FILTER_VALIDATE_INT);

        if ($count === false || $count < 1 || $count > self::COUNT_MAX) {
            throw VisitException::make('visitor_count', 'Jumlah orang 1–'.self::COUNT_MAX.'.');
        }

        $note = self::text($input['note'], self::NOTE_MAX);
        $guardianId = trim((string) $input['guardian_membership_id']);

        try {
            return DB::transaction(function () use ($tenantId, $placementId, $input, $guardianId, $count, $note, $actorId, $now): Visit {
                $placement = $this->activeResident($tenantId, $placementId);
                [$name, $relation, $guardian] = $this->visitor($tenantId, $placement->membership_id, $guardianId, $input);

                if (Visit::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('membership_id', $placement->membership_id)->whereNull('left_at')->exists()) {
                    throw VisitException::make('form', 'Santri ini sedang dikunjungi. Catat pulang kunjungan sebelumnya dulu.');
                }

                $visit = new Visit;
                $visit->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $placement->organization_id,
                    'dormitory_id' => $placement->dormitory_id,
                    'room_id' => $placement->room_id,
                    'placement_id' => $placement->id,
                    'membership_id' => $placement->membership_id,
                    'guardian_membership_id' => $guardian,
                    'visitor_name' => $name,
                    'visitor_relation' => $relation,
                    'visitor_count' => $count,
                    'arrived_at' => $now,
                    'outside_schedule' => $this->schedules->isOpen($tenantId, $placement->dormitory_id, $now) === false,
                    'note' => $note,
                    'recorded_by' => $actorId,
                ]);
                $visit->save();

                $this->log(DormitoryAuditAction::VISIT_RECORDED, $visit);

                return $visit;
            });
        } catch (UniqueConstraintViolationException) {
            throw VisitException::make('form', 'Santri ini sedang dikunjungi. Catat pulang kunjungan sebelumnya dulu.');
        }
    }

    /**
     * Pengunjung pulang (jam sekarang).
     *
     * @throws VisitException
     */
    public function end(string $tenantId, string $visitId, string $actorId, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($tenantId, $visitId, $actorId, $now): void {
            $visit = Str::isUuid($visitId)
                ? Visit::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($visitId)->lockForUpdate()->first()
                : null;

            if (! $visit instanceof Visit) {
                throw VisitException::make('form', 'Kunjungan tidak ditemukan.');
            }

            if ($visit->left_at !== null) {
                throw VisitException::make('form', 'Kunjungan ini sudah dicatat pulang. Muat ulang halaman.');
            }

            $visit->left_at = $now->lt($visit->arrived_at) ? $visit->arrived_at : $now;
            $visit->left_by = $actorId;
            $visit->save();

            $this->log(DormitoryAuditAction::VISIT_ENDED, $visit);
        });
    }

    /**
     * @param  array{visitor_name: string|null, visitor_relation: string|null}  $input
     * @return array{0: string, 1: VisitRelation, 2: string|null}
     *
     * @throws VisitException
     */
    private function visitor(string $tenantId, string $studentMembershipId, string $guardianId, array $input): array
    {
        if ($guardianId !== '') {
            foreach ($this->students->guardiansOf($tenantId, [$studentMembershipId])[$studentMembershipId] ?? [] as $guardian) {
                if ($guardian['membership_id'] === $guardianId) {
                    return [$guardian['name'], VisitRelation::tryFrom($guardian['relation']) ?? VisitRelation::Other, $guardian['membership_id']];
                }
            }

            throw VisitException::make('guardian_membership_id', 'Orang tua/wali itu tidak tercatat untuk santri ini.');
        }

        $name = self::text($input['visitor_name'], self::NAME_MAX);

        if ($name === null || mb_strlen($name) < 2) {
            throw VisitException::make('visitor_name', 'Tulis nama pengunjung (minimal 2 karakter).');
        }

        $relation = VisitRelation::tryFrom((string) $input['visitor_relation']) ?? throw VisitException::make('visitor_relation', 'Pilih hubungan pengunjung dengan santri.');

        return [$name, $relation, null];
    }

    /**
     * @throws VisitException
     */
    private function activeResident(string $tenantId, string $placementId): Placement
    {
        $placement = Str::isUuid($placementId)
            ? Placement::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($placementId)->lockForUpdate()->first()
            : null;

        if (! $placement instanceof Placement || $placement->status !== PlacementStatus::Active) {
            throw VisitException::make('placement_id', 'Santri ini tidak sedang tinggal di asrama.');
        }

        if ($placement->category !== PlacementCategory::Resident) {
            throw VisitException::make('placement_id', 'Kunjungan hanya dicatat untuk santri, bukan pengawas.');
        }

        return $placement;
    }

    private static function text(?string $value, int $max): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function log(string $action, Visit $visit): void
    {
        $name = (string) DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $visit->membership_id)->value('p.name');
        $room = (string) DB::table('dm_rooms')->where('id', $visit->room_id)->value('code');

        // Nama pengunjung dan catatan tidak dicatat (data pribadi).
        $this->audit->record(
            $action,
            DormitoryAuditAction::SUBJECT_VISIT,
            $visit->id,
            ['santri' => $name, 'kamar' => $room, 'jumlah_orang' => $visit->visitor_count, 'di_luar_jadwal' => $visit->outside_schedule],
            organizationId: $visit->organization_id,
            tenantId: $visit->tenant_id,
        );
    }
}
