<?php

namespace Modules\Laundry\Application\Authorization;

use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;

/**
 * Permission & role modul Laundry (PRD-014 §9). Disalin ke database oleh `php artisan educore:sync-access`. Mitra tidak
 * memakai role: haknya dari tautan mitra (PRD-015 §6).
 */
final class LaundryAccess
{
    /** Lihat peserta (nanti juga kartu dan laporan). */
    public const VIEW = 'laundry.participants.view';

    /** Tambah, ganti mitra, hentikan, impor peserta. */
    public const MANAGE = 'laundry.participants.manage';

    /** Atur tarif & fee laundry (LD-2). */
    public const FEES_MANAGE = 'laundry.fees.manage';

    /** Pegawai pesantren pengurus laundry, dipasang pada penugasan lewat Kelola akses. */
    public const ROLE_PENGURUS_LAUNDRY = 'pengurus-laundry';

    /** Role milik modul Finance; kuncinya ditulis di sini karena Laundry hanya boleh memakai kontrak publik Finance. */
    private const ROLE_BENDAHARA = 'bendahara';

    private const ROLE_ADMIN_KEUANGAN = 'admin-keuangan';

    public static function register(AccessCatalog $catalog): void
    {
        $catalog
            ->permission(self::VIEW, 'Lihat peserta laundry')
            ->permission(self::MANAGE, 'Kelola peserta laundry')
            ->permission(self::FEES_MANAGE, 'Atur tarif & fee laundry');

        $catalog
            ->role(self::ROLE_PENGURUS_LAUNDRY, 'Pengurus Laundry', [self::VIEW, self::MANAGE])
            ->grant(CoreAccess::ROLE_ADMIN_YAYASAN, [self::VIEW, self::MANAGE, self::FEES_MANAGE])
            ->grant(self::ROLE_ADMIN_KEUANGAN, [self::VIEW, self::MANAGE, self::FEES_MANAGE])
            ->grant(self::ROLE_BENDAHARA, [self::VIEW])
            ->grant(CoreAccess::ROLE_PIMPINAN, [self::VIEW])
            ->grant(CoreAccess::ROLE_KEPALA_LEMBAGA, [self::VIEW])
            ->offerAsAssignmentRole(self::ROLE_PENGURUS_LAUNDRY);
    }
}
