<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Kirim notifikasi ke sekumpulan keanggotaan lewat email (PRD-010 DM-15) dan, bila diberi template, WhatsApp (DM-16).
 *
 * Email:
 * - Hanya akun login aktif dengan email; akun tanpa email dilewati diam-diam (banyak orang tua memakai nomor HP).
 * - Pengguna yang mematikan jenis ini untuk email dilewati; satu email per alamat.
 * WhatsApp:
 * - Hanya keanggotaan aktif dengan **persetujuan aktif** (whatsapp_consents) dan nomor HP yang sah di data orang;
 *   tidak perlu akun login. Pengguna berakun yang mematikan jenis ini untuk WhatsApp dilewati; satu pesan per nomor.
 * - Dicatat ANTRE di whatsapp_messages lalu dikirim job antrean sesudah transaksi selesai.
 * Kotak notifikasi & push (PRD-016 NT-1): lihat UserNotifications.
 * Semuanya: pelaku aksi bisa dikecualikan.
 */
final class SendEmailNotification
{
    public const CHANNEL_EMAIL = 'EMAIL';

    public const CHANNEL_WHATSAPP = 'WHATSAPP';

    public const CHANNEL_PUSH = 'PUSH';

    /**
     * Antrean kiriman ke banyak orang sekaligus (mis. tagihan satu lembaga, PRD-016 NT-2): diproses sesudah antrean biasa,
     * supaya notifikasi persetujuan tidak ikut menunggu.
     */
    public const BULK_QUEUE = 'massal';

    public function __construct(
        private readonly EmailNotificationKinds $kinds,
        private readonly WhatsAppUsage $usage,
        private readonly UserNotifications $inbox,
    ) {}

    /**
     * @param  list<string>  $membershipIds
     * @param  bool  $bulk  bagian dari kiriman massal → antrean belakangan
     * @return int jumlah email yang diantrekan
     */
    public function send(string $tenantId, string $kind, array $membershipIds, EmailMessage $message, ?string $exceptMembershipId = null, ?WhatsAppTemplate $whatsapp = null, bool $bulk = false): int
    {
        if (! $this->kinds->has($kind)) {
            throw new InvalidArgumentException("Jenis notifikasi email {$kind} belum terdaftar.");
        }

        $membershipIds = array_values(array_unique(array_diff($membershipIds, [$exceptMembershipId])));

        if ($membershipIds === []) {
            return 0;
        }

        $this->inbox->record($tenantId, $kind, $membershipIds, $message, $bulk);

        if ($whatsapp !== null) {
            $this->queueWhatsApp($tenantId, $kind, $membershipIds, $whatsapp);
        }

        $rows = DB::table('memberships as m')
            ->join('users as u', 'u.person_id', '=', 'm.person_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('m.tenant_id', $tenantId)
            ->whereIn('m.id', $membershipIds)
            ->where('m.status', 'ACTIVE')
            ->where('u.status', 'ACTIVE')
            ->whereNotNull('u.email')
            ->whereNotExists(fn ($query) => $query->from('email_notification_opt_outs as o')
                ->whereColumn('o.user_id', 'u.id')->where('o.kind', $kind)->where('o.channel', self::CHANNEL_EMAIL))
            ->orderBy('u.email')
            ->get(['u.email', 'p.name']);

        $sent = [];

        foreach ($rows as $row) {
            $email = (string) $row->email;

            if (isset($sent[$email])) {
                continue;
            }

            $sent[$email] = true;
            Notification::route('mail', [$email => (string) $row->name])->notify((new EmailNotice((string) $row->name, $message))->onQueue($bulk ? self::BULK_QUEUE : null));
        }

        return count($sent);
    }

    /**
     * @param  list<string>  $membershipIds
     */
    private function queueWhatsApp(string $tenantId, string $kind, array $membershipIds, WhatsAppTemplate $template): void
    {
        $rows = DB::table('memberships as m')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('whatsapp_consents as c', function ($join): void {
                $join->on('c.membership_id', '=', 'm.id')->whereNull('c.revoked_at');
            })
            ->leftJoin('users as u', 'u.person_id', '=', 'm.person_id')
            ->where('m.tenant_id', $tenantId)
            ->whereIn('m.id', $membershipIds)
            ->where('m.status', 'ACTIVE')
            ->whereNotNull('p.phone')
            ->where(fn ($query) => $query->whereNull('u.id')->orWhereNotExists(fn ($inner) => $inner->from('email_notification_opt_outs as o')
                ->whereColumn('o.user_id', 'u.id')->where('o.kind', $kind)->where('o.channel', self::CHANNEL_WHATSAPP)))
            ->orderBy('m.id')
            ->get(['m.id', 'p.phone']);

        $queued = [];

        // Batas bulanan (DM-16b): diperiksa di bawah kunci per yayasan; lewat batas dicatat BATAS dan tidak dikirim.
        DB::transaction(function () use ($rows, $tenantId, $kind, $template, &$queued): void {
            foreach ($rows as $row) {
                $phone = WhatsAppPhone::normalize((string) $row->phone);

                if ($phone === null || isset($queued[$phone])) {
                    continue;
                }

                $allowed = $this->usage->lockAndCheck($tenantId);
                $queued[$phone] = $allowed;
                $id = (string) Str::uuid7();
                DB::table('whatsapp_messages')->insert([
                    'id' => $id, 'tenant_id' => $tenantId, 'membership_id' => (string) $row->id, 'phone' => $phone, 'kind' => $kind,
                    'template' => $template->name, 'parameters' => json_encode($template->parameters, JSON_THROW_ON_ERROR),
                    'status' => $allowed ? 'ANTRE' : 'BATAS', 'error' => $allowed ? null : 'Batas pesan WhatsApp bulan ini tercapai.',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($allowed) {
                    SendWhatsAppMessage::dispatch($id);
                }
            }
        });
    }
}
