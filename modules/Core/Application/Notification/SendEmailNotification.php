<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Kirim notifikasi email ke sekumpulan keanggotaan (PRD-010 DM-15).
 *
 * - Hanya akun login aktif dengan email; akun tanpa email dilewati diam-diam (banyak orang tua memakai nomor HP).
 * - Pengguna yang mematikan jenis ini (email_notification_opt_outs) dilewati.
 * - Satu email per orang (alamat ganda digabung); pelaku aksi bisa dikecualikan.
 * - Masuk antrean dan baru dikirim sesudah transaksi selesai (EmailNotice::afterCommit). Antrean diproses scheduler.
 */
final class SendEmailNotification
{
    public function __construct(private readonly EmailNotificationKinds $kinds) {}

    /**
     * @param  list<string>  $membershipIds
     * @return int jumlah email yang diantrekan
     */
    public function send(string $tenantId, string $kind, array $membershipIds, EmailMessage $message, ?string $exceptMembershipId = null): int
    {
        if (! $this->kinds->has($kind)) {
            throw new InvalidArgumentException("Jenis notifikasi email {$kind} belum terdaftar.");
        }

        $membershipIds = array_values(array_unique(array_diff($membershipIds, [$exceptMembershipId])));

        if ($membershipIds === []) {
            return 0;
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
                ->whereColumn('o.user_id', 'u.id')->where('o.kind', $kind))
            ->orderBy('u.email')
            ->get(['u.email', 'p.name']);

        $sent = [];

        foreach ($rows as $row) {
            $email = (string) $row->email;

            if (isset($sent[$email])) {
                continue;
            }

            $sent[$email] = true;
            Notification::route('mail', [$email => (string) $row->name])->notify(new EmailNotice((string) $row->name, $message));
        }

        return count($sent);
    }
}
