<?php

namespace Modules\Finance\Application\Audit;

/**
 * Aksi modul Finance yang dicatat di audit log (PRD-003 §8, PRD-004 §8, PRD-005 §8, PRD-007 §12), dengan label untuk halaman Log audit.
 */
final class FinanceAuditAction
{
    public const FEE_TYPE_CREATED = 'finance.fee_type_created';

    public const FEE_TYPE_UPDATED = 'finance.fee_type_updated';

    public const FEE_TYPE_DEACTIVATED = 'finance.fee_type_deactivated';

    public const FEE_TYPE_ACTIVATED = 'finance.fee_type_activated';

    public const FEE_RATE_SET = 'finance.fee_rate_set';

    public const FEE_RATE_REMOVED = 'finance.fee_rate_removed';

    /** Tarif per angkatan (PRD-003 §25.3, FN-10a). */
    public const FEE_COHORT_RATE_SET = 'finance.fee_cohort_rate_set';

    public const FEE_COHORT_RATE_REMOVED = 'finance.fee_cohort_rate_removed';

    /** Angkatan tarif satu santri ditetapkan manual / dikembalikan ke otomatis (FN-10a). Alasan tidak dicatat. */
    public const COHORT_OVERRIDE_SET = 'finance.cohort_override_set';

    public const COHORT_OVERRIDE_REMOVED = 'finance.cohort_override_removed';

    public const DISCOUNT_SET = 'finance.discount_set';

    public const DISCOUNT_REMOVED = 'finance.discount_removed';

    /** Potongan diterapkan ke tagihan yang sudah dibuat (PRD-003 §24.2, FN-7a). */
    public const DISCOUNT_APPLIED = 'finance.discount_applied';

    public const INVOICES_GENERATED = 'finance.invoices_generated';

    public const INVOICE_VOIDED = 'finance.invoice_voided';

    /** Tunggakan awal dicatat (PRD-003 §23, FN-9a). */
    public const OPENING_INVOICE_CREATED = 'finance.opening_invoice_created';

    /** Tunggakan awal diimpor massal (PRD-003 §23, FN-9b). */
    public const OPENING_INVOICES_IMPORTED = 'finance.opening_invoices_imported';

    /** Potongan diimpor massal (PRD-003 §27, FN-12). */
    public const DISCOUNTS_IMPORTED = 'finance.discounts_imported';

    /** Tagihan bulan sesudah siswa keluar dibatalkan otomatis (OD-FN-07, FN-2b). */
    public const INVOICES_VOIDED_ON_EXIT = 'finance.invoices_voided_on_exit';

    /** Biaya asrama bulan sesudah keluar asrama dibatalkan otomatis (FN-6, PRD-003 §20). */
    public const INVOICES_VOIDED_ON_DORMITORY_EXIT = 'finance.invoices_voided_on_dormitory_exit';

    public const INVOICES_VOIDED_ON_AUDIENCE_EXIT = 'finance.invoices_voided_on_audience_exit';

    public const PAYMENT_RECORDED = 'finance.payment_recorded';

    public const PAYMENT_VOIDED = 'finance.payment_voided';

    /** Impor pembayaran dari file (PRD-003 §22, FN-8a). */
    public const PAYMENTS_IMPORTED = 'finance.payments_imported';

    /** Pemetaan impor mutasi disimpan / dihapus (PRD-003 §22.2, FN-8b). */
    public const PAYMENT_ALIASES_SAVED = 'finance.payment_aliases_saved';

    public const PAYMENT_ALIAS_REMOVED = 'finance.payment_alias_removed';

    public const CASH_CATEGORY_CREATED = 'finance.cash_category_created';

    public const CASH_CATEGORY_UPDATED = 'finance.cash_category_updated';

    public const CASH_CATEGORY_DEACTIVATED = 'finance.cash_category_deactivated';

    public const CASH_CATEGORY_ACTIVATED = 'finance.cash_category_activated';

