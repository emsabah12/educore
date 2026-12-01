<?php

namespace Modules\Core\Domain\Attendance;

use DomainException;

/**
 * Pelanggaran aturan kartu presensi & kios (PRD-009). Pesannya aman ditampilkan ke pengguna dan menyebut
 * isian/aksi yang bermasalah ($field: uid, kind, name, code, form).
 */
final class AttendanceCardException extends DomainException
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
