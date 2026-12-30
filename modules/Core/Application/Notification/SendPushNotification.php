<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kirim satu notifikasi ke satu perangkat (PRD-016 NT-1), sesudah transaksi pemicunya selesai. Satu job per perangkat,
 * supaya perangkat yang gagal bisa diulang tanpa mengirim ganda ke perangkat lain.
 *
 * Isi push hanya nama jenisnya, tanpa nama santri atau rincian: push bisa terbaca di layar terkunci (PRD-016 §4).
 */
final class SendPushNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly string $notificationId,
        public readonly string $subscriptionId,
    ) {
        $this->afterCommit();
    }

    public function handle(PushGateway $gateway, EmailNotificationKinds $kinds): void
    {
        // Diperiksa ulang saat mengirim: akun bisa sudah nonaktif, perangkat dilepas, atau notifikasinya sudah dibaca.
        $row = DB::table('user_notifications as n')
            ->join('memberships as m', 'm.id', '=', 'n.membership_id')
            ->join('users as u', 'u.person_id', '=', 'm.person_id')
            ->join('push_subscriptions as s', 's.user_id', '=', 'u.id')
            ->where('n.id', $this->notificationId)
            ->where('s.id', $this->subscriptionId)
            ->where('m.status', 'ACTIVE')
            ->where('u.status', 'ACTIVE')
            ->whereNull('n.read_at')
            ->first(['n.kind', 's.endpoint', 's.public_key', 's.auth_token']);

        if ($row === null) {
            return;
        }

        $result = $gateway->send((string) $row->endpoint, (string) $row->public_key, (string) $row->auth_token, [
            'title' => $kinds->label((string) $row->kind),
            'body' => 'Ketuk untuk melihat rinciannya.',
            'url' => "/notifikasi/{$this->notificationId}/buka",
            'tag' => $this->notificationId,
        ]);

        match ($result) {
            PushResult::Sent => DB::table('push_subscriptions')->where('id', $this->subscriptionId)->update(['last_sent_at' => now()]),
            PushResult::Gone => DB::table('push_subscriptions')->where('id', $this->subscriptionId)->delete(),
            PushResult::Failed => throw new RuntimeException('Push gagal dikirim; akan dicoba lagi.'),
        };
    }
}
