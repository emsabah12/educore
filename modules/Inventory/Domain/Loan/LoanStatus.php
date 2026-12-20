<?php

namespace Modules\Inventory\Domain\Loan;

/**
 * Status peminjaman aset (PRD-013 §9.1): Diajukan (PIC, IV-5b) → Dipinjam → Selesai; atau Ditolak / Dibatalkan.
 */
enum LoanStatus: string
{
    case Requested = 'DIAJUKAN';
    case OnLoan = 'DIPINJAM';
    case Finished = 'SELESAI';
    case Rejected = 'DITOLAK';
    case Cancelled = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Diajukan',
            self::OnLoan => 'Dipinjam',
            self::Finished => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
