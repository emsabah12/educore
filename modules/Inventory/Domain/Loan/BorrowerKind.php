<?php

namespace Modules\Inventory\Domain\Loan;

/**
 * Jenis peminjam (OD-IV-12): pegawai aktif atau siswa/santri aktif (wajib punya pegawai penanggung jawab).
 */
enum BorrowerKind: string
{
    case Employee = 'PEGAWAI';
    case Student = 'SISWA';

    public function label(): string
    {
        return match ($this) {
            self::Employee => 'Pegawai',
            self::Student => 'Siswa/santri',
        };
    }
}
