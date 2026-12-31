<?php

namespace Modules\Partner\Application\Authorization;

use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;

/**
 * Permission petugas pesantren untuk modul Mitra (PRD-015 §9). Disalin ke database oleh
 * `php artisan educore:sync-access`. Mitra sendiri tidak memakai role: haknya dari tautan mitra (§6.1, MT-1b).
 */
final class PartnerAccess
{
    /** Lihat mitra yang punya usaha di lembaga dalam cakupan. */
    public const VIEW = 'partner.partners.view';

    /** Kelola data mitra & tempat usahanya (tingkat Yayasan, OD-MT-09). */
    public const MANAGE = 'partner.partners.manage';

    /** Buat & batalkan settlement di lembaganya (MT-2). */
    public const SETTLEMENTS_MANAGE = 'partner.settlements.manage';

    /** Periksa penarikan mitra per santri di lembaganya (§7.2 butir 2, MT-5). */
    public const WITHDRAWALS_CHECK = 'partner.withdrawals.check';

    /** Setujui atau tolak penarikan mitra saja, bukan pengeluaran lain (OD-MT-14, MT-5). */
    public const WITHDRAWALS_APPROVE = 'partner.withdrawals.approve';

    /** Catat komplain, juga atas nama santri (MT-3). */
    public const COMPLAINTS_CREATE = 'partner.complaints.create';

    /** Teruskan, tolak, dan tutup komplain (MT-3). */
    public const COMPLAINTS_MANAGE = 'partner.complaints.manage';

    /** Role milik modul Dormitory. */
    private const ROLE_PENGURUS_ASRAMA = 'pengurus-asrama';

    /** Role milik modul Finance; kuncinya ditulis di sini karena Partner hanya boleh memakai kontrak publik Finance. */
    private const ROLE_BENDAHARA = 'bendahara';

    private const ROLE_KASIR = 'kasir';

    private const ROLE_ADMIN_KEUANGAN = 'admin-keuangan';

    public static function register(AccessCatalog $catalog): void
    {
        $catalog
            ->permission(self::VIEW, 'Lihat mitra')
            ->permission(self::MANAGE, 'Kelola mitra & tempat usahanya')
            ->permission(self::SETTLEMENTS_MANAGE, 'Buat & batalkan penarikan mitra')
            ->permission(self::WITHDRAWALS_CHECK, 'Periksa penarikan mitra')
            ->permission(self::WITHDRAWALS_APPROVE, 'Setujui penarikan mitra')
            ->permission(self::COMPLAINTS_CREATE, 'Catat komplain mitra')
            ->permission(self::COMPLAINTS_MANAGE, 'Tangani komplain mitra')
            ->grant(CoreAccess::ROLE_ADMIN_YAYASAN, [self::VIEW, self::MANAGE, self::SETTLEMENTS_MANAGE, self::WITHDRAWALS_CHECK, self::WITHDRAWALS_APPROVE, self::COMPLAINTS_CREATE, self::COMPLAINTS_MANAGE])
            ->grant(self::ROLE_ADMIN_KEUANGAN, [self::VIEW, self::MANAGE, self::SETTLEMENTS_MANAGE, self::WITHDRAWALS_CHECK, self::WITHDRAWALS_APPROVE])
            ->grant(self::ROLE_BENDAHARA, [self::VIEW, self::SETTLEMENTS_MANAGE, self::WITHDRAWALS_APPROVE])
            ->grant(self::ROLE_KASIR, [self::WITHDRAWALS_CHECK])
            ->grant(CoreAccess::ROLE_PIMPINAN, [self::VIEW])
            ->grant(CoreAccess::ROLE_KEPALA_LEMBAGA, [self::VIEW, self::COMPLAINTS_CREATE, self::COMPLAINTS_MANAGE])
            ->grant(self::ROLE_PENGURUS_ASRAMA, [self::COMPLAINTS_CREATE]);
    }
}
