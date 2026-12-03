<?php

namespace Modules\Dormitory\Application\Permit;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Application\Notification\DormitoryEmails;
use Modules\Dormitory\Domain\Permit\Permit;
use Modules\Dormitory\Domain\Permit\PermitException;
use Modules\Dormitory\Domain\Permit\PermitKind;
use Modules\Dormitory\Domain\Permit\PermitStatus;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;

/**
 * Izin keluar/pulang santri (PRD-010 DM-9, OD-DA-02). Hak akses diperiksa controller; di sini aturan isinya.
 *
 * - Hanya santri (penempatan kategori Penghuni) yang sedang Aktif. Satu izin terbuka per santri.
 * - Izin **keluar**: kembali di hari yang sama. Izin **pulang**: paling lama 30 hari [ASUMSI]; penjemput opsional.
 * - Rencana keluar tidak sebelum hari ini; rencana kembali sesudah rencana keluar. Jam dari form = zona waktu yayasan.
 * - Disetujui/ditolak oleh pemilik izin setujui, bukan pencatatnya. Tolak wajib alasan.
 * - Dibatalkan selama belum berangkat. Berangkat (DISETUJUI → KELUAR) dan Kembali (KELUAR → KEMBALI) memakai jam
 *   sekarang; kembali sesudah rencana = terlambat (dihitung, tidak disimpan).
 */
final class ManagePermits
{
    public const PURPOSE_MAX = 300;

    public const DESTINATION_MAX = 150;

    public const NOTE_MAX = 300;

