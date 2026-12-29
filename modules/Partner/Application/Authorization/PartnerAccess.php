<?php

namespace Modules\Partner\Application\Authorization;

use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;

/**
 * Permission petugas pesantren untuk modul Mitra (PRD-015 §9). Disalin ke database oleh
 * `php artisan educore:sync-access`. Mitra sendiri tidak memakai role: haknya dari tautan mitra (§6.1, MT-1b).
 * Izin komplain (MT-3) ditambahkan saat tahapnya dibangun.
 */
final class PartnerAccess
{
    /** Lihat mitra yang punya usaha di lembaga dalam cakupan. */
    public const VIEW = 'partner.partners.view';

    /** Kelola data mitra & tempat usahanya (tingkat Yayasan, OD-MT-09). */
    public const MANAGE = 'partner.partners.manage';

    /** Buat & batalkan settlement di lembaganya (MT-2). */
    public const SETTLEMENTS_MANAGE = 'partner.settlements.manage';

    /** Role milik modul Finance; kuncinya ditulis di sini karena Partner hanya boleh memakai kontrak publik Finance. */
    private const ROLE_BENDAHARA = 'bendahara';

    private const ROLE_ADMIN_KEUANGAN = 'admin-keuangan';

    public static function register(AccessCatalog $catalog): void
    {
        $catalog
            ->permission(self::VIEW, 'Lihat mitra')
            ->permission(self::MANAGE, 'Kelola mitra & tempat usahanya')
            ->permission(self::SETTLEMENTS_MANAGE, 'Buat & batalkan settlement mitra')
            ->grant(CoreAccess::ROLE_ADMIN_YAYASAN, [self::VIEW, self::MANAGE, self::SETTLEMENTS_MANAGE])
            ->grant(self::ROLE_ADMIN_KEUANGAN, [self::VIEW, self::MANAGE, self::SETTLEMENTS_MANAGE])
            ->grant(self::ROLE_BENDAHARA, [self::VIEW, self::SETTLEMENTS_MANAGE])
            ->grant(CoreAccess::ROLE_PIMPINAN, [self::VIEW])
            ->grant(CoreAccess::ROLE_KEPALA_LEMBAGA, [self::VIEW]);
    }
}
