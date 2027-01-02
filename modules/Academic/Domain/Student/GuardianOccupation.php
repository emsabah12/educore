<?php

namespace Modules\Academic\Domain\Student;

/** Pekerjaan orang tua/wali; daftar F-PD Dapodik ditambah "Lainnya" (PRD-002 §29.2). */
enum GuardianOccupation: string
{
    case Unemployed = 'TIDAK_BEKERJA';
    case Fisher = 'NELAYAN';
    case Farmer = 'PETANI';
    case Breeder = 'PETERNAK';
    case CivilServant = 'PNS_TNI_POLRI';
    case PrivateEmployee = 'KARYAWAN_SWASTA';
    case SmallTrader = 'PEDAGANG_KECIL';
    case LargeTrader = 'PEDAGANG_BESAR';
    case SelfEmployed = 'WIRASWASTA';
    case Entrepreneur = 'WIRAUSAHA';
    case Laborer = 'BURUH';
    case Retired = 'PENSIUNAN';
    case Other = 'LAINNYA';

    public function label(): string
    {
        return match ($this) {
            self::Unemployed => 'Tidak bekerja',
            self::Fisher => 'Nelayan',
            self::Farmer => 'Petani',
            self::Breeder => 'Peternak',
            self::CivilServant => 'PNS/TNI/Polri',
            self::PrivateEmployee => 'Karyawan swasta',
            self::SmallTrader => 'Pedagang kecil',
            self::LargeTrader => 'Pedagang besar',
            self::SelfEmployed => 'Wiraswasta',
            self::Entrepreneur => 'Wirausaha',
            self::Laborer => 'Buruh',
            self::Retired => 'Pensiunan',
            self::Other => 'Lainnya',
        };
    }
}
