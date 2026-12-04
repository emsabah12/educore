<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * WA Web lewat WAHA self-host (PRD-010 DM-17). Semua permintaan memakai header X-Api-Key.
 * - Kirim: POST {base}/api/sendText {session, chatId: "628…@c.us", text}.
 * - Status sesi: GET {base}/api/sessions/{session}.
 * - LID → nomor: GET {base}/api/{session}/lids/{lid}.
 * - Webhook: HMAC SHA512 (hex) atas isi mentah dengan kunci WAHA_WEBHOOK_SECRET, header X-Webhook-Hmac.
 */
final class WahaWhatsAppWebGateway implements WhatsAppWebGateway
{
    private const STATUS_CACHE_KEY = 'whatsapp-web:session-status';

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '' && $this->session() !== '';
    }

    public function sessionStatus(bool $fresh = false): string
    {
        if (! $this->isConfigured()) {
            return self::SESSION_UNREACHABLE;
        }

        if ($fresh) {
            Cache::forget(self::STATUS_CACHE_KEY);
        }

        return (string) Cache::remember(self::STATUS_CACHE_KEY, 60, function (): string {
            try {
                $response = $this->client(5)->get($this->baseUrl().'/api/sessions/'.rawurlencode($this->session()));
            } catch (ConnectionException) {
                return self::SESSION_UNREACHABLE;
            }

            $status = $response->json('status');

            return $response->successful() && is_string($status) && $status !== '' ? strtoupper($status) : self::SESSION_UNREACHABLE;
        });
    }

    public function sendText(string $phone, string $text): string
    {
        if (! $this->isConfigured()) {
            throw new WhatsAppException('WA Web: WAHA_BASE_URL, WAHA_API_KEY, atau WAHA_SESSION belum diisi di .env.', false);
        }

        try {
            $response = $this->client(20)->post($this->baseUrl().'/api/sendText', [
                'session' => $this->session(),
                'chatId' => $phone.'@c.us',
                'text' => $text,
            ]);
        } catch (ConnectionException) {
            Cache::forget(self::STATUS_CACHE_KEY);

            throw new WhatsAppException('WA Web: server WAHA tidak bisa dihubungi.', true);
        }

        $id = self::messageId($response->json());

        if ($response->successful() && $id !== null) {
            return $id;
        }

        Cache::forget(self::STATUS_CACHE_KEY);
        $error = $response->json('message') ?? $response->json('error') ?? null;
        $error = is_string($error) && $error !== '' ? $error : 'HTTP '.$response->status();

        throw new WhatsAppException(mb_substr('WA Web: '.$error, 0, 300), $response->serverError());
    }

    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.waha.webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $rawBody, $secret), strtolower(trim($signature)));
    }

    public function phoneForLid(string $lid): ?string
    {
        if (! $this->isConfigured() || ! str_ends_with($lid, '@lid')) {
            return null;
        }

        try {
            $response = $this->client(5)->get($this->baseUrl().'/api/'.rawurlencode($this->session()).'/lids/'.rawurlencode($lid));
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        foreach (['pn', 'number', 'phone'] as $key) {
            $value = $response->json($key);

            if (is_string($value) && $value !== '') {
                return WhatsAppPhone::normalize(explode('@', $value)[0]);
            }
        }

        return null;
    }

    /**
     * Kode pesan dari jawaban sendText. Bentuknya beda per engine: WEBJS {id: {_serialized}}, engine lain {id: "…"}
     * atau {key: {id}}.
     */
    public static function messageId(mixed $json): ?string
    {
        if (! is_array($json)) {
            return null;
        }

        $candidates = [
            is_array($json['id'] ?? null) ? ($json['id']['_serialized'] ?? null) : ($json['id'] ?? null),
            is_array($json['key'] ?? null) ? ($json['key']['id'] ?? null) : null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return mb_substr($candidate, 0, 200);
            }
        }

        return null;
    }

    private function client(int $timeout): PendingRequest
    {
        return Http::withHeaders(['X-Api-Key' => $this->apiKey()])->acceptJson()->timeout($timeout);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.waha.base_url'), '/');
    }

    private function apiKey(): string
    {
        return (string) config('services.waha.api_key');
    }

    private function session(): string
    {
        return (string) config('services.waha.session');
    }
}
