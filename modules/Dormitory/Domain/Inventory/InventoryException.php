<?php

namespace Modules\Dormitory\Domain\Inventory;

use DomainException;

/** Pelanggaran aturan inventaris kamar (PRD-010 DM-12); pesan aman ditampilkan & menyebut isian ($field). */
final class InventoryException extends DomainException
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
