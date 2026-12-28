<?php

namespace Modules\Partner\Domain;

use DomainException;

/**
 * Pelanggaran aturan Mitra (PRD-015). Pesannya aman ditampilkan ke pengguna dan menyebut isian form yang
 * bermasalah ($field).
 */
final class PartnerException extends DomainException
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
