<?php

namespace Modules\Dormitory\Application\Violation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Application\Notification\DormitoryEmails;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use Modules\Dormitory\Domain\Violation\ViolationException;

/**
 * Catat & batalkan pelanggaran santri (PRD-010 DM-11, OD-DA-03, OD-DA-14). Hak akses diperiksa controller.
 *
 * - Santri Aktif (penempatan Penghuni); jenis aktif dari katalog lembaga pemilik asramanya.
 * - Tanggal kejadian hari ini s.d. 30 hari ke belakang; harus berada di tahun ajaran kalender lembaga pemilik.
 * - Nama jenis, kategori, dan poin disalin. Kronologi opsional ≤ 300.
 * - Batal: alasan 5–300, pembatal bukan pencatat; catatan tetap tersimpan dan tidak dihitung.
 */
final class ManageViolations
{
    public const NOTE_MAX = 300;

    public const BACKDATE_DAYS = 30;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ViolationYears $years,
    ) {}

    /**
     * @throws ViolationException
     */
    public function record(string $tenantId, string $placementId, string $typeId, string $date, ?string $note, string $actorId): string
    {
        $date = trim($date);
        $today = BusinessClock::todayString();

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw ViolationException::make('date', 'Isi tanggal kejadian.');
        }

        if ($date > $today) {
            throw ViolationException::make('date', 'Tanggal kejadian tidak boleh di masa depan.');
        }

        if ($date < CarbonImmutable::parse($today)->subDays(self::BACKDATE_DAYS)->toDateString()) {
            throw ViolationException::make('date', 'Tanggal kejadian paling lama '.self::BACKDATE_DAYS.' hari yang lalu.');
        }

        $note = trim((string) preg_replace('/\s+/u', ' ', (string) $note));

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw ViolationException::make('note', 'Kronologi paling banyak '.self::NOTE_MAX.' karakter.');
        }

        return DB::transaction(function () use ($tenantId, $placementId, $typeId, $date, $note, $actorId): string {
            $placement = Str::isUuid($placementId)
                ? Placement::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($placementId)->lockForUpdate()->first()
                : null;

            if (! $placement instanceof Placement || $placement->status !== PlacementStatus::Active) {
                throw ViolationException::make('placement_id', 'Santri ini tidak sedang tinggal di asrama.');
            }

            if ($placement->category !== PlacementCategory::Resident) {
                throw ViolationException::make('placement_id', 'Pelanggaran hanya dicatat untuk santri, bukan pengawas.');
            }

            $type = Str::isUuid($typeId)
                ? DB::table('dm_violation_types')->where('tenant_id', $tenantId)->where('organization_id', $placement->organization_id)->where('id', $typeId)->first()
                : null;

            if ($type === null || ! (bool) $type->is_active) {
                throw ViolationException::make('type_id', 'Pilih jenis pelanggaran dari katalog lembaga asrama ini.');
            }

            if ($placement->check_in_on !== null && $date < $placement->check_in_on->toDateString()) {
                throw ViolationException::make('date', 'Tanggal kejadian sebelum santri masuk kamar ini.');
            }

            $year = $this->years->nameFor($tenantId, $placement->organization_id, $date)
                ?? throw ViolationException::make('date', 'Belum ada tahun ajaran yang memuat tanggal ini di kalender lembaga.');
            $id = (string) Str::uuid7();

            DB::table('dm_violations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'organization_id' => $placement->organization_id,
                'dormitory_id' => $placement->dormitory_id,
                'room_id' => $placement->room_id,
                'placement_id' => $placement->id,
                'membership_id' => $placement->membership_id,
                'type_id' => (string) $type->id,
                'type_name' => (string) $type->name,
                'category' => (string) $type->category,
                'points' => (int) $type->points,
                'occurred_on' => $date,
                'academic_year_name' => $year,
                'note' => $note === '' ? null : $note,
                'recorded_by' => $actorId,
                'created_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

            $this->log(DormitoryAuditAction::VIOLATION_RECORDED, $id);
            app(DormitoryEmails::class)->violationRecorded($id, $actorId);

            return $id;
        });
    }

    /**
     * @throws ViolationException
     */
    public function cancel(string $tenantId, string $violationId, string $reason, string $actorId): void
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', $reason));

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
            throw ViolationException::make('reason', 'Tulis alasan pembatalan (5–300 karakter).');
        }

        DB::transaction(function () use ($tenantId, $violationId, $reason, $actorId): void {
            $row = Str::isUuid($violationId)
                ? DB::table('dm_violations')->where('tenant_id', $tenantId)->where('id', $violationId)->lockForUpdate()->first()
                : null;

            if ($row === null) {
                throw ViolationException::make('form', 'Catatan pelanggaran tidak ditemukan.');
            }

            if ($row->cancelled_at !== null) {
                throw ViolationException::make('form', 'Catatan ini sudah dibatalkan. Muat ulang halaman.');
            }

            if ($row->recorded_by === $actorId) {
                throw ViolationException::make('form', 'Pencatat tidak bisa membatalkan catatannya sendiri. Minta Pengurus/Kepala Asrama lain.');
            }

            DB::table('dm_violations')->where('id', $row->id)->update([
                'cancelled_at' => CarbonImmutable::now(), 'cancelled_by' => $actorId, 'cancel_reason' => $reason, 'updated_at' => CarbonImmutable::now(),
            ]);

            $this->log(DormitoryAuditAction::VIOLATION_CANCELLED, (string) $row->id);
        });
    }

    private function log(string $action, string $violationId): void
    {
        $row = DB::table('dm_violations as v')
            ->join('memberships as m', 'm.id', '=', 'v.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('v.id', $violationId)
            ->first(['v.tenant_id', 'v.organization_id', 'v.type_name', 'v.points', 'v.academic_year_name', 'p.name']);

        if ($row === null) {
            return;
        }

        // Kronologi & alasan batal tidak dicatat (bisa memuat data pribadi).
        $this->audit->record($action, DormitoryAuditAction::SUBJECT_VIOLATION, $violationId, [
            'santri' => (string) $row->name, 'jenis' => (string) $row->type_name, 'poin' => (int) $row->points, 'tahun_ajaran' => (string) $row->academic_year_name,
        ], organizationId: (string) $row->organization_id, tenantId: (string) $row->tenant_id);
    }
}
