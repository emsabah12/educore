<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp lewat Kapso (mitra resmi Meta), API berformat WhatsApp Cloud API: POST {base}/{phone_number_id}/messages,
 * header X-API-Key. Webhook ditandatangani HMAC SHA256 (hex) atas isi mentah, header X-Webhook-Signature.
 */
final class KapsoWhatsAppGateway implements WhatsAppGateway
{
    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->phoneNumberId() !== '';
    }

    public function sendTemplate(string $phone, WhatsAppTemplate $template): string
    {
        $parameters = [];

        foreach ($template->parameters as $value) {
            $parameters[] = ['type' => 'text', 'text' => $value];
        }

        try {
            $response = Http::withHeaders(['X-API-Key' => $this->apiKey()])
                ->acceptJson()
                ->timeout(15)
                ->post(rtrim((string) config('services.kapso.base_url'), '/').'/'.$this->phoneNumberId().'/messages', [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phone,
                    'type' => 'template',
                    'template' => [
                        'name' => $template->name,
                        'language' => ['code' => (string) config('services.kapso.language', 'id')],
                        'components' => [['type' => 'body', 'parameters' => $parameters]],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new WhatsAppException('Tidak bisa menghubungi Kapso.', true);
        }

        $id = $response->json('messages.0.id');

        if ($response->successful() && is_string($id) && $id !== '') {
            return $id;
        }

        $error = $response->json('error.message') ?? $response->json('error') ?? 'HTTP '.$response->status();
        $retryable = $response->serverError() || in_array($response->status(), [409, 423, 429], true);

        throw new WhatsAppException(mb_substr('Kapso: '.(is_string($error) ? $error : 'HTTP '.$response->status()), 0, 300), $retryable);
    }

    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.kapso.webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    private function apiKey(): string
    {
        return (string) config('services.kapso.api_key');
    }

    private function phoneNumberId(): string
    {
        return (string) config('services.kapso.phone_number_id');
    }
}
