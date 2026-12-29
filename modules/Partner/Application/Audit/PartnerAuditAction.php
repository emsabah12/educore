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

    public const SETTLEMENT_CREATED = 'partner.settlement_created';

    public const SETTLEMENT_APPROVED = 'partner.settlement_approved';

    public const SETTLEMENT_PAID = 'partner.settlement_paid';

    /** Realisasi pengeluarannya dibatalkan: kembali Disetujui. */
    public const SETTLEMENT_REOPENED = 'partner.settlement_reopened';

    public const SETTLEMENT_CANCELLED = 'partner.settlement_cancelled';

    public const COMPLAINT_CREATED = 'partner.complaint_created';

    public const COMPLAINT_FORWARDED = 'partner.complaint_forwarded';

    public const COMPLAINT_REJECTED = 'partner.complaint_rejected';

    public const COMPLAINT_ANSWERED = 'partner.complaint_answered';

    public const COMPLAINT_CLOSED = 'partner.complaint_closed';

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
            self::SETTLEMENT_CREATED => 'Settlement mitra dibuat',
            self::SETTLEMENT_APPROVED => 'Settlement mitra disetujui',
            self::SETTLEMENT_PAID => 'Settlement mitra dibayar',
            self::SETTLEMENT_REOPENED => 'Pembayaran settlement mitra dibatalkan',
            self::SETTLEMENT_CANCELLED => 'Settlement mitra dibatalkan',
            self::COMPLAINT_CREATED => 'Komplain mitra dicatat',
            self::COMPLAINT_FORWARDED => 'Komplain diteruskan ke mitra',
            self::COMPLAINT_REJECTED => 'Komplain mitra ditolak',
            self::COMPLAINT_ANSWERED => 'Komplain ditanggapi mitra',
            self::COMPLAINT_CLOSED => 'Komplain mitra ditutup',
        ];
    }
}
