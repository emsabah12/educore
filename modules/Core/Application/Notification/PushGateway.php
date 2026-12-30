<?php

namespace Modules\Core\Application\Notification;

/**
 * Pengirim Web Push (PRD-016 NT-1); di test diganti pengirim tiruan.
 */
interface PushGateway
{
    /** Kunci publik VAPID untuk browser, atau null bila push belum diatur di server. */
    public function publicKey(): ?string;

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $payload
     */
    public function send(string $endpoint, string $publicKey, string $authToken, array $payload): PushResult;
}
