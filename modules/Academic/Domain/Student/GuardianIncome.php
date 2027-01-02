<?php

namespace Modules\Academic\Domain\Student;

/** Rentang penghasilan per bulan orang tua/wali; daftarnya sama dengan formulir F-PD Dapodik (PRD-002 §29.2). */
enum GuardianIncome: string
{
    case Below500k = 'DI_BAWAH_500_RIBU';
    case From500k = '500_999_RIBU';
    case From1m = '1_2_JUTA';
    case From2m = '2_5_JUTA';
    case From5m = '5_20_JUTA';
    case Above20m = 'DI_ATAS_20_JUTA';
    case None = 'TIDAK_BERPENGHASILAN';

    public function label(): string
    {
        return match ($this) {
            self::Below500k => 'Kurang dari Rp500.000',
            self::From500k => 'Rp500.000 – Rp999.999',
            self::From1m => 'Rp1.000.000 – Rp1.999.999',
            self::From2m => 'Rp2.000.000 – Rp4.999.999',
            self::From5m => 'Rp5.000.000 – Rp20.000.000',
            self::Above20m => 'Lebih dari Rp20.000.000',
            self::None => 'Tidak berpenghasilan',
        };
    }
}
