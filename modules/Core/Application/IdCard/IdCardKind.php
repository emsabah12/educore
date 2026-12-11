<?php

namespace Modules\Core\Application\IdCard;

/**
 * Jenis kartu identitas (PRD-012 KT-2). Modul pemilik data mendaftarkan pemegangnya di IdCardHolders.
 */
final class IdCardKind
{
    public const STUDENT = 'SISWA';

    public const EMPLOYEE = 'PEGAWAI';

    public const ALL = [self::STUDENT, self::EMPLOYEE];

    public static function isValid(string $kind): bool
    {
        return in_array($kind, self::ALL, true);
    }
}
