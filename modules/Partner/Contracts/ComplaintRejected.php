<?php

namespace Modules\Partner\Contracts;

use DomainException;

/** Komplain ditolak. Pesannya siap tampil; $field = isian yang bermasalah. */
final class ComplaintRejected extends DomainException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
