<?php

namespace Modules\Dormitory\Application\Overflow;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Application\Notification\DormitoryEmails;
use Modules\Dormitory\Application\Placement\ManagePlacements;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Mutation\EmergencyCategory;
use Modules\Dormitory\Domain\Overflow\OverflowException;
use Modules\Dormitory\Domain\Placement\Exceptions\PlacementException;
use Modules\Dormitory\Domain\Placement\Placement;
use stdClass;

/**
 * Pengajuan kelebihan muatan darurat dengan izin khusus (PRD-010 DM-13, OD-DA-19 s.d. OD-DA-22). Hak akses diperiksa
 * controller (ajukan: residents.manage; setujui/tolak: overflow.approve).
 *
 * - Diajukan dengan jenis (TEMPATKAN/PINDAH), kamar tujuan, santri, kategori, alasan 10–500, tanggal batas
 *   (hari ini s.d. +30 hari). Saat diajukan, semua aturan kecuali kapasitas langsung diperiksa (dry run).
 * - Disetujui oleh orang lain = langsung dilaksanakan (ManagePlacements::placeOverflow) dalam transaksi yang sama.
 * - Ditolak (alasan wajib) oleh penyetuju; dibatalkan oleh pengajunya. Satu pengajuan terbuka per santri.
 */
final class ManageOverflow
{
    public const KIND_PLACE = 'TEMPATKAN';

    public const KIND_MOVE = 'PINDAH';

