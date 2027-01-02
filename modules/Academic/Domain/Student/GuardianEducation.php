<?php

namespace Modules\Academic\Domain\Student;

/** Pendidikan terakhir orang tua/wali; daftarnya sama dengan formulir F-PD Dapodik (PRD-002 §29.2). */
enum GuardianEducation: string
{
    case None = 'TIDAK_SEKOLAH';
    case PrimaryDropout = 'PUTUS_SD';
    case Primary = 'SD';
    case JuniorHigh = 'SMP';
    case SeniorHigh = 'SMA';
    case Diploma1 = 'D1';
    case Diploma2 = 'D2';
    case Diploma3 = 'D3';
    case Bachelor = 'S1';
    case Master = 'S2';
    case Doctorate = 'S3';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Tidak sekolah',
            self::PrimaryDropout => 'Putus SD',
            self::Primary => 'SD sederajat',
            self::JuniorHigh => 'SMP sederajat',
            self::SeniorHigh => 'SMA sederajat',
            self::Diploma1 => 'D1',
            self::Diploma2 => 'D2',
            self::Diploma3 => 'D3',
            self::Bachelor => 'D4/S1',
            self::Master => 'S2',
            self::Doctorate => 'S3',
        };
    }
}
