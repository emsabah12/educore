<?php

namespace Modules\Dormitory\Domain\Violation;

use DomainException;

/** Pelanggaran aturan catatan/katalog pelanggaran asrama (PRD-010 DM-11); pesan aman ditampilkan & menyebut isian. */
final class ViolationException extends DomainException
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