    public const CASH_ACCOUNT_CREATED = 'finance.cash_account_created';

    public const CASH_ACCOUNT_UPDATED = 'finance.cash_account_updated';

    public const CASH_ENTRY_RECORDED = 'finance.cash_entry_recorded';

    public const CASH_ENTRY_VOIDED = 'finance.cash_entry_voided';

    public const CASHIER_SESSION_OPENED = 'finance.cashier_session_opened';

    public const CASHIER_SESSION_CLOSED = 'finance.cashier_session_closed';

    public const CASHIER_SESSION_RETURNED = 'finance.cashier_session_returned';

    public const CASHIER_SESSION_VERIFIED = 'finance.cashier_session_verified';

    public const EXPENSE_REQUESTED = 'finance.expense_requested';

    public const EXPENSE_CANCELLED = 'finance.expense_cancelled';

    public const EXPENSE_APPROVED = 'finance.expense_approved';

    public const EXPENSE_REJECTED = 'finance.expense_rejected';

    public const EXPENSE_REALIZED = 'finance.expense_realized';

    public const EXPENSE_REALIZATION_VOIDED = 'finance.expense_realization_voided';

    public const CASH_TRANSFER_RECORDED = 'finance.cash_transfer_recorded';

    public const CASH_TRANSFER_VOIDED = 'finance.cash_transfer_voided';

    public const SAVINGS_DEPOSITED = 'finance.savings_deposited';

    public const SAVINGS_WITHDRAWN = 'finance.savings_withdrawn';

    public const SAVINGS_ENTRY_VOIDED = 'finance.savings_entry_voided';

    public const SAVINGS_USED_FOR_PAYMENT = 'finance.savings_used_for_payment';

    public const SUBJECT_SAVINGS_ENTRY = 'fn_savings_entry';

    public const ONLINE_SETTINGS_UPDATED = 'finance.online_settings_updated';

    public const ONLINE_PAYMENT_CREATED = 'finance.online_payment_created';

    public const ONLINE_PAYMENT_PAID = 'finance.online_payment_paid';

    public const ONLINE_PAYMENT_EXPIRED = 'finance.online_payment_expired';

    public const ONLINE_PAYMENT_CANCELLED = 'finance.online_payment_cancelled';

    public const ONLINE_PAYMENT_FAILED = 'finance.online_payment_failed';

    public const ONLINE_OVERPAID_SETTLED = 'finance.online_overpaid_settled';

    public const SUBJECT_ONLINE_PAYMENT = 'fn_online_payment';

    public const LEDGER_ACCOUNT_CREATED = 'finance.ledger_account_created';

    public const LEDGER_ACCOUNT_UPDATED = 'finance.ledger_account_updated';

    public const LEDGER_ACCOUNT_DEACTIVATED = 'finance.ledger_account_deactivated';

    public const LEDGER_ACCOUNT_ACTIVATED = 'finance.ledger_account_activated';

    public const LEDGER_MAPPING_SET = 'finance.ledger_mapping_set';

    public const LEDGER_SETTINGS_SET = 'finance.ledger_settings_set';

    public const JOURNALS_REBUILT = 'finance.journals_rebuilt';

    public const OPENING_BALANCE_SET = 'finance.opening_balance_set';

    public const JOURNAL_POSTED = 'finance.journal_posted';

    public const JOURNAL_VOIDED = 'finance.journal_voided';

    public const PERIOD_LOCKED = 'finance.period_locked';

    public const PERIOD_UNLOCKED = 'finance.period_unlocked';

    public const SUBJECT_LEDGER_ACCOUNT = 'fn_ledger_account';

    public const SUBJECT_JOURNAL = 'fn_journal';

    /** Pengaturan pembukuan yayasan (subjek = id yayasan). */
    public const SUBJECT_LEDGER_SETTINGS = 'fn_ledger_settings';

