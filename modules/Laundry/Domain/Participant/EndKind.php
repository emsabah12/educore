<?php

namespace Modules\Laundry\Domain\Participant;

/**
 * Sebab kepesertaan berakhir (PRD-014 §5).
 */
enum EndKind: string
{
    case Stopped = 'BERHENTI';
    case Cancelled = 'DIBATALKAN';
    case PartnerChanged = 'GANTI_MITRA';
    case EnrollmentClosed = 'PENDAFTARAN_DITUTUP';

    public function label(): string
    {
        return match ($this) {
            self::Stopped => 'Berhenti',
            self::Cancelled => 'Dibatalkan',
            self::PartnerChanged => 'Ganti mitra',
            self::EnrollmentClosed => 'Pendaftaran santri ditutup',
        };
    }
}
