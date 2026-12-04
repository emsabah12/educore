<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\WhatsAppConsents;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppPhone;

/**
 * Webhook Kapso (PRD-010 DM-16): status pesan keluar (sent/delivered/read/failed) dan pesan masuk BERHENTI/STOP
 * (cabut persetujuan). Tanpa login & CSRF; keamanannya dari tanda tangan HMAC. Selalu menjawab 200 untuk event sah
 * yang tidak dikenal agar Kapso tidak mengulang kiriman.
 */
final class KapsoWebhookController
{
    /** Urutan status: status lebih rendah tidak menimpa yang lebih tinggi (webhook bisa datang tidak berurutan). */
    private const RANK = ['ANTRE' => 0, 'TERKIRIM' => 1, 'DITERIMA' => 2, 'DIBACA' => 3];

    public function __invoke(Request $request, WhatsAppGateway $gateway, WhatsAppConsents $consents): Response
    {
        $raw = $request->getContent();

        if (! $gateway->verifyWebhook($raw, $request->header('X-Webhook-Signature'))) {
            return response('Tanda tangan tidak sah.', 401);
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            return response('OK');
        }

        // Kiriman bertumpuk (buffer pesan masuk): {"batch": true, "data": [...]}.
        $items = ($payload['batch'] ?? false) === true && is_array($payload['data'] ?? null) ? $payload['data'] : [$payload];
        $event = (string) $request->header('X-Webhook-Event');

        foreach ($items as $item) {
            if (is_array($item)) {
                $this->handle($event, $item, $consents);
            }
        }

        return response('OK');
    }

    /**
     * @param  array<mixed>  $item
     */
    private function handle(string $event, array $item, WhatsAppConsents $consents): void
    {
        $message = is_array($item['message'] ?? null) ? $item['message'] : [];
        $id = is_string($message['id'] ?? null) ? $message['id'] : null;

        if ($event === 'whatsapp.message.received') {
            $text = strtoupper(trim((string) ($message['text']['body'] ?? '')));
            $phone = WhatsAppPhone::normalize(is_string($message['from'] ?? null) ? $message['from'] : null);

            if ($phone !== null && in_array($text, ['BERHENTI', 'STOP'], true)) {
                $consents->revokeByPhone($phone);
            }

            return;
        }

        if ($id === null) {
            return;
        }

        $row = DB::table('whatsapp_messages')->where('provider_message_id', $id)->first(['id', 'status']);

        if ($row === null) {
            return;
        }

        $current = (string) $row->status;

        if ($event === 'whatsapp.message.failed') {
            if ($current !== 'DIBACA' && $current !== 'DITERIMA') {
                DB::table('whatsapp_messages')->where('id', $row->id)->update(['status' => 'GAGAL', 'error' => mb_substr($this->error($message), 0, 300), 'updated_at' => now()]);
            }

            return;
        }

        [$status, $column] = match ($event) {
            'whatsapp.message.sent' => ['TERKIRIM', 'sent_at'],
            'whatsapp.message.delivered' => ['DITERIMA', 'delivered_at'],
            'whatsapp.message.read' => ['DIBACA', 'read_at'],
            default => [null, null],
        };

        if ($status === null || $column === null || ! isset(self::RANK[$current]) || self::RANK[$current] >= self::RANK[$status]) {
            return;
        }

        DB::table('whatsapp_messages')->where('id', $row->id)->update(['status' => $status, $column => now(), 'updated_at' => now()]);
    }

    /**
     * @param  array<mixed>  $message
     */
    private function error(array $message): string
    {
        $statuses = $message['kapso']['statuses'] ?? [];

        if (is_array($statuses)) {
            foreach (array_reverse($statuses) as $status) {
                $error = is_array($status) && is_array($status['errors'][0] ?? null) ? $status['errors'][0] : null;

                if ($error !== null) {
                    return trim(($error['code'] ?? '').' '.($error['title'] ?? '').': '.($error['message'] ?? ''));
                }
            }
        }

        return 'Gagal terkirim.';
    }
}
