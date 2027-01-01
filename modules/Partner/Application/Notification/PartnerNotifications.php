<?php

namespace Modules\Partner\Application\Notification;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Contracts\PartnerCustomerRegistry;
use Modules\Partner\Domain\Complaint\Complaint;
use Modules\Partner\Domain\Complaint\ComplaintSource;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Settlement\Settlement;

/**
 * Notifikasi Mitra (PRD-016 §6, NT-3): lonceng, push, dan email lewat pengirim bersama Core.
 *
 * - komplain baru → pemegang `complaints.manage` di lembaga itu;
 * - komplain diteruskan → penanggung jawab mitra, TANPA pelapor maupun santrinya (PRD-015 §8a, MT-U13);
 * - komplain ditanggapi atau ditolak → pelapor;
 * - penarikan dibayar, dan pengingat bila belum dikonfirmasi 3 hari → penanggung jawab mitra;
 * - mitra melapor uangnya belum diterima → pengelola penarikan di lembaga itu (MT-6).
 *
 * Uraian, tanggapan, dan alasan tidak pernah ikut; dibuka di aplikasi. Pelaku aksi dikecualikan.
 */
final class PartnerNotifications
{
    public const COMPLAINT_NEW = 'partner.complaint_new';

    public const COMPLAINT_FORWARDED = 'partner.complaint_forwarded';

    public const COMPLAINT_ANSWERED = 'partner.complaint_answered';

    public const COMPLAINT_REJECTED = 'partner.complaint_rejected';

    public const SETTLEMENT_PAID = 'partner.settlement_paid';

    public const RECEIPT_REMINDER = 'partner.receipt_reminder';

