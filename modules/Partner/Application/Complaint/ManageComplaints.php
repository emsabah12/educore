<?php

namespace Modules\Partner\Application\Complaint;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Notification\PartnerNotifications;
use Modules\Partner\Contracts\PartnerCustomerRegistry;
use Modules\Partner\Domain\Complaint\Complaint;
use Modules\Partner\Domain\Complaint\ComplaintSource;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Modules\Partner\Domain\PartnerException;

/**
 * Alur komplain kinerja mitra (PRD-015 §8a, MT-3). Izin dan cakupan diperiksa pemanggil. Audit mencatat langkahnya
 * tanpa uraian, tanggapan, maupun alasan (§9).
 */
final class ManageComplaints
{
    public const BODY_MIN = 10;

    public const BODY_MAX = 500;

    public const REASON_MIN = 5;

    public const REASON_MAX = 200;

    public function __construct(
        private readonly PartnerCustomerRegistry $customers,
        private readonly AuditLogger $audit,
        private readonly PartnerNotifications $notifications,
    ) {}

    /**
     * @throws PartnerException
     */
    public function submit(PartnerUnit $unit, ComplaintSource $source, string $reporterId, ?string $studentMembershipId, string $body): Complaint
    {
        $body = self::text($body, 'body', 'Uraian', self::BODY_MIN, self::BODY_MAX);

        if ($source === ComplaintSource::Student && $studentMembershipId === null) {
            throw PartnerException::make('student', 'Pilih santri yang menyampaikan komplain ini.');
        }

        // Wali: hubungan anak dan mitranya sudah diperiksa modul usaha (GuardianComplaints).
        if ($source !== ComplaintSource::Guardian && $studentMembershipId !== null
            && $this->customers->find($unit->kind->value)?->serves($unit->tenant_id, $unit->organization_id, $unit->partner_id, $studentMembershipId) !== true) {
            throw PartnerException::make('student', 'Santri ini tidak dilayani mitra itu.');
        }

        return DB::transaction(function () use ($unit, $source, $reporterId, $studentMembershipId, $body): Complaint {
            $partner = Partner::query()->withoutGlobalScope('tenant')->findOrFail($unit->partner_id);

            if (! $unit->is_active || ! $partner->is_active) {
                throw PartnerException::make('unit', 'Mitra ini sudah tidak aktif di lembaga itu.');
            }

            $complaint = new Complaint;
            $complaint->fill([
                'tenant_id' => $unit->tenant_id, 'partner_id' => $unit->partner_id, 'organization_id' => $unit->organization_id, 'kind' => $unit->kind,
                'source' => $source, 'reporter_id' => $reporterId, 'student_membership_id' => $studentMembershipId, 'body' => $body, 'status' => ComplaintStatus::New,
            ]);
            $complaint->save();
            $this->record(PartnerAuditAction::COMPLAINT_CREATED, $complaint, ['asal' => $source->label()]);
            $this->notifications->complaintSubmitted($complaint);

            return $complaint;
        });
    }

    /**
     * @throws PartnerException
     */
    public function forward(Complaint $complaint, string $actorId): void
    {
        $this->step($complaint, [ComplaintStatus::New], PartnerAuditAction::COMPLAINT_FORWARDED, function (Complaint $row) use ($actorId): void {
            $row->forceFill(['status' => ComplaintStatus::Forwarded, 'reviewed_by' => $actorId, 'reviewed_at' => now()]);
        }, fn (Complaint $row) => $this->notifications->complaintForwarded($row, $actorId));
    }

    /**
     * @throws PartnerException
     */
    public function reject(Complaint $complaint, string $reason, string $actorId): void
    {
        $reason = self::text($reason, 'reason', 'Alasan', self::REASON_MIN, self::REASON_MAX);
        $this->step($complaint, [ComplaintStatus::New], PartnerAuditAction::COMPLAINT_REJECTED, function (Complaint $row) use ($reason, $actorId): void {
            $row->forceFill(['status' => ComplaintStatus::Rejected, 'reject_reason' => $reason, 'reviewed_by' => $actorId, 'reviewed_at' => now()]);
        }, fn (Complaint $row) => $this->notifications->complaintDecided($row, $actorId));
    }

    /**
     * Tanggapan mitra; sekali dan tidak bisa diubah.
     *
     * @throws PartnerException
     */
    public function respond(Complaint $complaint, string $response, string $actorId): void
    {
        $response = self::text($response, 'response', 'Tanggapan', self::BODY_MIN, self::BODY_MAX);
        $this->step($complaint, [ComplaintStatus::Forwarded], PartnerAuditAction::COMPLAINT_ANSWERED, function (Complaint $row) use ($response, $actorId): void {
            $row->forceFill(['status' => ComplaintStatus::Answered, 'response' => $response, 'responded_by' => $actorId, 'responded_at' => now()]);
        }, fn (Complaint $row) => $this->notifications->complaintDecided($row, $actorId));
    }

    /**
     * Ditutup pesantren sesudah ditanggapi. Mitra yang tidak kunjung menanggapi tidak boleh membuat komplain
     * menggantung, jadi yang sudah diteruskan pun bisa ditutup [ASUMSI].
     *
     * @throws PartnerException
     */
    public function close(Complaint $complaint, string $actorId): void
    {
        $this->step($complaint, [ComplaintStatus::Forwarded, ComplaintStatus::Answered], PartnerAuditAction::COMPLAINT_CLOSED, function (Complaint $row) use ($actorId): void {
            $row->forceFill(['status' => ComplaintStatus::Closed, 'closed_by' => $actorId, 'closed_at' => now()]);
        });
    }

    /**
     * @param  list<ComplaintStatus>  $from
     * @param  Closure(Complaint): void  $change
     * @param  (Closure(Complaint): void)|null  $notify  sesudah tersimpan, di transaksi yang sama
     *
     * @throws PartnerException
     */
    private function step(Complaint $complaint, array $from, string $action, Closure $change, ?Closure $notify = null): void
    {
        DB::transaction(function () use ($complaint, $from, $action, $change, $notify): void {
            $row = Complaint::query()->withoutGlobalScope('tenant')->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if (! in_array($row->status, $from, true)) {
                throw PartnerException::make('form', "Komplain ini sudah berstatus {$row->status->label()}. Muat ulang halaman.");
            }

            $change($row);
            $row->save();
            $this->record($action, $row);

            if ($notify !== null) {
                $notify($row);
            }
        });
    }

    /**
     * @throws PartnerException
     */
    private static function text(string $value, string $field, string $label, int $min, int $max): string
    {
        $value = trim((string) preg_replace('/[^\S\n]+/u', ' ', str_replace(["\r\n", "\r"], "\n", $value)));

        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            throw PartnerException::make($field, "{$label} wajib diisi, {$min}–{$max} karakter.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(string $action, Complaint $complaint, array $changes = []): void
    {
        $partner = (string) DB::table('pt_partners')->where('id', $complaint->partner_id)->value('name');
        $this->audit->record($action, 'partner_complaint', $complaint->id, ['mitra' => $partner, 'jenis_usaha' => $complaint->kind->label()] + $changes, $complaint->organization_id, $complaint->tenant_id);
    }
}