    public const HOME_MAX_DAYS = 30;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DormitoryEmails $emails,
    ) {}

    /**
     * @param  array{kind: string, purpose: string|null, destination: string|null, planned_out: string|null, planned_return: string|null, pickup_name: string|null, pickup_relation: string|null}  $input
     *
     * @throws PermitException
     */
    public function request(string $tenantId, string $placementId, array $input, string $actorId): Permit
    {
        $kind = PermitKind::tryFrom($input['kind']) ?? throw PermitException::make('kind', 'Pilih jenis izin.');
        $purpose = self::text($input['purpose'], self::PURPOSE_MAX);

        if ($purpose === null || mb_strlen($purpose) < 3) {
            throw PermitException::make('purpose', 'Tulis keperluan izin (minimal 3 karakter).');
        }

        $out = self::moment($input['planned_out'], 'planned_out', 'Isi rencana waktu keluar.');
        $return = self::moment($input['planned_return'], 'planned_return', 'Isi rencana waktu kembali.');

        if ($out->lt(BusinessClock::today())) {
            throw PermitException::make('planned_out', 'Rencana keluar tidak boleh sebelum hari ini.');
        }

        if ($return->lte($out)) {
            throw PermitException::make('planned_return', 'Rencana kembali harus sesudah rencana keluar.');
        }

        if ($kind === PermitKind::Out && $return->toDateString() !== $out->toDateString()) {
            throw PermitException::make('planned_return', 'Izin keluar harus kembali di hari yang sama. Pakai izin pulang untuk menginap.');
        }

        if ($kind === PermitKind::Home && $return->gt($out->addDays(self::HOME_MAX_DAYS))) {
            throw PermitException::make('planned_return', 'Izin pulang paling lama '.self::HOME_MAX_DAYS.' hari.');
        }

        try {
            return DB::transaction(function () use ($tenantId, $placementId, $kind, $purpose, $input, $out, $return, $actorId): Permit {
                $placement = $this->activeResident($tenantId, $placementId);

                if (Permit::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('membership_id', $placement->membership_id)->whereIn('status', PermitStatus::openValues())->exists()) {
                    throw PermitException::make('form', 'Santri ini masih punya izin yang belum selesai. Selesaikan atau batalkan dulu.');
                }

                $permit = new Permit;
                $permit->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $placement->organization_id,
                    'dormitory_id' => $placement->dormitory_id,
                    'room_id' => $placement->room_id,
                    'placement_id' => $placement->id,
                    'membership_id' => $placement->membership_id,
                    'kind' => $kind,
                    'purpose' => $purpose,
                    'destination' => self::text($input['destination'], self::DESTINATION_MAX),
                    'planned_out_at' => $out->utc(),
                    'planned_return_at' => $return->utc(),
                    'pickup_name' => $kind === PermitKind::Home ? self::text($input['pickup_name'], 100) : null,
                    'pickup_relation' => $kind === PermitKind::Home ? self::text($input['pickup_relation'], 30) : null,
                    'status' => PermitStatus::Pending,
                    'requested_by' => $actorId,
                ]);
                $permit->save();

                $this->record(DormitoryAuditAction::PERMIT_REQUESTED, $permit);
                $this->emails->permitRequested($permit->id, $actorId);

                return $permit;
            });
        } catch (UniqueConstraintViolationException) {
            throw PermitException::make('form', 'Santri ini masih punya izin yang belum selesai. Selesaikan atau batalkan dulu.');
        }
    }

    /**
     * @throws PermitException
     */
    public function approve(string $tenantId, string $permitId, string $actorId, ?string $note): void
    {
        $this->transition($tenantId, $permitId, PermitStatus::Pending, function (Permit $permit) use ($actorId, $note): string {
            if ($permit->requested_by === $actorId) {
                throw PermitException::make('form', 'Izin yang Anda catat sendiri tidak bisa Anda setujui. Minta Kepala Asrama lain.');
            }

            $permit->status = PermitStatus::Approved;
            $permit->decided_by = $actorId;
            $permit->decided_at = CarbonImmutable::now();
            $permit->decision_note = self::text($note, self::NOTE_MAX);

            return DormitoryAuditAction::PERMIT_APPROVED;
        });
        $this->emails->childPermit($permitId, $actorId);
    }

    /**
     * @throws PermitException
     */
    public function reject(string $tenantId, string $permitId, string $actorId, ?string $note): void
    {
        $note = self::text($note, self::NOTE_MAX);

        if ($note === null) {
            throw PermitException::make('note', 'Tulis alasan penolakan.');
        }

        $this->transition($tenantId, $permitId, PermitStatus::Pending, function (Permit $permit) use ($actorId, $note): string {
            $permit->status = PermitStatus::Rejected;
            $permit->decided_by = $actorId;
            $permit->decided_at = CarbonImmutable::now();
            $permit->decision_note = $note;

            return DormitoryAuditAction::PERMIT_REJECTED;
        });
    }

    /**
     * Batalkan izin yang belum berangkat.
     *
     * @throws PermitException
     */
    public function cancel(string $tenantId, string $permitId, string $actorId): void
    {
        $this->transition($tenantId, $permitId, [PermitStatus::Pending, PermitStatus::Approved], function (Permit $permit) use ($actorId): string {
            $permit->status = PermitStatus::Cancelled;
            $permit->decided_by ??= $actorId;
            $permit->decided_at ??= CarbonImmutable::now();

            return DormitoryAuditAction::PERMIT_CANCELLED;
        });
    }

    /**
     * Santri berangkat (DISETUJUI → KELUAR).
     *
     * @throws PermitException
     */
    public function depart(string $tenantId, string $permitId, string $actorId, CarbonImmutable $now): void
    {
        $this->transition($tenantId, $permitId, PermitStatus::Approved, function (Permit $permit) use ($tenantId, $actorId, $now): string {
            $this->activeResident($tenantId, $permit->placement_id);
            $permit->status = PermitStatus::Out;
            $permit->out_at = $now;
            $permit->out_by = $actorId;

            return DormitoryAuditAction::PERMIT_DEPARTED;
        });
        $this->emails->childPermit($permitId, $actorId);
    }

    /**
     * Santri kembali (KELUAR → KEMBALI). Pencatat kosong = otomatis (mis. tap kios, DM-9b).
     *
     * @throws PermitException
     */
    public function markReturned(string $tenantId, string $permitId, ?string $actorId, CarbonImmutable $now): void
    {
        $this->transition($tenantId, $permitId, PermitStatus::Out, function (Permit $permit) use ($actorId, $now): string {
            $permit->status = PermitStatus::Returned;
            $permit->returned_at = $now->lt($permit->out_at ?? $now) ? $permit->out_at : $now;
            $permit->returned_by = $actorId;

            return DormitoryAuditAction::PERMIT_RETURNED;
        });
        $this->emails->childPermit($permitId, $actorId);
    }

    /**
     * Kembali otomatis saat santri yang sedang Keluar menempel kartu di kios asrama (DM-9b): pencatat kosong =
     * otomatis. Mengembalikan label jenis izin ("Izin pulang") bila ada yang ditutup, null bila tidak sedang keluar.
     */
    public function returnFromKiosk(string $tenantId, string $dormitoryId, string $membershipId, CarbonImmutable $now): ?string
    {
        $permit = DB::table('dm_permits')
            ->where('tenant_id', $tenantId)
            ->where('dormitory_id', $dormitoryId)
            ->where('membership_id', $membershipId)
            ->where('status', PermitStatus::Out->value)
            ->first(['id', 'kind']);

        if ($permit === null) {
            return null;
        }

        try {
            $this->markReturned($tenantId, (string) $permit->id, null, $now);
        } catch (PermitException) {
            // Baru saja ditutup petugas pada saat yang sama: tidak perlu apa-apa lagi.
            return null;
        }

        return PermitKind::from((string) $permit->kind)->label();
    }

    /**
     * @param  PermitStatus|list<PermitStatus>  $from
     * @param  callable(Permit): string  $change  mengembalikan aksi audit
     *
     * @throws PermitException
     */
    private function transition(string $tenantId, string $permitId, PermitStatus|array $from, callable $change): void
    {
        DB::transaction(function () use ($tenantId, $permitId, $from, $change): void {
            $permit = Str::isUuid($permitId)
                ? Permit::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($permitId)->lockForUpdate()->first()
                : null;

            if (! $permit instanceof Permit) {
                throw PermitException::make('form', 'Izin tidak ditemukan.');
            }

            if (! in_array($permit->status, is_array($from) ? $from : [$from], true)) {
                throw PermitException::make('form', 'Status izin sudah berubah ('.$permit->status->label().'). Muat ulang halaman.');
            }

            $action = $change($permit);
            $permit->save();
            $this->record($action, $permit);
        });
    }

    /**
     * @throws PermitException
     */
    private function activeResident(string $tenantId, string $placementId): Placement
    {
        $placement = Str::isUuid($placementId)
            ? Placement::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($placementId)->lockForUpdate()->first()
            : null;

        if (! $placement instanceof Placement || $placement->status !== PlacementStatus::Active) {
            throw PermitException::make('placement_id', 'Santri ini tidak sedang tinggal di asrama.');
        }

        if ($placement->category !== PlacementCategory::Resident) {
            throw PermitException::make('placement_id', 'Izin hanya untuk santri, bukan pengawas.');
        }

        return $placement;
    }

    /**
     * Isian datetime-local ("YYYY-MM-DDTHH:MM") menurut zona waktu yayasan.
     *
     * @throws PermitException
     */
    private static function moment(?string $value, string $field, string $empty): CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            throw PermitException::make($field, $empty);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $value) !== 1) {
            throw PermitException::make($field, 'Format tanggal & jam tidak dikenali.');
        }

        $moment = CarbonImmutable::createFromFormat('Y-m-d H:i', str_replace('T', ' ', $value), BusinessClock::timezone());

        if (! $moment instanceof CarbonImmutable || $moment->format('Y-m-d H:i') !== str_replace('T', ' ', $value)) {
            throw PermitException::make($field, 'Tanggal atau jam tidak valid.');
        }

        return $moment;
    }

    private static function text(?string $value, int $max): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function record(string $action, Permit $permit): void
    {
        $name = (string) DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $permit->membership_id)->value('p.name');
        $room = (string) DB::table('dm_rooms')->where('id', $permit->room_id)->value('code');

        // Keperluan, tujuan, penjemput, dan catatan tidak dicatat (data pribadi).
        $this->audit->record(
            $action,
            DormitoryAuditAction::SUBJECT_PERMIT,
            $permit->id,
            ['santri' => $name, 'kamar' => $room, 'jenis' => $permit->kind->value],
            organizationId: $permit->organization_id,
            tenantId: $permit->tenant_id,
        );
    }
}
