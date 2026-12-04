<?php

namespace Modules\Dormitory\Application\Notification;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Application\Notification\WhatsAppTemplate;
use Modules\Core\Application\Notification\WhatsAppTemplates;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Domain\Permit\PermitKind;
use Modules\Dormitory\Domain\Permit\PermitStatus;

/**
 * Notifikasi email Asrama (PRD-010 DM-15, OD-DA-04): satu email per kejadian.
 *
 * Petugas:
 * - izin santri dicatat → pemegang `permits.approve` di pemilik asrama;
 * - mutasi biasa diajukan → pemegang `mutations.approve` di pemilik asal **dan** tujuan;
 * - kelebihan muatan diajukan → pemegang `overflow.approve`;
 * - santri terlambat kembali (sekali per izin, dikirim perintah terjadwal) → pemegang `permits.manage`, pencatat izin,
 *   dan wali kamar aktif kamar itu.
 * Orang tua/wali tercatat (lewat kontrak Academic):
 * - izin anak disetujui / berangkat / kembali;
 * - pelanggaran anak dicatat (jenis, poin, total poin tahun ajaran).
 *
 * WhatsApp (DM-16): setiap kejadian juga punya template WhatsApp (teks di docs/operations/WHATSAPP-KAPSO.md); dikirim
 * hanya ke penerima yang menyetujui. Parameter = nilai {{1}}, {{2}}, … berurutan.
 *
 * Pelaku aksi tidak dikirimi email tentang aksinya sendiri. Isi email tanpa keperluan, tujuan, penjemput, alasan, atau
 * kronologi; rinciannya dibuka di aplikasi.
 */
final class DormitoryEmails
{
    public const PERMIT_PENDING = 'dormitory.permit_pending';

    public const MUTATION_PENDING = 'dormitory.mutation_pending';

    public const OVERFLOW_PENDING = 'dormitory.overflow_pending';

    public const PERMIT_LATE = 'dormitory.permit_late';

    public const CHILD_PERMIT = 'dormitory.child_permit';