    public const RECEIPT_DISPUTED = 'partner.receipt_disputed';

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly EmailRecipients $recipients,
        private readonly PartnerCustomerRegistry $customers,
    ) {}

    public static function register(EmailNotificationKinds $kinds): void
    {
        $kinds->register(self::COMPLAINT_NEW, 'Komplain mitra perlu diperiksa', 'Saat ada komplain baru tentang mitra di lembaga yang Anda tangani.', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, PartnerAccess::COMPLAINTS_MANAGE));

        $isManager = fn (string $tenantId, string $membershipId): bool => DB::table('pt_partner_members as pm')->join('pt_partners as p', 'p.id', '=', 'pm.partner_id')
            ->where('pm.tenant_id', $tenantId)->where('pm.membership_id', $membershipId)->where('pm.role', MemberRole::Manager->value)->whereNull('pm.end_on')->where('p.is_active', true)->exists();
        $kinds->register(self::COMPLAINT_FORWARDED, 'Komplain untuk usaha saya', 'Saat pesantren meneruskan komplain yang perlu Anda tanggapi.', EmailNotificationKinds::GROUP_PERSONAL, $isManager);
        $kinds->register(self::SETTLEMENT_PAID, 'Penarikan dibayar', 'Saat hak usaha Anda sudah dibayarkan.', EmailNotificationKinds::GROUP_PERSONAL, $isManager);
        $kinds->register(self::RECEIPT_REMINDER, 'Pengingat konfirmasi uang diterima', 'Saat pembayaran penarikan belum Anda konfirmasi selama 3 hari.', EmailNotificationKinds::GROUP_PERSONAL, $isManager);
        $kinds->register(self::RECEIPT_DISPUTED, 'Uang penarikan belum diterima mitra', 'Saat mitra melapor uang penarikannya belum diterima.', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, PartnerAccess::SETTLEMENTS_MANAGE));

        // Pelapor: petugas yang boleh mencatat komplain, atau siapa pun yang pernah menyampaikannya (mis. orang tua).
        $isReporter = fn (string $tenantId, string $membershipId): bool => DB::table('pt_complaints')->where('tenant_id', $tenantId)->where('reporter_id', $membershipId)->exists()
            || app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, PartnerAccess::COMPLAINTS_CREATE);
        $kinds->register(self::COMPLAINT_ANSWERED, 'Komplain saya ditanggapi', 'Saat mitra menanggapi komplain yang Anda sampaikan.', EmailNotificationKinds::GROUP_PERSONAL, $isReporter);
        $kinds->register(self::COMPLAINT_REJECTED, 'Komplain saya ditolak', 'Saat komplain mitra yang Anda sampaikan tidak diteruskan.', EmailNotificationKinds::GROUP_PERSONAL, $isReporter);
    }

    public function complaintSubmitted(Complaint $complaint): void
    {
        ['partner' => $partner, 'organization' => $organization] = $this->names($complaint->partner_id, $complaint->organization_id);

        $this->sender->send($complaint->tenant_id, self::COMPLAINT_NEW, $this->recipients->holders($complaint->tenant_id, PartnerAccess::COMPLAINTS_MANAGE, $complaint->organization_id), new EmailMessage(
            "Komplain baru tentang {$partner}",
            ["Ada komplain baru tentang {$partner} ({$complaint->kind->label()}) di {$organization}.", 'Periksa uraiannya, lalu teruskan ke mitra atau tolak.'],
            'Buka komplain',
            '/mitra/komplain?status='.ComplaintStatus::New->value,
        ), $complaint->reporter_id);
    }

    public function complaintForwarded(Complaint $complaint, string $actorId): void
    {
        $this->sender->send($complaint->tenant_id, self::COMPLAINT_FORWARDED, $this->managers($complaint->tenant_id, $complaint->partner_id), new EmailMessage(
            'Ada komplain yang perlu ditanggapi',
            [
                "Pesantren meneruskan satu komplain tentang layanan {$complaint->kind->label()} Anda di ".$this->names($complaint->partner_id, $complaint->organization_id)['organization'].'.',
                'Buka untuk membaca uraiannya dan mengirim tanggapan.',
            ],
            'Buka komplain',
            '/usaha-saya/komplain',
        ), $actorId);
    }

    /** Ditanggapi mitra atau ditolak pesantren → pelapor. */
    public function complaintDecided(Complaint $complaint, string $actorId): void
    {
        $partner = $this->names($complaint->partner_id, $complaint->organization_id)['partner'];
        $answered = $complaint->status === ComplaintStatus::Answered;

        $this->sender->send($complaint->tenant_id, $answered ? self::COMPLAINT_ANSWERED : self::COMPLAINT_REJECTED, [$complaint->reporter_id], new EmailMessage(
            $answered ? "Komplain Anda tentang {$partner} sudah ditanggapi" : "Komplain Anda tentang {$partner} tidak diteruskan",
            [$answered ? "{$partner} sudah menanggapi komplain Anda. Buka untuk membaca tanggapannya." : "Komplain Anda tentang {$partner} tidak diteruskan ke mitra. Buka untuk membaca alasannya."],
            'Buka komplain',
            $this->reporterPath($complaint),
        ), $actorId);
    }

    public function settlementPaid(Settlement $settlement): void
    {
        $organization = $this->names($settlement->partner_id, $settlement->organization_id)['organization'];
        $paidOn = CarbonImmutable::parse((string) $settlement->paid_on)->settings(['locale' => 'id'])->translatedFormat('j F Y');

        $this->sender->send($settlement->tenant_id, self::SETTLEMENT_PAID, $this->managers($settlement->tenant_id, $settlement->partner_id), new EmailMessage(
            "Penarikan {$settlement->number} sudah dibayar",
            ["Hak usaha Anda di {$organization} sebesar Rp ".number_format($settlement->total, 0, ',', '.')." sudah dibayar pada {$paidOn}.", "Nomor penarikan: {$settlement->number}. Buka untuk melihat buktinya dan mengonfirmasi uangnya sudah diterima."],
            'Lihat rincian',
            "/usaha-saya/settlement/{$settlement->id}",
        ));
    }

    /** Belum dijawab 3 hari sesudah dibayar → penanggung jawab mitra (MT-6). */
    public function receiptReminder(Settlement $settlement): void
    {
        $organization = $this->names($settlement->partner_id, $settlement->organization_id)['organization'];

        $this->sender->send($settlement->tenant_id, self::RECEIPT_REMINDER, $this->managers($settlement->tenant_id, $settlement->partner_id), new EmailMessage(
            "Apakah uang {$settlement->number} sudah diterima?",
            ["Penarikan Anda di {$organization} sebesar Rp ".number_format($settlement->total, 0, ',', '.').' tercatat sudah dibayar, tetapi belum Anda konfirmasi.', 'Pilih Uang sudah diterima, atau laporkan bila belum.'],
            'Konfirmasi',
            "/usaha-saya/settlement/{$settlement->id}",
        ));
    }

    /** Mitra melapor belum diterima → pengelola penarikan. Alasannya dibaca di aplikasi (MT-6). */
    public function receiptDisputed(Settlement $settlement, string $actorId): void
    {
        ['partner' => $partner, 'organization' => $organization] = $this->names($settlement->partner_id, $settlement->organization_id);

        $this->sender->send($settlement->tenant_id, self::RECEIPT_DISPUTED, $this->recipients->holders($settlement->tenant_id, PartnerAccess::SETTLEMENTS_MANAGE, $settlement->organization_id), new EmailMessage(
            "{$partner} melapor uang {$settlement->number} belum diterima",
            ["{$partner} menyatakan pembayaran penarikan {$settlement->number} di {$organization} belum diterima.", 'Buka untuk membaca alasannya dan memeriksa bukti bayarnya.'],
            'Buka penarikan',
            "/mitra/settlement/{$settlement->id}",
        ), $actorId);
    }

    /** Orang tua membuka komplain di halaman anaknya (milik modul usaha); petugas di daftar komplain mitra. */
    private function reporterPath(Complaint $complaint): string
    {
        $guardianPath = $complaint->source === ComplaintSource::Guardian && $complaint->student_membership_id !== null
            ? $this->customers->find($complaint->kind->value)?->guardianComplaintPath($complaint->tenant_id, $complaint->student_membership_id)
            : null;

        return $guardianPath ?? ($complaint->source === ComplaintSource::Guardian ? '/anak-saya' : '/mitra/komplain');
    }

    /**
     * @return list<string>
     */
    private function managers(string $tenantId, string $partnerId): array
    {
        $ids = [];

        foreach (DB::table('pt_partner_members as pm')->join('pt_partners as p', 'p.id', '=', 'pm.partner_id')
            ->where('pm.tenant_id', $tenantId)->where('pm.partner_id', $partnerId)->where('pm.role', MemberRole::Manager->value)
            ->whereNull('pm.end_on')->where('p.is_active', true)->orderBy('pm.id')->pluck('pm.membership_id') as $id) {
            $ids[] = (string) $id;
        }

        return $ids;
    }

    /**
     * @return array{partner: string, organization: string}
     */
    private function names(string $partnerId, string $organizationId): array
    {
        return [
            'partner' => (string) DB::table('pt_partners')->where('id', $partnerId)->value('name'),
            'organization' => (string) DB::table('organizations')->where('id', $organizationId)->value('name'),
        ];
    }
}
