<?php

namespace Modules\HR\Application\Notification;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\HR\Application\Authorization\HrAccess;
use Modules\HR\Contracts\EmployeeLookup;
use Modules\HR\Domain\Leave\LeaveRequest;
use Modules\HR\Domain\Leave\LeaveStatus;

/**
 * Notifikasi cuti (PRD-016 §6, NT-2): lonceng, push, dan email lewat pengirim bersama Core.
 *
 * - menunggu tahap lembaga → pemegang `leave.approve` di lembaga itu; menunggu tahap SDM → pemegang `leave.manage`
 *   tingkat Yayasan. Pegawai yang mengajukan tidak ikut walau ia sendiri penyetuju;
 * - disetujui (final, atau dicatat Admin SDM atas namanya) / ditolak → pegawai itu;
 * - sudah disetujui lalu dibatalkan Admin SDM → pegawai itu, supaya ia tidak tetap libur.
 *
 * Jenis cuti, alasan, dan catatan keputusan tidak ikut, karena bisa memuat keadaan kesehatan; dibuka di aplikasi.
 */
final class LeaveNotifications
{
    public const PENDING = 'hr.leave_pending';

    public const APPROVED = 'hr.leave_approved';

    public const REJECTED = 'hr.leave_rejected';

    public const CANCELLED = 'hr.leave_cancelled';

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly EmailRecipients $recipients,
    ) {}

    public static function register(EmailNotificationKinds $kinds): void
    {
        $kinds->register(self::PENDING, 'Cuti menunggu persetujuan', 'Saat pengajuan cuti pegawai perlu Anda setujui (tahap lembaga atau SDM).', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, HrAccess::LEAVE_APPROVE)
                || app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, HrAccess::LEAVE_MANAGE));
        $isEmployee = fn (string $tenantId, string $membershipId): bool => app(EmployeeLookup::class)->employeeIdForMembership($tenantId, $membershipId) !== null;
        $kinds->register(self::APPROVED, 'Cuti saya disetujui', 'Saat pengajuan cuti Anda disetujui, atau cuti Anda dicatat Admin SDM.', EmailNotificationKinds::GROUP_PERSONAL, $isEmployee);
        $kinds->register(self::REJECTED, 'Cuti saya ditolak', 'Saat pengajuan cuti Anda ditolak.', EmailNotificationKinds::GROUP_PERSONAL, $isEmployee);
        $kinds->register(self::CANCELLED, 'Cuti saya dibatalkan', 'Saat cuti Anda yang sudah disetujui dibatalkan Admin SDM.', EmailNotificationKinds::GROUP_PERSONAL, $isEmployee);
    }

    public function pending(LeaveRequest $request, ?string $actorId): void
    {
        $sdm = $request->current_step === 2;
        $holders = $this->recipients->holders($request->tenant_id, $sdm ? HrAccess::LEAVE_MANAGE : HrAccess::LEAVE_APPROVE, $sdm ? null : $request->organization_id);
        ['membership_id' => $employee, 'name' => $name] = $this->employee($request);

        $this->sender->send($request->tenant_id, self::PENDING, array_values(array_diff($holders, [$employee])), new EmailMessage(
            "Cuti {$name} menunggu persetujuan",
            [
                "{$name} mengajukan cuti ".$this->period($request).'.',
                $sdm ? 'Menunggu persetujuan Anda di tahap SDM.' : 'Menunggu persetujuan Anda di tahap lembaga.',
            ],
            'Buka Persetujuan cuti',
            '/persetujuan-cuti',
        ), $actorId);
    }

    public function decided(LeaveRequest $request, ?string $actorId): void
    {
        $approved = $request->status === LeaveStatus::Approved;

        $this->sender->send($request->tenant_id, $approved ? self::APPROVED : self::REJECTED, [$this->employee($request)['membership_id']], new EmailMessage(
            $approved ? 'Cuti Anda disetujui' : 'Cuti Anda ditolak',
            ['Cuti Anda '.$this->period($request).($approved ? ' sudah disetujui.' : ' ditolak. Alasannya ada di halaman Cuti saya.')],
            'Buka Cuti saya',
            '/cuti-saya',
        ), $actorId);
    }

    /** Cuti yang sudah disetujui dibatalkan Admin SDM. */
    public function cancelled(LeaveRequest $request, string $actorId): void
    {
        $this->sender->send($request->tenant_id, self::CANCELLED, [$this->employee($request)['membership_id']], new EmailMessage(
            'Cuti Anda dibatalkan',
            ['Cuti Anda '.$this->period($request).' yang sudah disetujui dibatalkan Admin SDM; jatahnya kembali.', 'Alasannya ada di halaman Cuti saya.'],
            'Buka Cuti saya',
            '/cuti-saya',
        ), $actorId);
    }

    private function period(LeaveRequest $request): string
    {
        $start = $request->start_date->settings(['locale' => 'id'])->translatedFormat('j F Y');
        $end = $request->end_date->settings(['locale' => 'id'])->translatedFormat('j F Y');

        return ($start === $end ? $start : "{$start} s.d. {$end}")." ({$request->days} hari kerja)";
    }

    /**
     * @return array{membership_id: string, name: string}
     */
    private function employee(LeaveRequest $request): array
    {
        $row = DB::table('hr_employees as e')->join('memberships as m', 'm.id', '=', 'e.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('e.id', $request->employee_id)->first(['e.membership_id', 'p.name']);

        return ['membership_id' => (string) $row?->membership_id, 'name' => (string) $row?->name];
    }
}
