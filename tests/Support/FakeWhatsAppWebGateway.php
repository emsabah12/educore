<?php

namespace Tests\Support;

use Modules\Core\Application\Notification\WhatsAppException;
use Modules\Core\Application\Notification\WhatsAppWebGateway;

/**
 * WA Web (WAHA) tiruan untuk test (PRD-010 DM-17): tanpa panggilan ke internet. Tanda tangan webhook memakai rumus
 * asli WAHA (HMAC SHA512 hex atas isi mentah) dengan SECRET tiruan.
 */
final class FakeWhatsAppWebGateway implements WhatsAppWebGateway
{
    public const SECRET = 'rahasia-waha-tiruan';

    public bool $configured = true;

    public string $session = self::SESSION_WORKING;

    /** Galat untuk setiap kiriman berikutnya (null = berhasil). */
    public ?WhatsAppException $failWith = null;

    /** @var array<string, string> LID → nomor */
    public array $lids = [];

    /** @var list<array{phone: string, text: string, id: string}> */
    public array $sent = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function sessionStatus(bool $fresh = false): string
    {
        return $this->session;
    }

    public function sendText(string $phone, string $text): string
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        $id = 'true_'.$phone.'@c.us_3EB0TIRUAN'.(count($this->sent) + 1);
        $this->sent[] = ['phone' => $phone, 'text' => $text, 'id' => $id];

        return $id;
    }

    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        return $signature !== null && hash_equals(self::sign($rawBody), $signature);
    }

    public function phoneForLid(string $lid): ?string
    {
        return $this->lids[$lid] ?? null;
    }

    public static function sign(string $rawBody): string
    {
        return hash_hmac('sha512', $rawBody, self::SECRET);
    }
}
