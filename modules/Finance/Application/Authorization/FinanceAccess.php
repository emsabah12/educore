<?php

namespace Modules\Finance\Application\Authorization;

use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;

/**
 * Permission & role modul Finance (PRD-003 §5, PRD-004 §5, PRD-005 §5, PRD-007 §8). Disalin ke database oleh `php artisan educore:sync-access`
 * bersama katalog Core, HR, dan Academic (OD-11).
 */
final class FinanceAccess
{
    /** Lihat tagihan, pembayaran, tunggakan, rekap (sesuai cakupan lembaga). */
    public const BILLING_VIEW = 'finance.billing.view';

    /**
     * Lihat Tagihan & Tunggakan santri yang lingkupnya (sekolah atau asrama saat tagihan terbit, PRD-003 §25.4) ada di
     * cakupan pengguna, di lembaga penagih mana pun (FN-10c, §25.5). Tanpa Kasir, kuitansi, rekap, kas, pembukuan.
     */
    public const STUDENT_BILLING_VIEW = 'finance.student_billing.view';

    /** Role modul Asrama yang mendapat STUDENT_BILLING_VIEW (OD-FN-26); kunci role ditulis di sini agar Finance tidak bergantung pada Dormitory. */
    public const DORMITORY_ROLES = ['kepala-asrama', 'pengurus-asrama'];

    /** Catat & batalkan pembayaran, cetak kuitansi. */
    public const PAYMENTS_MANAGE = 'finance.payments.manage';

    /** Buat & batalkan tagihan, atur potongan siswa. */
    public const INVOICES_MANAGE = 'finance.invoices.manage';

    /** Jenis biaya & tarif — tingkat Yayasan. */
    public const SETTINGS_MANAGE = 'finance.settings.manage';

    /** Lihat kas (buku kas, saldo rekening) — kas lembaga sesuai cakupan; kas Yayasan bila tingkat Yayasan (PRD-004 §5). */
    public const CASH_VIEW = 'finance.cash.view';

    /** Kelola kas: rekening & saldo awal, catat pemasukan, batalkan transaksi (PRD-004 §5). */
    public const CASH_MANAGE = 'finance.cash.manage';

    /** Setujui / tolak pengajuan pengeluaran kas (PRD-004 §4–§5, KS-3); tidak berlaku untuk pengajuan sendiri. */
    public const EXPENSES_APPROVE = 'finance.expenses.approve';

    /** Lihat saldo & riwayat tabungan siswa (PRD-005 §5), sesuai cakupan lembaga. */
    public const SAVINGS_VIEW = 'finance.savings.view';

    /** Catat setoran/penarikan tabungan, batalkan, cetak slip (PRD-005 §5). */
    public const SAVINGS_MANAGE = 'finance.savings.manage';

    /** Buka & tutup sesi kasir sendiri, bayar tunai pengajuan yang sudah disetujui (PRD-017 §8). */
    public const CASHIER_OPERATE = 'finance.cashier.operate';

    /** Lihat sesi semua kasir di lembaganya (PRD-017 §8); pemeriksaannya menyusul di TK-2. */
    public const CASHIER_VERIFY = 'finance.cashier.verify';

    /** Lihat pembukuan: jurnal, buku besar, laporan keuangan (PRD-007 §8), sesuai cakupan lembaga. */
    public const LEDGER_VIEW = 'finance.ledger.view';

    /** Kelola pembukuan: COA, pemetaan, pengaturan, susun ulang jurnal, jurnal manual (PRD-007 §8) — tingkat Yayasan. */
    public const LEDGER_MANAGE = 'finance.ledger.manage';

    /** Bendahara lembaga (OD-FN-02): dipasang pada penugasan di lembaga lewat Kelola akses. */
    public const ROLE_BENDAHARA = 'bendahara';

    /** Kasir lembaga (PRD-017 OD-TK-01): menerima dan mengeluarkan uang tunai, terpisah dari bendahara. */
    public const ROLE_KASIR = 'kasir';

    /** Biro Keuangan tingkat Yayasan (OD-FN-05): terpisah dari Admin SDM agar tidak melihat gaji pegawai. */
    public const ROLE_ADMIN_KEUANGAN = 'admin-keuangan';

