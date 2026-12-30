<?php

namespace Tests\Support;

use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\PushResult;

/** Pengirim push tiruan: mencatat kiriman, hasilnya bisa diatur (PRD-016 NT-1). */
final class FakePushGateway implements PushGateway
{
    /** @var list<array{endpoint: string, payload: array<string, string>}> */
    public array $sent = [];

    public PushResult $result = PushResult::Sent;

    public ?string $key = 'kunci-publik';

    public function publicKey(): ?string
    {
        return $this->key;
    }

    public function send(string $endpoint, string $publicKey, string $authToken, array $payload): PushResult
    {
        $this->sent[] = ['endpoint' => $endpoint, 'payload' => $payload];

        return $this->result;
    }
}
