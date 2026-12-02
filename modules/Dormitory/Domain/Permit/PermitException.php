<?php

namespace Modules\Dormitory\Domain\Permit;

use DomainException;

/** Pelanggaran aturan izin santri (PRD-010 DM-9); pesan aman ditampilkan & menyebut isian ($field). */
final class PermitException extends DomainException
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