    public static function register(AccessCatalog $catalog): void
    {
        $all = [self::BILLING_VIEW, self::STUDENT_BILLING_VIEW, self::PAYMENTS_MANAGE, self::INVOICES_MANAGE, self::SETTINGS_MANAGE, self::CASH_VIEW, self::CASH_MANAGE, self::EXPENSES_APPROVE, self::SAVINGS_VIEW, self::SAVINGS_MANAGE, self::CASHIER_OPERATE, self::CASHIER_VERIFY, self::LEDGER_VIEW, self::LEDGER_MANAGE];

        $catalog
            ->permission(self::BILLING_VIEW, 'Lihat tagihan & pembayaran siswa')
            ->permission(self::STUDENT_BILLING_VIEW, 'Lihat tagihan santri lembaga/asrama saya')
            ->permission(self::PAYMENTS_MANAGE, 'Catat pembayaran siswa')
            ->permission(self::INVOICES_MANAGE, 'Kelola tagihan & potongan siswa')
            ->permission(self::SETTINGS_MANAGE, 'Kelola jenis biaya, tarif & kategori kas')
            ->permission(self::CASH_VIEW, 'Lihat kas & saldo')
            ->permission(self::CASH_MANAGE, 'Kelola kas (rekening, pemasukan, pengajuan & realisasi pengeluaran)')
            ->permission(self::EXPENSES_APPROVE, 'Setujui pengajuan pengeluaran')
            ->permission(self::SAVINGS_VIEW, 'Lihat tabungan siswa')
            ->permission(self::SAVINGS_MANAGE, 'Catat setoran & penarikan tabungan siswa')
            ->permission(self::CASHIER_OPERATE, 'Buka & tutup sesi kasir')
            ->permission(self::CASHIER_VERIFY, 'Lihat & periksa sesi kasir')
            ->permission(self::LEDGER_VIEW, 'Lihat pembukuan & laporan keuangan')
            ->permission(self::LEDGER_MANAGE, 'Kelola pembukuan (akun, pemetaan, jurnal)');

        $catalog
            ->role(self::ROLE_BENDAHARA, 'Bendahara', [self::BILLING_VIEW, self::PAYMENTS_MANAGE, self::INVOICES_MANAGE, self::CASH_VIEW, self::CASH_MANAGE, self::SAVINGS_VIEW, self::SAVINGS_MANAGE, self::CASHIER_VERIFY])
            ->role(self::ROLE_KASIR, 'Kasir', [self::BILLING_VIEW, self::PAYMENTS_MANAGE, self::SAVINGS_VIEW, self::SAVINGS_MANAGE, self::CASHIER_OPERATE])
            ->role(self::ROLE_ADMIN_KEUANGAN, 'Admin Keuangan', $all)
            ->grant(CoreAccess::ROLE_ADMIN_YAYASAN, $all)
            ->grant(CoreAccess::ROLE_PIMPINAN, [self::BILLING_VIEW, self::CASH_VIEW, self::EXPENSES_APPROVE, self::SAVINGS_VIEW, self::LEDGER_VIEW])
            ->grant(CoreAccess::ROLE_KEPALA_LEMBAGA, [self::BILLING_VIEW, self::STUDENT_BILLING_VIEW, self::CASH_VIEW, self::EXPENSES_APPROVE, self::SAVINGS_VIEW, self::LEDGER_VIEW])
            ->grant(CoreAccess::ROLE_KOORDINATOR, [self::STUDENT_BILLING_VIEW])
            ->offerAsTenantRole(self::ROLE_ADMIN_KEUANGAN)
            ->offerAsAssignmentRole(self::ROLE_BENDAHARA)
            ->offerAsAssignmentRole(self::ROLE_KASIR);
    }

    /**
     * Kepala & Pengurus Asrama melihat tagihan santri asramanya (OD-FN-26). Dipanggil sesudah semua modul terdaftar,
     * karena role itu milik modul Asrama yang didaftarkan sesudah Finance; role yang tidak ada dilewati.
     */
    public static function grantDormitoryRoles(AccessCatalog $catalog): void
    {
        foreach (self::DORMITORY_ROLES as $role) {
            if ($catalog->hasRole($role)) {
                $catalog->grant($role, [self::STUDENT_BILLING_VIEW]);
            }
        }
    }
}
