<?php

namespace Modules\Academic\Domain\Student;

/** Ukuran seragam (PRD-002 §29.1). */
enum UniformSize: string
{
    case XS = 'XS';
    case S = 'S';
    case M = 'M';
    case L = 'L';
    case XL = 'XL';
    case XXL = 'XXL';
    case XXXL = 'XXXL';

    public function label(): string
    {
        return $this->value;
    }
}
