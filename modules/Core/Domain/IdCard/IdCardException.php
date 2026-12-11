<?php

namespace Modules\Core\Domain\IdCard;

use DomainException;

/**
 * Desain/cetak kartu identitas ditolak (PRD-012 KT-2). `field` = nama isian form untuk pesan galat.
 */
final class IdCardException extends DomainException
{
    public function __construct(
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }
}
