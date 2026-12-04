<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\SendWhatsAppMessage;
use Modules\Core\Application\Notification\WhatsAppConsents;
use Modules\Core\Application\Notification\WhatsAppPhone;
use Modules\Core\Application\Notification\WhatsAppWebGateway;

/**
 * Webhook WAHA (PRD-010 DM-17): status pesan WA Web (`message.ack`) dan pesan masuk BERHENTI/STOP (`message`).
 * Tanpa login & CSRF; keamanannya dari HMAC SHA512 (`X-Webhook-Hmac`). Event sah yang tidak dikenal dijawab 200.
 *
 * - ack SERVER → TERKIRIM, DEVICE → DITERIMA, READ/PLAYED → DIBACA; status tidak pernah mundur.
 * - ack ERROR pada pesan yang belum diterima → pesan dialihkan ke Kapso (OD-DA-40).
 * - Pengirim BERHENTI beralamat …@lid diterjemahkan ke nomor HP lewat API WAHA.
 */
final class WahaWebhookController
{
    private const RANK = ['ANTRE' => 0, 'TERKIRIM' => 1, 'DITERIMA' => 2, 'DIBACA' => 3];

    private const ACK = ['SERVER' => 'TERKIRIM', 'DEVICE' => 'DITERIMA', 'READ' => 'DIBACA', 'PLAYED' => 'DIBACA'];

    private const ACK_NUMBERS = [-1 => 'ERROR', 1 => 'SERVER', 2 => 'DEVICE', 3 => 'READ', 4 => 'PLAYED'];

    public function __invoke(Request $request, WhatsAppWebGateway $web, WhatsAppConsents $consents): Response
    {
        $raw = $request->getContent();

        if (! $web->verifyWebhook($raw, $request->header('X-Webhook-Hmac'))) {
            return response('Tanda tangan tidak sah.', 401);
        }

        $body = json_decode($raw, true);

        if (! is_array($body) || ! is_array($body['payload'] ?? null)) {
            return response('OK');
        }

        $payload = $body['payload'];

        $event = $body['event'] ?? null;

        if ($event === 'message.ack') {
            $this->ack($payload);
        } elseif ($event === 'message') {
            $this->incoming($payload, $web, $consents);
        }

        return response('OK');
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function ack(array $payload): void
    {
        $id = is_string($payload['id'] ?? null) ? $payload['id'] : null;
        $name = is_string($payload['ackName'] ?? null) ? strtoupper($payload['ackName']) : (self::ACK_NUMBERS[(int) ($payload['ack'] ?? 0)] ?? null);

        if ($id === null || $id === '' || $name === null) {
            return;
        }

        $row = $this->findMessage($id);

        if ($row === null) {
            return;
        }

        $current = $row['status'];

        if ($name === 'ERROR') {
            if ($current === 'TERKIRIM') {
                DB::table('whatsapp_messages')->where('id', $row['id'])->where('status', 'TERKIRIM')->update([
                    'status' => 'ANTRE', 'channel' => null, 'provider_message_id' => null, 'sent_at' => null,
                    'fallback_reason' => 'WA Web: WhatsApp melaporkan pesan gagal terkirim.', 'updated_at' => now(),
                ]);
                SendWhatsAppMessage::dispatch($row['id']);
            }

            return;
        }

        $status = self::ACK[$name] ?? null;

        if ($status === null || ! isset(self::RANK[$current]) || self::RANK[$current] >= self::RANK[$status]) {
            return;
        }

        $column = ['TERKIRIM' => 'sent_at', 'DITERIMA' => 'delivered_at', 'DIBACA' => 'read_at'][$status];
        DB::table('whatsapp_messages')->where('id', $row['id'])->update(['status' => $status, $column => now(), 'updated_at' => now()]);
    }

    /**
     * Kode pesan WA Web bisa ditulis dengan alamat berbeda (…@c.us vs …@lid); bagian terakhir sesudah "_" tetap sama.
     *
     * @return array{id: string, status: string}|null
     */
    private function findMessage(string $id): ?array
    {
        $query = fn () => DB::table('whatsapp_messages')->where('channel', 'WAWEB');
        $row = $query()->where('provider_message_id', $id)->first(['id', 'status']);
        $short = (string) last(explode('_', $id));

        if ($row === null && $short !== '' && $short !== $id && preg_match('/^[A-Za-z0-9]+$/', $short) === 1) {
            $row = $query()->where('created_at', '>=', now()->subDays(7))->where('provider_message_id', 'like', '%\_'.$short)->first(['id', 'status']);
        }

        return $row === null ? null : ['id' => (string) $row->id, 'status' => (string) $row->status];
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function incoming(array $payload, WhatsAppWebGateway $web, WhatsAppConsents $consents): void
    {
        if (($payload['fromMe'] ?? false) === true) {
            return;
        }

        $text = strtoupper(trim(is_string($payload['body'] ?? null) ? $payload['body'] : ''));

        if (! in_array($text, ['BERHENTI', 'STOP'], true)) {
            return;
        }

        $phone = $this->senderPhone($payload, $web);

        if ($phone !== null) {
            $consents->revokeByPhone($phone);
        }
    }

    /**
     * Nomor pengirim: alamat …@c.us / …@s.whatsapp.net langsung; …@lid diterjemahkan lewat WAHA. Pesan grup diabaikan.
     *
     * @param  array<mixed>  $payload
     */
    private function senderPhone(array $payload, WhatsAppWebGateway $web): ?string
    {
        $key = is_array($payload['_data'] ?? null) && is_array($payload['_data']['key'] ?? null) ? $payload['_data']['key'] : [];
        $candidates = array_filter([$payload['from'] ?? null, $key['remoteJidAlt'] ?? null, $key['senderPn'] ?? null], 'is_string');

        foreach ($candidates as $address) {
            if (str_ends_with($address, '@g.us')) {
                return null;
            }

            if (str_ends_with($address, '@c.us') || str_ends_with($address, '@s.whatsapp.net')) {
                return WhatsAppPhone::normalize(explode('@', $address)[0]);
            }
        }

        foreach ($candidates as $address) {
            if (str_ends_with($address, '@lid')) {
                return $web->phoneForLid($address);
            }
        }

        return null;
    }
}
