<?php

namespace Modules\Core\Application\Audit;

/**
 * Daftar aksi yang dicatat di audit log (OD-15), dengan label Bahasa Indonesia untuk halaman log.
 *
 * Modul lain mencatat aksi sendiri dengan awalan modulnya, mis. `hr.catalog_created`, dan
 * mendaftarkan labelnya lewat registerLabels() di ServiceProvider modul tersebut (Core tidak
 * boleh mengenal modul bisnis). Label yang tidak terdaftar ditampilkan apa adanya.
 */
final class AuditAction
{
    public const LOGIN = 'auth.login';

    public const LOGIN_FAILED = 'auth.login_failed';

    public const LOGOUT = 'auth.logout';

    public const PASSWORD_CHANGED = 'account.password_changed';

    public const EMAIL_CHANGED = 'account.email_changed';

    public const TWO_FACTOR_ENABLED = 'account.two_factor_enabled';

    public const TWO_FACTOR_DISABLED = 'account.two_factor_disabled';

    public const ACCOUNT_CREATED = 'account.created';

    public const SUPERADMIN_GRANTED = 'account.superadmin_granted';

    /** Admin membuat kata sandi sementara baru untuk akun orang lain (PRD-000 §4.7 F5a). */
    public const PASSWORD_RESET = 'account.password_reset';

    public const ACCOUNT_DEACTIVATED = 'account.deactivated';

    public const ACCOUNT_ACTIVATED = 'account.activated';

    public const ORGANIZATION_CREATED = 'organization.created';

    public const ORGANIZATION_RENAMED = 'organization.renamed';

    public const ORGANIZATION_MOVED = 'organization.moved';

    public const ORGANIZATION_DEACTIVATED = 'organization.deactivated';

    public const ORGANIZATION_ACTIVATED = 'organization.activated';

    public const ORGANIZATION_DETAILS_UPDATED = 'organization.details_updated';

    public const MEMBERSHIP_GRANTED = 'access.membership_granted';

    public const ASSIGNMENT_CREATED = 'access.assignment_created';

    public const ASSIGNMENT_REVOKED = 'access.assignment_revoked';

    public const ROLE_GRANTED = 'access.role_granted';

    public const ROLE_REVOKED = 'access.role_revoked';

    public const CATALOG_SYNCED = 'access.catalog_synced';

    public const SETTING_CHANGED = 'setting.changed';

    public const AUDIT_PRUNED = 'audit.pruned';

    /** Satu yayasan dihapus permanen lewat `educore:purge-tenant` (kode, nama, jumlah baris/orang/akun/file). */
    public const TENANT_PURGED = 'tenant.purged';

    /** Yayasan kosong dibuat lewat `educore:create-tenant` (kode, nama). */
    public const TENANT_CREATED = 'tenant.created';

    /** PRD-009 — kartu presensi (e-KTP / kartu lain) didaftarkan / dicabut: jenis & 4 karakter terakhir, tanpa nomor chip. */
    public const CARD_REGISTERED = 'attendance_card.registered';

    public const CARD_REVOKED = 'attendance_card.revoked';

    /** PRD-012 KT-1 — foto orang diunggah/diganti atau dihapus (subjek keanggotaan; tanpa isi berkas). */
    public const PERSON_PHOTO_UPDATED = 'person.photo_updated';

    public const PERSON_PHOTO_REMOVED = 'person.photo_removed';

    /** PRD-012 KT-2 — desain kartu disimpan, kartu dicetak (jumlah per lembaga), kode kartu diganti (kartu hilang). */
    public const ID_CARD_DESIGN_SAVED = 'id_card.design_saved';

    public const ID_CARD_PRINTED = 'id_card.printed';

    public const ID_CARD_REPLACED = 'id_card.replaced';

    /** PRD-009 — perangkat kios tap kartu: didaftarkan, kode aktivasi dibuat ulang, diaktifkan, dicabut. */
    public const KIOSK_CREATED = 'kiosk.created';

    public const KIOSK_CODE_ISSUED = 'kiosk.code_issued';

    public const KIOSK_ACTIVATED = 'kiosk.activated';

    public const KIOSK_REVOKED = 'kiosk.revoked';

    /** PRD-010 DM-16 — persetujuan menerima notifikasi WhatsApp. */
    public const WHATSAPP_CONSENT_GRANTED = 'whatsapp.consent_granted';

    public const WHATSAPP_CONSENT_REVOKED = 'whatsapp.consent_revoked';

    /** PRD-010 DM-16b — batas pesan bulanan & kirim ulang. */
    public const WHATSAPP_LIMIT_CHANGED = 'whatsapp.limit_changed';

    public const WHATSAPP_RESENT = 'whatsapp.resent';

    public const WHATSAPP_DAILY_LIMIT_CHANGED = 'whatsapp.daily_limit_changed';

