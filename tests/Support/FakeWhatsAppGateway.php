<?php

namespace Tests\Support;

use Modules\Core\Application\Notification\WhatsAppException;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppTemplate;

/**
 * WhatsApp tiruan untuk test (PRD-010 DM-16): tanpa panggilan ke internet. Tanda tangan webhook memakai rumus asli
 * Kapso (HMAC SHA256 hex atas isi mentah) dengan SECRET tiruan.
 */
final class FakeWhatsAppGateway implements WhatsAppGateway
{
    public const SECRET = 'rahasia-webhook-tiruan';

    public bool $configured = true;

    public ?WhatsAppException $failNext = null;

    /** @var list<array{phone: string, template: string, parameters: list<string>, id: string}> */
    public array $sent = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function sendTemplate(string $phone, WhatsAppTemplate $template): string
    {
        if ($this->failNext !== null) {
            $failure = $this->failNext;
            $this->failNext = null;

            throw $failure;
        }

        $id = 'wamid.tiruan'.(count($this->sent) + 1);
        $this->sent[] = ['phone' => $phone, 'template' => $template->name, 'parameters' => $template->parameters, 'id' => $id];

        return $id;
    }

    /** @var array<string, string> status template di "Meta" tiruan */
    public array $templates = [];

    public function templateStatuses(array $names): array
    {
        return array_intersect_key($this->templates, array_flip($names));
    }

    public function createTemplate(string $name, string $text, array $example): string
    {
        $this->templates[$name] = 'PENDING';

        return 'PENDING';
    }

    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        return $signature !== null && hash_equals(self::sign($rawBody), $signature);
    }

    public static function sign(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, self::SECRET);
    }
}
