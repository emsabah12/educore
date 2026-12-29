<?php

namespace Modules\Laundry\Domain;

use DomainException;

/**
 * Pelanggaran aturan Laundry (PRD-014). Pesannya aman ditampilkan ke pengguna dan menyebut isian form yang
 * bermasalah ($field).
 */
final class LaundryException extends DomainException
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