    public const SUBJECT_MEMBERSHIP = 'membership';

    public const SUBJECT_KIOSK = 'attendance_kiosk';

    /** Aksi tingkat platform yang tidak pernah tampil di log sebuah yayasan (tidak ditawarkan di filter). */
    public const PLATFORM_ONLY = [self::CATALOG_SYNCED, self::AUDIT_PRUNED, self::TENANT_PURGED, self::TENANT_CREATED];

    /** @var array<string, string> label aksi dari modul lain */
    private static array $moduleLabels = [];

    /**
     * Dipanggil modul saat boot, mis. AuditAction::registerLabels(HrAuditAction::labels()).
     *
     * @param  array<string, string>  $labels  aksi => label
     */
    public static function registerLabels(array $labels): void
    {
        self::$moduleLabels = array_merge(self::$moduleLabels, $labels);
    }

    /**
     * @return array<string, string> aksi => label
     */
    public static function labels(): array
    {
        return [
            self::LOGIN => 'Masuk',
            self::LOGIN_FAILED => 'Gagal masuk',
            self::LOGOUT => 'Keluar',
            self::PASSWORD_CHANGED => 'Kata sandi diubah',
            self::EMAIL_CHANGED => 'Email diubah',
            self::TWO_FACTOR_ENABLED => 'Verifikasi dua langkah diaktifkan',
            self::TWO_FACTOR_DISABLED => 'Verifikasi dua langkah dimatikan',
            self::ACCOUNT_CREATED => 'Akun dibuat',
            self::SUPERADMIN_GRANTED => 'Akun dijadikan Superadmin',
            self::PASSWORD_RESET => 'Kata sandi diatur ulang admin',
            self::ACCOUNT_DEACTIVATED => 'Akun login dinonaktifkan',
            self::ACCOUNT_ACTIVATED => 'Akun login diaktifkan',
            self::ORGANIZATION_CREATED => 'Lembaga ditambahkan',
            self::ORGANIZATION_RENAMED => 'Nama lembaga diubah',
            self::ORGANIZATION_MOVED => 'Lembaga dipindahkan',
            self::ORGANIZATION_DEACTIVATED => 'Lembaga dinonaktifkan',
            self::ORGANIZATION_ACTIVATED => 'Lembaga diaktifkan kembali',
            self::ORGANIZATION_DETAILS_UPDATED => 'Data resmi lembaga diubah',
            self::MEMBERSHIP_GRANTED => 'Anggota didaftarkan',
            self::ASSIGNMENT_CREATED => 'Penugasan dibuat',
            self::ASSIGNMENT_REVOKED => 'Penugasan dicabut',
            self::ROLE_GRANTED => 'Role dipasang',
            self::ROLE_REVOKED => 'Role dicabut',
            self::CATALOG_SYNCED => 'Katalog akses disinkronkan',
            self::SETTING_CHANGED => 'Aturan diubah',
            self::AUDIT_PRUNED => 'Log audit lama dihapus',
            self::TENANT_PURGED => 'Yayasan dihapus permanen',
            self::TENANT_CREATED => 'Yayasan dibuat',
            self::CARD_REGISTERED => 'Kartu presensi didaftarkan',
            self::CARD_REVOKED => 'Kartu presensi dicabut',
            self::PERSON_PHOTO_UPDATED => 'Foto diunggah',
            self::PERSON_PHOTO_REMOVED => 'Foto dihapus',
            self::ID_CARD_DESIGN_SAVED => 'Desain kartu identitas disimpan',
            self::ID_CARD_PRINTED => 'Kartu identitas dicetak',
            self::ID_CARD_REPLACED => 'Kartu identitas diganti (kode lama tidak berlaku)',
            self::WHATSAPP_CONSENT_GRANTED => 'Persetujuan notifikasi WhatsApp dicatat',
            self::WHATSAPP_CONSENT_REVOKED => 'Persetujuan notifikasi WhatsApp dicabut',
            self::WHATSAPP_LIMIT_CHANGED => 'Batas pesan WhatsApp bulanan diubah',
            self::WHATSAPP_RESENT => 'Pesan WhatsApp dikirim ulang',
            self::WHATSAPP_DAILY_LIMIT_CHANGED => 'Batas harian WA Web diubah',
            self::KIOSK_CREATED => 'Perangkat kios presensi didaftarkan',
            self::KIOSK_CODE_ISSUED => 'Kode aktivasi kios presensi dibuat ulang',
            self::KIOSK_ACTIVATED => 'Perangkat kios presensi diaktifkan',
            self::KIOSK_REVOKED => 'Perangkat kios presensi dicabut',
        ] + self::$moduleLabels;
    }

    public static function label(string $action): string
    {
        return self::labels()[$action] ?? $action;
    }
}
