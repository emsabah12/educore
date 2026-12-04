<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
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
        if (! $this->isConfigured()) {
            throw new WhatsAppException('KAPSO_API_KEY atau KAPSO_PHONE_NUMBER_ID belum diisi di .env (lalu jalankan php artisan config:clear).', false);
        }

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

    public function templateStatuses(array $names): array
    {
        $result = [];

        foreach ($names as $name) {
            $response = $this->management()->get($this->templatesUrl(), ['name' => $name, 'limit' => 50]);
            $this->failUnless($response);

            foreach ((array) $response->json('data', []) as $row) {
                if (is_array($row) && ($row['name'] ?? null) === $name && ($row['language'] ?? null) === $this->language()) {
                    $result[$name] = (string) ($row['status'] ?? '?');
                }
            }
        }

        return $result;
    }

    public function createTemplate(string $name, string $text, array $example): string
    {
        $response = $this->management()->post($this->templatesUrl(), [
            'name' => $name,
            'language' => $this->language(),
            'category' => 'UTILITY',
            'components' => [['type' => 'BODY', 'text' => $text, 'example' => ['body_text' => [$example]]]],
        ]);
        $this->failUnless($response);

        return (string) ($response->json('status') ?? 'PENDING');
    }

    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.kapso.webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    private function management(): PendingRequest
    {
        if ($this->apiKey() === '' || (string) config('services.kapso.business_account_id') === '') {
            throw new WhatsAppException('KAPSO_API_KEY atau KAPSO_BUSINESS_ACCOUNT_ID belum diisi di .env (lalu jalankan php artisan config:clear).', false);
        }

        return Http::withHeaders(['X-API-Key' => $this->apiKey()])->acceptJson()->timeout(30);
    }

    private function templatesUrl(): string
    {
        return rtrim((string) config('services.kapso.base_url'), '/').'/'.config('services.kapso.business_account_id').'/message_templates';
    }

    private function language(): string
    {
        return (string) config('services.kapso.language', 'id');
    }

    private function failUnless(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $error = $response->json('error.error_user_msg') ?? $response->json('error.message') ?? 'HTTP '.$response->status();

        throw new WhatsAppException(mb_substr('Kapso: '.(is_string($error) ? $error : 'HTTP '.$response->status()), 0, 300), $response->serverError());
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
