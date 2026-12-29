<?php

namespace Modules\Finance\Contracts;

use DomainException;

/**
 * Tarif atau tagihan jenis biaya khusus peserta ditolak. Pesannya aman ditampilkan; $field = isian yang bermasalah.
 */
final class FeeRejected extends DomainException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
