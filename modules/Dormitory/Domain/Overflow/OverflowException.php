<?php

namespace Modules\Dormitory\Domain\Overflow;

use DomainException;

/** Pelanggaran aturan kelebihan muatan darurat (PRD-010 DM-13); pesan aman ditampilkan & menyebut isian ($field). */
final class OverflowException extends DomainException
{
    private function __construct(
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function make(string $field, string $message): self
    {
        return new self($field, $message);
    }
}
