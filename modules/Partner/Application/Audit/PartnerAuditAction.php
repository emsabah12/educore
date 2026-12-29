<?php

namespace Modules\Partner\Application\Audit;

/**
 * Aksi modul Mitra yang dicatat di audit log (PRD-015 §9). Nomor rekening, nomor HP, dan catatan tidak pernah
 * dicatat; perubahan cukup menyebut nama isiannya.
 */
final class PartnerAuditAction
{
    public const PARTNER_CREATED = 'partner.partner_created';

    public const PARTNER_UPDATED = 'partner.partner_updated';

    public const PARTNER_DEACTIVATED = 'partner.partner_deactivated';

    public const PARTNER_REACTIVATED = 'partner.partner_reactivated';

    public const UNIT_ADDED = 'partner.unit_added';

    public const UNIT_DEACTIVATED = 'partner.unit_deactivated';

    public const UNIT_REACTIVATED = 'partner.unit_reactivated';

    public const MEMBER_ADDED = 'partner.member_added';

    public const MEMBER_ENDED = 'partner.member_ended';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PARTNER_CREATED => 'Mitra ditambahkan',
            self::PARTNER_UPDATED => 'Data mitra diubah',
            self::PARTNER_DEACTIVATED => 'Mitra dinonaktifkan',
            self::PARTNER_REACTIVATED => 'Mitra diaktifkan kembali',
            self::UNIT_ADDED => 'Tempat usaha mitra ditambahkan',
            self::UNIT_DEACTIVATED => 'Tempat usaha mitra dinonaktifkan',
            self::UNIT_REACTIVATED => 'Tempat usaha mitra diaktifkan kembali',
            self::MEMBER_ADDED => 'Orang mitra ditambahkan',
            self::MEMBER_ENDED => 'Orang mitra diakhiri',
        ];
    }
}