    public const MAX_DAYS = 30;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ManagePlacements $placements,
    ) {}

    /**
     * @param  array{kind: string, membership_id: string, placement_id: string|null, category: string, reason: string, until: string}  $input
     *
     * @throws OverflowException
     */
    public function request(Room $room, array $input, string $actorId): string
    {
        $kind = in_array($input['kind'], [self::KIND_PLACE, self::KIND_MOVE], true) ? $input['kind'] : throw OverflowException::make('kind', 'Pilih jenis pengajuan.');
        $category = EmergencyCategory::tryFrom($input['category']) ?? throw OverflowException::make('category', 'Pilih kategori.');
        $reason = trim((string) preg_replace('/\s+/u', ' ', $input['reason']));

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw OverflowException::make('reason', 'Tulis alasan 10–500 karakter.');
        }

        $until = self::until($input['until']);
        $membershipId = trim($input['membership_id']);
        $fromPlacementId = null;

        if ($kind === self::KIND_MOVE) {
            $from = Str::isUuid((string) $input['placement_id'])
                ? Placement::query()->withoutGlobalScope('tenant')->where('tenant_id', $room->tenant_id)->whereKey($input['placement_id'])->first()
                : null;

            if (! $from instanceof Placement) {
                throw OverflowException::make('membership_id', 'Pilih santri yang akan dipindah.');
            }

            $membershipId = $from->membership_id;
            $fromPlacementId = $from->id;
        } elseif (! Str::isUuid($membershipId)) {
            throw OverflowException::make('membership_id', 'Pilih santri.');
        }

        try {
            return DB::transaction(function () use ($room, $kind, $category, $reason, $until, $membershipId, $fromPlacementId, $actorId): string {
                $this->check(fn () => $this->placements->placeOverflow($room->tenant_id, $room->id, $membershipId, $fromPlacementId, $until, null, $actorId, dryRun: true));

                $id = (string) Str::uuid7();
                DB::table('dm_overflow_requests')->insert([
                    'id' => $id, 'tenant_id' => $room->tenant_id, 'organization_id' => $room->organization_id, 'dormitory_id' => $room->dormitory_id,
                    'room_id' => $room->id, 'kind' => $kind, 'membership_id' => $membershipId, 'from_placement_id' => $fromPlacementId,
                    'category' => $category->value, 'reason' => $reason, 'until_date' => $until->toDateString(), 'status' => 'DIAJUKAN',
                    'requested_by' => $actorId, 'created_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now(),
                ]);
                $this->log(DormitoryAuditAction::OVERFLOW_REQUESTED, $id);
                app(DormitoryEmails::class)->overflowRequested($id, $actorId);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw OverflowException::make('membership_id', 'Santri ini sudah punya pengajuan kelebihan muatan yang menunggu persetujuan.');
        }
    }

    /**
     * Setujui = laksanakan. Penyetuju bukan pengaju.
     *
     * @throws OverflowException
     */
    public function approve(string $tenantId, string $requestId, ?string $note, string $actorId): void
    {
        DB::transaction(function () use ($tenantId, $requestId, $note, $actorId): void {
            $row = $this->open($tenantId, $requestId);

            if ($row->requested_by === $actorId) {
                throw OverflowException::make('form', 'Pengaju tidak bisa menyetujui pengajuannya sendiri. Minta Kepala Asrama lain.');
            }

            $placement = $this->check(fn () => $this->placements->placeOverflow(
                $tenantId,
                (string) $row->room_id,
                (string) $row->membership_id,
                $row->from_placement_id === null ? null : (string) $row->from_placement_id,
                CarbonImmutable::createFromFormat('!Y-m-d', (string) $row->until_date) ?: CarbonImmutable::parse((string) $row->until_date),
                (string) $row->id,
                $actorId,
            ));

            DB::table('dm_overflow_requests')->where('id', $row->id)->update([
                'status' => 'DISETUJUI', 'decided_by' => $actorId, 'decided_at' => CarbonImmutable::now(),
                'decision_note' => self::note($note), 'placement_id' => $placement?->id, 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->log(DormitoryAuditAction::OVERFLOW_APPROVED, (string) $row->id);
        });
    }

    /**
     * @throws OverflowException
     */
    public function reject(string $tenantId, string $requestId, string $note, string $actorId): void
    {
        $note = self::note($note);

        if ($note === null || mb_strlen($note) < 5) {
            throw OverflowException::make('note', 'Tulis alasan penolakan (5–300 karakter).');
        }

        DB::transaction(function () use ($tenantId, $requestId, $note, $actorId): void {
            $row = $this->open($tenantId, $requestId);
            DB::table('dm_overflow_requests')->where('id', $row->id)->update([
                'status' => 'DITOLAK', 'decided_by' => $actorId, 'decided_at' => CarbonImmutable::now(), 'decision_note' => $note, 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->log(DormitoryAuditAction::OVERFLOW_REJECTED, (string) $row->id);
        });
    }

    /**
     * Pengaju menarik pengajuannya.
     *
     * @throws OverflowException
     */
    public function cancel(string $tenantId, string $requestId, string $actorId): void
    {
        DB::transaction(function () use ($tenantId, $requestId, $actorId): void {
            $row = $this->open($tenantId, $requestId);

            if ($row->requested_by !== $actorId) {
                throw OverflowException::make('form', 'Hanya pengaju yang bisa membatalkan pengajuan ini.');
            }

            DB::table('dm_overflow_requests')->where('id', $row->id)->update([
                'status' => 'DIBATALKAN', 'decided_by' => $actorId, 'decided_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->log(DormitoryAuditAction::OVERFLOW_CANCELLED, (string) $row->id);
        });
    }

    /**
     * @throws OverflowException
     */
    private function open(string $tenantId, string $requestId): stdClass
    {
        $row = Str::isUuid($requestId)
            ? DB::table('dm_overflow_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->lockForUpdate()->first()
            : null;

        if ($row === null) {
            throw OverflowException::make('form', 'Pengajuan tidak ditemukan.');
        }

        if ($row->status !== 'DIAJUKAN') {
            throw OverflowException::make('form', 'Pengajuan ini sudah diputuskan. Muat ulang halaman.');
        }

        return $row;
    }

    /**
     * Pesan aturan penempatan diteruskan sebagai pesan pengajuan.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     *
     * @throws OverflowException
     */
    private function check(callable $action): mixed
    {
        try {
            return $action();
        } catch (PlacementException $exception) {
            $field = in_array($exception->field, ['membership_id', 'room_id'], true) ? $exception->field : 'form';

            throw OverflowException::make($field, $exception->getMessage());
        }
    }

    /**
     * @throws OverflowException
     */
    private static function until(string $value): CarbonImmutable
    {
        $value = trim($value);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw OverflowException::make('until', 'Isi tanggal batas.');
        }

        $today = BusinessClock::todayString();
        $max = CarbonImmutable::parse($today)->addDays(self::MAX_DAYS)->toDateString();

        if ($value < $today || $value > $max) {
            throw OverflowException::make('until', 'Tanggal batas antara hari ini dan '.self::MAX_DAYS.' hari ke depan.');
        }

        return $date;
    }

    private static function note(?string $value): ?string
    {
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $note === '' ? null : mb_substr($note, 0, 300);
    }

    private function log(string $action, string $requestId): void
    {
        $row = DB::table('dm_overflow_requests as o')
            ->join('memberships as m', 'm.id', '=', 'o.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'o.room_id')
            ->where('o.id', $requestId)
            ->first(['o.*', 'p.name', 'r.code as room']);

        if ($row === null) {
            return;
        }

        // Isi alasan & catatan keputusan tidak dicatat di audit.
        $this->audit->record($action, DormitoryAuditAction::SUBJECT_OVERFLOW, $requestId, [
            'santri' => (string) $row->name, 'kamar' => (string) $row->room, 'jenis' => (string) $row->kind,
            'kategori' => (string) $row->category, 'batas' => (string) $row->until_date,
        ], organizationId: (string) $row->organization_id, tenantId: (string) $row->tenant_id);
    }
}
