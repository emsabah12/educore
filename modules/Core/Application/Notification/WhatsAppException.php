<?php

namespace Modules\Core\Application\Notification;

use RuntimeException;

/**
 * Penyedia WhatsApp menolak/gagal. `retryable` = boleh dicoba ulang (jaringan, 5xx, antrean penyedia penuh).
 */
final class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