    public const CHILD_VIOLATION = 'dormitory.child_violation';

    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly EmailRecipients $recipients,
        private readonly GuardianChildren $guardians,
    ) {}

    /**
     * Template WhatsApp Asrama (DM-16b): teks body yang diajukan ke Meta + contoh nilai. Harus sama dengan
     * docs/operations/WHATSAPP-KAPSO.md §2 dan urutan parameter di pemanggil.
     */
    public static function registerTemplates(WhatsAppTemplates $templates): void
    {
        $stop = ' Balas BERHENTI bila tidak ingin menerima pesan ini.';
        $templates->register('educore_izin_menunggu', 'Pemberitahuan asrama: {{1}} untuk {{2}} ({{3}}, kamar {{4}}) menunggu persetujuan Anda. Rencana keluar {{5}}, wajib kembali {{6}}. Silakan buka menu Asrama → Perizinan di EduCore.',
            ['Izin keluar', 'Ahmad', 'Asrama Putra Unit 1', 'A-101', '1 Desember 2026 10.00', '1 Desember 2026 13.00']);
        $templates->register('educore_mutasi_menunggu', 'Pemberitahuan asrama: {{1}} diajukan pindah dari kamar {{2}} ke {{3}}, kamar {{4}}. Silakan buka menu Asrama → Mutasi di EduCore.',
            ['Ahmad', 'A-101', 'Asrama Putra Unit 1', 'A-102']);
        $templates->register('educore_kelebihan_muatan_menunggu', 'Pemberitahuan asrama: {{1}} diajukan tinggal melebihi kapasitas di {{2}}, kamar {{3}}, sampai {{4}}. Silakan buka menu Asrama → Kelebihan muatan di EduCore.',
            ['Ahmad', 'Asrama Putra Unit 1', 'A-102', '15 Desember 2026']);
        $templates->register('educore_santri_terlambat', 'Pemberitahuan asrama: {{1}} ({{2}}, kamar {{3}}) belum kembali dari {{4}}. Wajib kembali {{5}}. Silakan cek menu Asrama → Perizinan di EduCore.',
            ['Ahmad', 'Asrama Putra Unit 1', 'A-101', 'izin keluar', '1 Desember 2026 13.00']);
        $templates->register('educore_izin_anak_disetujui', 'Kabar dari asrama: {{1}} untuk {{2}} dari {{3}} sudah disetujui. Rencana keluar {{4}}, wajib kembali {{5}}.'.$stop,
            ['Izin pulang', 'Ahmad', 'Asrama Putra Unit 1', '1 Desember 2026 10.00', '3 Desember 2026 17.00']);
        $templates->register('educore_izin_anak_berangkat', 'Kabar dari asrama: {{1}} berangkat dari {{2}} pada {{3}} ({{4}}). Wajib kembali {{5}}.'.$stop,
            ['Ahmad', 'Asrama Putra Unit 1', '1 Desember 2026 10.05', 'izin keluar', '1 Desember 2026 13.00']);
        $templates->register('educore_izin_anak_kembali', 'Kabar dari asrama: {{1}} sudah kembali ke {{2}} pada {{3}}.'.$stop,
            ['Ahmad', 'Asrama Putra Unit 1', '1 Desember 2026 12.15']);
        $templates->register('educore_pelanggaran_anak', 'Kabar dari asrama: pada {{1}}, {{2}} tercatat melanggar aturan {{3}}: {{4}} ({{5}} poin). Total poin tahun ajaran {{6}}: {{7}}.'.$stop,
            ['1 Desember 2026', 'Ahmad', 'Asrama Putra Unit 1', 'Terlambat kembali', '5', '2026/2027', '15']);
    }

    /**
     * Jenis email Asrama di Pengaturan → Notifikasi email.
     */
    public static function register(EmailNotificationKinds $kinds): void
    {
        $holds = fn (string $permission): \Closure => fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, $permission);

        $kinds->register(self::PERMIT_PENDING, 'Izin santri menunggu persetujuan', 'Saat izin keluar/pulang santri dicatat dan perlu Anda setujui.', EmailNotificationKinds::GROUP_STAFF, $holds(DormitoryAccess::PERMITS_APPROVE));
        $kinds->register(self::MUTATION_PENDING, 'Mutasi kamar menunggu persetujuan', 'Saat mutasi biasa diajukan dan perlu Anda setujui.', EmailNotificationKinds::GROUP_STAFF, $holds(DormitoryAccess::MUTATIONS_APPROVE));
        $kinds->register(self::OVERFLOW_PENDING, 'Kelebihan muatan darurat menunggu persetujuan', 'Saat pengurus mengajukan santri melebihi kapasitas kamar.', EmailNotificationKinds::GROUP_STAFF, $holds(DormitoryAccess::OVERFLOW_APPROVE));
        $kinds->register(self::PERMIT_LATE, 'Santri terlambat kembali', 'Sekali per izin, saat santri yang keluar melewati jam wajib kembali.', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, DormitoryAccess::PERMITS_MANAGE)
                || DB::table('dm_room_supervisors')->where('tenant_id', $tenantId)->where('membership_id', $membershipId)->whereNull('end_on')->exists());
        $isGuardian = fn (string $tenantId, string $membershipId): bool => app(GuardianChildren::class)->isGuardian($tenantId, $membershipId);
        $kinds->register(self::CHILD_PERMIT, 'Izin anak di asrama', 'Saat izin anak disetujui, anak berangkat, dan anak kembali ke asrama.', EmailNotificationKinds::GROUP_GUARDIAN, $isGuardian);
        $kinds->register(self::CHILD_VIOLATION, 'Pelanggaran anak di asrama', 'Saat pelanggaran anak dicatat, beserta total poin tahun ajaran.', EmailNotificationKinds::GROUP_GUARDIAN, $isGuardian);
    }

    public function permitRequested(string $permitId, string $actorId): void
    {
        $permit = $this->permit($permitId);

        if ($permit === null) {
            return;
        }

        $this->sender->send($permit->tenant_id, self::PERMIT_PENDING, $this->recipients->holders($permit->tenant_id, DormitoryAccess::PERMITS_APPROVE, $permit->organization_id), new EmailMessage(
            "{$permit->kind_label} {$permit->name} menunggu persetujuan",
            [
                "{$permit->kind_label} untuk {$permit->name} ({$permit->dormitory}, kamar {$permit->room}) menunggu persetujuan Anda.",
                'Rencana keluar '.self::moment($permit->planned_out_at).', wajib kembali '.self::moment($permit->planned_return_at).'.',
            ],
            'Buka Perizinan',
            '/asrama/izin?tab=menunggu',
        ), $actorId, new WhatsAppTemplate('educore_izin_menunggu', [
            $permit->kind_label, $permit->name, $permit->dormitory, $permit->room, self::moment($permit->planned_out_at), self::moment($permit->planned_return_at),
        ]));
    }

    /**
     * Kabar izin ke orang tua/wali: disetujui, berangkat, atau kembali.
     */
    public function childPermit(string $permitId, ?string $actorId): void
    {
        $permit = $this->permit($permitId);

        if ($permit === null) {
            return;
        }

        $whatsapp = match ($permit->status) {
            PermitStatus::Approved->value => new WhatsAppTemplate('educore_izin_anak_disetujui', [$permit->kind_label, $permit->name, $permit->dormitory, self::moment($permit->planned_out_at), self::moment($permit->planned_return_at)]),
            PermitStatus::Out->value => new WhatsAppTemplate('educore_izin_anak_berangkat', [$permit->name, $permit->dormitory, self::moment($permit->out_at), $permit->kind_label_lower, self::moment($permit->planned_return_at)]),
            PermitStatus::Returned->value => new WhatsAppTemplate('educore_izin_anak_kembali', [$permit->name, $permit->dormitory, self::moment($permit->returned_at)]),
            default => null,
        };
        [$subject, $line] = match ($permit->status) {
            PermitStatus::Approved->value => ["{$permit->kind_label} {$permit->name} disetujui", "{$permit->kind_label} {$permit->name} dari {$permit->dormitory} sudah disetujui. Rencana keluar ".self::moment($permit->planned_out_at).', wajib kembali '.self::moment($permit->planned_return_at).'.'],
            PermitStatus::Out->value => ["{$permit->name} berangkat dari asrama", "{$permit->name} berangkat dari {$permit->dormitory} pada ".self::moment($permit->out_at)." ({$permit->kind_label}). Wajib kembali ".self::moment($permit->planned_return_at).'.'],
            PermitStatus::Returned->value => ["{$permit->name} sudah kembali ke asrama", "{$permit->name} sudah kembali ke {$permit->dormitory} pada ".self::moment($permit->returned_at).'.'],
            default => [null, null],
        };

        if ($subject === null || $line === null) {
            return;
        }

        $family = $this->guardians->guardiansOfMember($permit->tenant_id, $permit->membership_id);

        if ($family['student_id'] === null) {
            return;
        }

        $this->sender->send($permit->tenant_id, self::CHILD_PERMIT, $family['guardian_membership_ids'], new EmailMessage(
            $subject,
            [$line],
            'Lihat anak saya',
            '/anak-saya/'.$family['student_id'],
        ), $actorId, $whatsapp);
    }

    public function mutationRequested(string $mutationId, string $actorId): void
    {
        $row = DB::table('dm_mutations as m')
            ->join('memberships as ms', 'ms.id', '=', 'm.membership_id')
            ->join('persons as p', 'p.id', '=', 'ms.person_id')
            ->join('dm_rooms as fr', 'fr.id', '=', 'm.from_room_id')
            ->join('dm_rooms as tr', 'tr.id', '=', 'm.to_room_id')
            ->join('dm_dormitories as td', 'td.id', '=', 'm.to_dormitory_id')
            ->where('m.id', $mutationId)
            ->first(['m.tenant_id', 'm.organization_id', 'm.to_organization_id', 'p.name', 'fr.code as from_room', 'tr.code as to_room', 'td.name as to_dormitory']);

        if ($row === null) {
            return;
        }

        $tenantId = (string) $row->tenant_id;
        $approvers = array_values(array_intersect(
            $this->recipients->holders($tenantId, DormitoryAccess::MUTATIONS_APPROVE, (string) $row->organization_id),
            $this->recipients->holders($tenantId, DormitoryAccess::MUTATIONS_APPROVE, (string) $row->to_organization_id),
        ));

        $this->sender->send($tenantId, self::MUTATION_PENDING, $approvers, new EmailMessage(
            "Mutasi kamar {$row->name} menunggu persetujuan",
            ["{$row->name} diajukan pindah dari kamar {$row->from_room} ke {$row->to_dormitory}, kamar {$row->to_room}. Pengajuan ini menunggu persetujuan Anda."],
            'Buka Mutasi',
            '/asrama/mutasi',
        ), $actorId, new WhatsAppTemplate('educore_mutasi_menunggu', [(string) $row->name, (string) $row->from_room, (string) $row->to_dormitory, (string) $row->to_room]));
    }

    public function overflowRequested(string $requestId, string $actorId): void
    {
        $row = DB::table('dm_overflow_requests as o')
            ->join('memberships as ms', 'ms.id', '=', 'o.membership_id')
            ->join('persons as p', 'p.id', '=', 'ms.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'o.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'o.dormitory_id')
            ->where('o.id', $requestId)
            ->first(['o.tenant_id', 'o.organization_id', 'o.until_date', 'p.name', 'r.code as room', 'd.name as dormitory']);

        if ($row === null) {
            return;
        }

        $this->sender->send((string) $row->tenant_id, self::OVERFLOW_PENDING, $this->recipients->holders((string) $row->tenant_id, DormitoryAccess::OVERFLOW_APPROVE, (string) $row->organization_id), new EmailMessage(
            "Kelebihan muatan darurat {$row->name} menunggu persetujuan",
            ["{$row->name} diajukan tinggal melebihi kapasitas di {$row->dormitory}, kamar {$row->room}, sampai ".self::date((string) $row->until_date).'. Pengajuan ini menunggu persetujuan Anda.'],
            'Buka Kelebihan muatan',
            '/asrama/kelebihan-muatan',
        ), $actorId, new WhatsAppTemplate('educore_kelebihan_muatan_menunggu', [(string) $row->name, (string) $row->dormitory, (string) $row->room, self::date((string) $row->until_date)]));
    }

    public function violationRecorded(string $violationId, string $actorId): void
    {
        $row = DB::table('dm_violations as v')
            ->join('memberships as ms', 'ms.id', '=', 'v.membership_id')
            ->join('persons as p', 'p.id', '=', 'ms.person_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'v.dormitory_id')
            ->where('v.id', $violationId)
            ->first(['v.tenant_id', 'v.organization_id', 'v.membership_id', 'v.type_name', 'v.points', 'v.occurred_on', 'v.academic_year_name', 'p.name', 'd.name as dormitory']);

        if ($row === null) {
            return;
        }

        $tenantId = (string) $row->tenant_id;
        $family = $this->guardians->guardiansOfMember($tenantId, (string) $row->membership_id);

        if ($family['student_id'] === null) {
            return;
        }

        $total = (int) DB::table('dm_violations')
            ->where('tenant_id', $tenantId)->where('organization_id', $row->organization_id)->where('membership_id', $row->membership_id)
            ->where('academic_year_name', $row->academic_year_name)->whereNull('cancelled_at')
            ->sum('points');

        $this->sender->send($tenantId, self::CHILD_VIOLATION, $family['guardian_membership_ids'], new EmailMessage(
            "Catatan pelanggaran asrama: {$row->name}",
            [
                'Pada '.self::date((string) $row->occurred_on).", {$row->name} tercatat melanggar aturan {$row->dormitory}: {$row->type_name} ({$row->points} poin).",
                "Total poin tahun ajaran {$row->academic_year_name}: {$total}.",
            ],
            'Lihat pelanggaran',
            '/anak-saya/'.$family['student_id'].'/pelanggaran',
        ), $actorId, new WhatsAppTemplate('educore_pelanggaran_anak', [
            self::date((string) $row->occurred_on), (string) $row->name, (string) $row->dormitory, (string) $row->type_name, (string) $row->points, (string) $row->academic_year_name, (string) $total,
        ]));
    }

    /**
     * Santri yang sedang Keluar dan sudah lewat jam wajib kembali, belum pernah diberitahukan. Dikirim sekali per izin.
     *
     * @return int jumlah izin yang diberitahukan
     */
    public function lateReturns(CarbonImmutable $now): int
    {
        $count = 0;

        foreach (DB::table('dm_permits')
            ->where('status', PermitStatus::Out->value)
            ->where('planned_return_at', '<', $now->utc())
            ->whereNull('late_notified_at')
            ->orderBy('planned_return_at')->limit(200)
            ->pluck('id') as $permitId) {
            $claimed = DB::table('dm_permits')->where('id', $permitId)->whereNull('late_notified_at')->update(['late_notified_at' => $now->utc()]);

            if ($claimed === 0) {
                continue;
            }

            $permit = $this->permit((string) $permitId);

            if ($permit === null) {
                continue;
            }

            $recipients = $this->recipients->holders($permit->tenant_id, DormitoryAccess::PERMITS_MANAGE, $permit->organization_id);

            if ($permit->requested_by !== null) {
                $recipients[] = $permit->requested_by;
            }

            foreach (DB::table('dm_room_supervisors')->where('room_id', $permit->room_id)->whereNull('end_on')->pluck('membership_id') as $supervisor) {
                $recipients[] = (string) $supervisor;
            }

            $this->sender->send($permit->tenant_id, self::PERMIT_LATE, $recipients, new EmailMessage(
                "{$permit->name} terlambat kembali ke asrama",
                ["{$permit->name} ({$permit->dormitory}, kamar {$permit->room}) belum kembali dari {$permit->kind_label_lower}. Wajib kembali ".self::moment($permit->planned_return_at).'.'],
                'Buka Perizinan',
                '/asrama/izin',
            ), null, new WhatsAppTemplate('educore_santri_terlambat', [$permit->name, $permit->dormitory, $permit->room, $permit->kind_label_lower, self::moment($permit->planned_return_at)]));
            $count++;
        }

        return $count;
    }

    /**
     * @return object{tenant_id: string, organization_id: string, membership_id: string, room_id: string, status: string, name: string, room: string, dormitory: string, kind_label: string, kind_label_lower: string, planned_out_at: string, planned_return_at: string, out_at: string|null, returned_at: string|null, requested_by: string|null}|null
     */
    private function permit(string $permitId): ?object
    {
        $row = DB::table('dm_permits as pm')
            ->join('memberships as ms', 'ms.id', '=', 'pm.membership_id')
            ->join('persons as p', 'p.id', '=', 'ms.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pm.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pm.dormitory_id')
            ->where('pm.id', $permitId)
            ->first(['pm.tenant_id', 'pm.organization_id', 'pm.membership_id', 'pm.room_id', 'pm.status', 'pm.kind', 'pm.planned_out_at', 'pm.planned_return_at', 'pm.out_at', 'pm.returned_at', 'pm.requested_by', 'p.name', 'r.code as room', 'd.name as dormitory']);

        if ($row === null) {
            return null;
        }

        $label = PermitKind::from((string) $row->kind)->label();

        return (object) [
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'membership_id' => (string) $row->membership_id,
            'room_id' => (string) $row->room_id,
            'status' => (string) $row->status,
            'name' => (string) $row->name,
            'room' => (string) $row->room,
            'dormitory' => (string) $row->dormitory,
            'kind_label' => $label,
            'kind_label_lower' => mb_strtolower($label),
            'planned_out_at' => (string) $row->planned_out_at,
            'planned_return_at' => (string) $row->planned_return_at,
            'out_at' => $row->out_at === null ? null : (string) $row->out_at,
            'returned_at' => $row->returned_at === null ? null : (string) $row->returned_at,
            'requested_by' => $row->requested_by === null ? null : (string) $row->requested_by,
        ];
    }

    /** "3 Desember 2026 13.00" di zona waktu yayasan. */
    private static function moment(?string $value): string
    {
        if ($value === null) {
            return '-';
        }

        $time = CarbonImmutable::parse($value, 'UTC')->setTimezone(BusinessClock::timezone());

        return self::date($time->toDateString()).' '.$time->format('H.i');
    }

    private static function date(string $date): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', substr($date, 0, 10)));

        return $day.' '.self::MONTHS[$month - 1].' '.$year;
    }
}
