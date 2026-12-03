<?php

namespace Modules\Dormitory\Domain\Visit;

use DomainException;

/** Pelanggaran aturan kunjungan wali santri (PRD-010 DM-10); pesan aman ditampilkan & menyebut isian ($field). */
final class VisitException extends DomainException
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