    /** Pengaturan pembayaran online yayasan (subjek = id yayasan). */
    public const SUBJECT_ONLINE_SETTINGS = 'fn_online_payment_settings';

    public const SUBJECT_FEE_TYPE = 'fn_fee_type';

    public const SUBJECT_CASH_TRANSFER = 'fn_cash_transfer';

    public const SUBJECT_EXPENSE = 'fn_expense_request';

    public const SUBJECT_CASHIER_SESSION = 'fn_cashier_session';

    public const SUBJECT_CASH_CATEGORY = 'fn_cash_category';

    public const SUBJECT_CASH_ACCOUNT = 'fn_cash_account';

    public const SUBJECT_CASH_ENTRY = 'fn_cash_entry';

    public const SUBJECT_PAYMENT = 'fn_payment';

    public const SUBJECT_PAYMENT_IMPORT = 'fn_payment_import';

    public const SUBJECT_INVOICE_IMPORT = 'fn_invoice_import';

    public const SUBJECT_DISCOUNT_IMPORT = 'fn_discount_import';

    public const SUBJECT_PAYMENT_ALIAS = 'fn_payment_source_alias';

    public const SUBJECT_INVOICE = 'fn_invoice';

    /** Pendaftaran siswa di lembaga (ac_enrollments) — tagihan & potongan melekat di sini. */
    public const SUBJECT_ENROLLMENT = 'ac_enrollment';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::FEE_TYPE_CREATED => 'Jenis biaya ditambahkan',
            self::FEE_TYPE_UPDATED => 'Jenis biaya diubah',
            self::FEE_TYPE_DEACTIVATED => 'Jenis biaya dinonaktifkan',
            self::FEE_TYPE_ACTIVATED => 'Jenis biaya diaktifkan kembali',
            self::FEE_RATE_SET => 'Tarif biaya disimpan',
            self::FEE_COHORT_RATE_SET => 'Tarif angkatan disimpan',
            self::FEE_COHORT_RATE_REMOVED => 'Tarif angkatan dihapus',
            self::COHORT_OVERRIDE_SET => 'Angkatan tarif santri ditetapkan',
            self::COHORT_OVERRIDE_REMOVED => 'Angkatan tarif santri dikembalikan ke otomatis',
            self::FEE_RATE_REMOVED => 'Tarif biaya dihapus',
            self::DISCOUNT_SET => 'Potongan siswa disimpan',
            self::DISCOUNT_REMOVED => 'Potongan siswa dihapus',
            self::DISCOUNT_APPLIED => 'Potongan diterapkan ke tagihan yang sudah dibuat',
            self::INVOICES_GENERATED => 'Tagihan dibuat',
            self::INVOICE_VOIDED => 'Tagihan dibatalkan',
            self::OPENING_INVOICE_CREATED => 'Tunggakan awal dicatat',
            self::OPENING_INVOICES_IMPORTED => 'Tunggakan awal diimpor',
            self::DISCOUNTS_IMPORTED => 'Potongan diimpor',
            self::INVOICES_VOIDED_ON_EXIT => 'Tagihan dibatalkan otomatis (siswa keluar)',
            self::INVOICES_VOIDED_ON_DORMITORY_EXIT => 'Biaya asrama dibatalkan otomatis (keluar asrama)',
            self::INVOICES_VOIDED_ON_AUDIENCE_EXIT => 'Tagihan dibatalkan otomatis (berhenti menjadi peserta)',
            self::PAYMENT_RECORDED => 'Pembayaran dicatat',
            self::PAYMENT_VOIDED => 'Pembayaran dibatalkan',
            self::PAYMENTS_IMPORTED => 'Pembayaran diimpor',
            self::PAYMENT_ALIASES_SAVED => 'Pemetaan impor mutasi disimpan',
            self::PAYMENT_ALIAS_REMOVED => 'Pemetaan impor mutasi dihapus',
            self::CASH_CATEGORY_CREATED => 'Kategori kas ditambahkan',
            self::CASH_CATEGORY_UPDATED => 'Kategori kas diubah',
            self::CASH_CATEGORY_DEACTIVATED => 'Kategori kas dinonaktifkan',
            self::CASH_CATEGORY_ACTIVATED => 'Kategori kas diaktifkan kembali',
            self::CASH_ACCOUNT_CREATED => 'Rekening kas ditambahkan',
            self::CASH_ACCOUNT_UPDATED => 'Rekening kas diubah',
            self::CASH_ENTRY_RECORDED => 'Transaksi kas dicatat',
            self::CASH_ENTRY_VOIDED => 'Transaksi kas dibatalkan',
            self::CASHIER_SESSION_OPENED => 'Sesi kasir dibuka',
            self::CASHIER_SESSION_CLOSED => 'Sesi kasir ditutup',
            self::CASHIER_SESSION_RETURNED => 'Sesi kasir dikembalikan ke kasir',
            self::CASHIER_SESSION_VERIFIED => 'Sesi kasir diperiksa',
            self::EXPENSE_REQUESTED => 'Pengeluaran diajukan',
            self::EXPENSE_CANCELLED => 'Pengajuan pengeluaran dibatalkan',
            self::EXPENSE_APPROVED => 'Pengeluaran disetujui',
            self::EXPENSE_REJECTED => 'Pengeluaran ditolak',
            self::EXPENSE_REALIZED => 'Pengeluaran direalisasi',
            self::EXPENSE_REALIZATION_VOIDED => 'Realisasi pengeluaran dibatalkan',
            self::CASH_TRANSFER_RECORDED => 'Mutasi kas dicatat',
            self::CASH_TRANSFER_VOIDED => 'Mutasi kas dibatalkan',
            self::SAVINGS_DEPOSITED => 'Setoran tabungan dicatat',
            self::SAVINGS_WITHDRAWN => 'Penarikan tabungan dicatat',
            self::SAVINGS_ENTRY_VOIDED => 'Transaksi tabungan dibatalkan',
            self::SAVINGS_USED_FOR_PAYMENT => 'Tagihan dibayar dari tabungan',
            self::ONLINE_SETTINGS_UPDATED => 'Pengaturan pembayaran online diubah',
            self::ONLINE_PAYMENT_CREATED => 'Pembayaran online dibuat',
            self::ONLINE_PAYMENT_PAID => 'Pembayaran online lunas',
            self::ONLINE_PAYMENT_EXPIRED => 'Pembayaran online kedaluwarsa',
            self::ONLINE_PAYMENT_CANCELLED => 'Pembayaran online dibatalkan',
            self::ONLINE_PAYMENT_FAILED => 'Pembayaran online gagal',
            self::ONLINE_OVERPAID_SETTLED => 'Kelebihan bayar online dikembalikan',
            self::LEDGER_ACCOUNT_CREATED => 'Akun pembukuan ditambahkan',
            self::LEDGER_ACCOUNT_UPDATED => 'Akun pembukuan diubah',
            self::LEDGER_ACCOUNT_DEACTIVATED => 'Akun pembukuan dinonaktifkan',
            self::LEDGER_ACCOUNT_ACTIVATED => 'Akun pembukuan diaktifkan kembali',
            self::LEDGER_MAPPING_SET => 'Pemetaan akun pembukuan diubah',
            self::LEDGER_SETTINGS_SET => 'Pengaturan pembukuan diubah',
            self::JOURNALS_REBUILT => 'Jurnal otomatis disusun ulang',
            self::OPENING_BALANCE_SET => 'Saldo awal pembukuan diubah',
            self::JOURNAL_POSTED => 'Jurnal manual dicatat',
            self::JOURNAL_VOIDED => 'Jurnal manual dibatalkan',
            self::PERIOD_LOCKED => 'Periode pembukuan dikunci (tutup buku)',
            self::PERIOD_UNLOCKED => 'Kunci periode pembukuan dibuka',
        ];
    }
}
