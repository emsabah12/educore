<?php

namespace Modules\Inventory\Application\Authorization;

use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;

/**
 * Permission & role modul Inventory/Sarpras (PRD-013 §4). Disalin ke database oleh `php artisan educore:sync-access`.
 * PIC ruangan tidak memakai role: haknya dari data penugasan PIC aktif (OD-IV-09), dipakai mulai IV-2.
 *
 * `writeoff.approve` sudah didaftarkan agar role tidak berubah di IV-7.
 */
final class InventoryAccess
{
    /** Lihat lokasi, PIC, barang, stok, riwayat, laporan. */
    public const VIEW = 'inventory.items.view';

    /** Kelola lokasi & PIC ruangan, barang, penerimaan, mutasi, stok, peminjaman, opname. */
    public const MANAGE = 'inventory.items.manage';

    /** Kelola kategori barang (tingkat Yayasan, OD-IV-11). */
    public const CATEGORIES_MANAGE = 'inventory.categories.manage';

    /** Setujui/tolak penghapusan aset (IV-7, OD-IV-14). */
    public const WRITEOFF_APPROVE = 'inventory.writeoff.approve';

    /** Bagian Sarpras lembaga, dipasang pada penugasan lewat Kelola akses (OD-IV-10). */
    public const ROLE_ADMIN_SARPRAS = 'admin-sarpras';

    public static function register(AccessCatalog $catalog): void
    {
        $catalog
            ->permission(self::VIEW, 'Lihat sarpras & inventaris')
            ->permission(self::MANAGE, 'Kelola sarpras & inventaris')
            ->permission(self::CATEGORIES_MANAGE, 'Kelola kategori barang')
            ->permission(self::WRITEOFF_APPROVE, 'Setujui penghapusan aset');

        $catalog
            ->role(self::ROLE_ADMIN_SARPRAS, 'Admin Sarpras', [self::VIEW, self::MANAGE])
            ->grant(CoreAccess::ROLE_ADMIN_YAYASAN, [self::VIEW, self::MANAGE, self::CATEGORIES_MANAGE, self::WRITEOFF_APPROVE])
            ->grant(CoreAccess::ROLE_PIMPINAN, [self::VIEW, self::WRITEOFF_APPROVE])
            ->grant(CoreAccess::ROLE_KEPALA_LEMBAGA, [self::VIEW, self::WRITEOFF_APPROVE])
            ->offerAsAssignmentRole(self::ROLE_ADMIN_SARPRAS);
    }
}
