<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kotak notifikasi (ikon lonceng) dan push (PRD-016 NT-1). Tiap penerima berakun login aktif mendapat satu baris di
 * kotaknya, apa pun sakelarnya; push hanya ke perangkat yang menyalakannya dan bila jenis itu tidak dimatikan.
 */
final class UserNotifications
{
    public function __construct(private readonly PushGateway $push) {}

    /**
     * @param  list<string>  $membershipIds
     */
    public function record(string $tenantId, string $kind, array $membershipIds, EmailMessage $message, bool $bulk = false): void
    {
        $rows = DB::table('memberships as m')
            ->join('users as u', 'u.person_id', '=', 'm.person_id')
            ->where('m.tenant_id', $tenantId)
            ->whereIn('m.id', $membershipIds)
            ->where('m.status', 'ACTIVE')
            ->where('u.status', 'ACTIVE')
            ->orderBy('m.id')
            ->get(['m.id as membership_id', 'u.id as user_id']);

        if ($rows->isEmpty()) {
            return;
        }

        $insert = [];
        $byUser = [];

        foreach ($rows as $row) {
            $id = (string) Str::uuid7();
            $byUser[(string) $row->user_id] = $id;
            $insert[] = [
                'id' => $id, 'tenant_id' => $tenantId, 'membership_id' => (string) $row->membership_id, 'kind' => $kind,
                'title' => Str::limit($message->subject, 190), 'body' => implode("\n", $message->lines), 'path' => $message->path, 'created_at' => now(),
            ];
        }

        DB::table('user_notifications')->insert($insert);

        if ($this->push->publicKey() === null) {
            return;
        }

        $devices = DB::table('push_subscriptions as s')
            ->whereIn('s.user_id', array_keys($byUser))
            ->whereNotExists(fn ($query) => $query->from('email_notification_opt_outs as o')
                ->whereColumn('o.user_id', 's.user_id')->where('o.kind', $kind)->where('o.channel', SendEmailNotification::CHANNEL_PUSH))
            ->get(['s.id', 's.user_id']);

        foreach ($devices as $device) {
            SendPushNotification::dispatch($byUser[(string) $device->user_id], (string) $device->id)->onQueue($bulk ? SendEmailNotification::BULK_QUEUE : null);
        }
    }

    public function unreadCount(string $membershipId): int
    {
        return DB::table('user_notifications')->where('membership_id', $membershipId)->whereNull('read_at')->count();
    }
}
