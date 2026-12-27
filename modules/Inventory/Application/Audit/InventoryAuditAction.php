<?php

namespace Modules\Inventory\Application\Audit;

/**
 * Aksi modul Inventory/Sarpras yang dicatat di audit log (PRD-013 §5.4), dengan label untuk halaman Log audit.
 * Isi catatan tidak dicatat; cukup kode, tingkat, dan nama isian.
 */
final class InventoryAuditAction
{
    public const CATEGORY_CREATED = 'inventory.category_created';

    public const CATEGORY_UPDATED = 'inventory.category_updated';

    public const CATEGORY_DEACTIVATED = 'inventory.category_deactivated';

    public const CATEGORY_REACTIVATED = 'inventory.category_reactivated';

    public const LOCATION_CREATED = 'inventory.location_created';

    public const LOCATION_UPDATED = 'inventory.location_updated';

    public const LOCATION_MOVED = 'inventory.location_moved';

    public const LOCATION_DEACTIVATED = 'inventory.location_deactivated';

    public const LOCATION_REACTIVATED = 'inventory.location_reactivated';

    public const LOCATION_DELETED = 'inventory.location_deleted';

    public const PIC_ASSIGNED = 'inventory.pic_assigned';

    public const PIC_ENDED = 'inventory.pic_ended';

    public const RECEIPT_CREATED = 'inventory.receipt_created';

    public const RECEIPT_VOIDED = 'inventory.receipt_voided';

    public const ASSET_UPDATED = 'inventory.asset_updated';

    public const ASSET_CONDITION_CORRECTED = 'inventory.asset_condition_corrected';

    public const LABELS_PRINTED = 'inventory.labels_printed';

    public const ASSETS_IMPORTED = 'inventory.assets_imported';

    /** Impor lokasi & PIC ruangan (PRD-013 §19.5): satu catatan ringkas per file. */
    public const LOCATIONS_IMPORTED = 'inventory.locations_imported';

    /** Impor stok awal habis pakai (PRD-013 §20.5): satu catatan ringkas per file. */
    public const STOCK_IMPORTED = 'inventory.stock_imported';

    /** Sumber dana aset (PRD-013 §21.2). */
    public const FUND_SOURCE_CREATED = 'inventory.fund_source_created';

    public const FUND_SOURCE_UPDATED = 'inventory.fund_source_updated';

    public const FUND_SOURCE_DEACTIVATED = 'inventory.fund_source_deactivated';

    public const FUND_SOURCE_REACTIVATED = 'inventory.fund_source_reactivated';

    public const FUND_SOURCE_DELETED = 'inventory.fund_source_deleted';

    /** Identitas cetak per lembaga (PRD-013 §21.3); tanpa isi nama/NIP. */
    public const PRINT_PROFILE_SAVED = 'inventory.print_profile_saved';

    public const ASSETS_MOVED = 'inventory.assets_moved';

    public const SUPPLY_CREATED = 'inventory.supply_created';

    public const SUPPLY_UPDATED = 'inventory.supply_updated';

    public const SUPPLY_DEACTIVATED = 'inventory.supply_deactivated';

    public const SUPPLY_REACTIVATED = 'inventory.supply_reactivated';

    public const SUPPLY_RECEIPT_CREATED = 'inventory.supply_receipt_created';

    public const SUPPLY_RECEIPT_VOIDED = 'inventory.supply_receipt_voided';

    public const STOCK_ISSUED = 'inventory.stock_issued';

    public const STOCK_ISSUE_VOIDED = 'inventory.stock_issue_voided';

    public const REQUEST_SUBMITTED = 'inventory.request_submitted';

    public const REQUEST_FULFILLED = 'inventory.request_fulfilled';

    public const REQUEST_REJECTED = 'inventory.request_rejected';

    public const REQUEST_CANCELLED = 'inventory.request_cancelled';

    public const STOCK_MINIMUM_SET = 'inventory.stock_minimum_set';

    public const LOAN_CREATED = 'inventory.loan_created';

    public const LOAN_RETURNED = 'inventory.loan_returned';

    public const LOAN_REQUESTED = 'inventory.loan_requested';

    public const LOAN_HANDED = 'inventory.loan_handed';

    public const LOAN_REJECTED = 'inventory.loan_rejected';

    public const LOAN_CANCELLED = 'inventory.loan_cancelled';

    public const DAMAGE_REPORTED = 'inventory.damage_reported';

    public const DAMAGE_ACCEPTED = 'inventory.damage_accepted';

    public const DAMAGE_REJECTED = 'inventory.damage_rejected';

    public const DAMAGE_CANCELLED = 'inventory.damage_cancelled';

    public const MAINTENANCE_STARTED = 'inventory.maintenance_started';

    public const MAINTENANCE_FINISHED = 'inventory.maintenance_finished';

    public const MAINTENANCE_CANCELLED = 'inventory.maintenance_cancelled';

    public const WRITEOFF_SUBMITTED = 'inventory.writeoff_submitted';

    public const WRITEOFF_ESCALATED = 'inventory.writeoff_escalated';

    public const WRITEOFF_APPROVED = 'inventory.writeoff_approved';

    public const WRITEOFF_REJECTED = 'inventory.writeoff_rejected';

    public const WRITEOFF_CANCELLED = 'inventory.writeoff_cancelled';

    public const STOCKTAKE_STARTED = 'inventory.stocktake_started';

    public const STOCKTAKE_CLOSED = 'inventory.stocktake_closed';

    public const STOCKTAKE_CANCELLED = 'inventory.stocktake_cancelled';

    public const REPORT_EXPORTED = 'inventory.report_exported';

    public const ROOM_CARDS_PRINTED = 'inventory.room_cards_printed';

    /** PRD-013 IV-10 §14.5 */
    public const DORMITORY_LOCATIONS_LINKED = 'inventory.dormitory_locations_linked';

    public const DORMITORY_LINK_CHANGED = 'inventory.dormitory_link_changed';

    public const DORMITORY_INVENTORY_MOVED = 'inventory.dormitory_inventory_moved';

    /** IV-10b §14.4: lembar cek kamar asrama disimpan. */
    public const ROOM_CHECKED = 'inventory.room_checked';

    /** IV-11 §15.5: hitung stok barang habis pakai. */
    public const SUPPLY_COUNT_STARTED = 'inventory.supply_count_started';

    public const SUPPLY_COUNT_CLOSED = 'inventory.supply_count_closed';

    public const SUPPLY_COUNT_CANCELLED = 'inventory.supply_count_cancelled';

    public const SUBJECT_SUPPLY_COUNT = 'inv_supply_count';

    /** IV-12a §16.6: pindah kepemilikan antar lembaga. */
    public const OWNERSHIP_TRANSFER_SUBMITTED = 'inventory.ownership_transfer_submitted';

    public const OWNERSHIP_TRANSFER_ACCEPTED = 'inventory.ownership_transfer_accepted';

    public const OWNERSHIP_TRANSFER_REJECTED = 'inventory.ownership_transfer_rejected';

    public const OWNERSHIP_TRANSFER_CANCELLED = 'inventory.ownership_transfer_cancelled';

    public const SUBJECT_OWNERSHIP_TRANSFER = 'inventory_ownership_transfer';

    /** IV-13 §17.5: tautan penerimaan ↔ pengeluaran Keuangan. */
    public const RECEIPT_EXPENSE_LINKED = 'inventory.receipt_expense_linked';

    public const RECEIPT_EXPENSE_UNLINKED = 'inventory.receipt_expense_unlinked';

    /** IV-14 §18.8: pengaturan penyusutan kategori/aset. */
    public const DEPRECIATION_SETTINGS_SET = 'inventory.depreciation_settings_set';

    /** IV-14b §18.4: proses penyusutan bulanan. */
    public const DEPRECIATION_PROCESSED = 'inventory.depreciation_processed';

    public const DEPRECIATION_VOIDED = 'inventory.depreciation_voided';

    public const SUBJECT_DEPRECIATION_RUN = 'inventory_depreciation_run';

    public const SUBJECT_CATEGORY = 'inventory_category';

    public const SUBJECT_FUND_SOURCE = 'inventory_fund_source';

    public const SUBJECT_PRINT_PROFILE = 'inventory_print_profile';

    public const SUBJECT_LOCATION = 'inventory_location';

    public const SUBJECT_PIC = 'inventory_room_pic';

    public const SUBJECT_RECEIPT = 'inventory_receipt';

    public const SUBJECT_ASSET = 'inventory_asset';

    public const SUBJECT_TRANSFER = 'inventory_transfer';

    public const SUBJECT_SUPPLY = 'inventory_supply';

    public const SUBJECT_ISSUE = 'inventory_issue';

    public const SUBJECT_REQUEST = 'inventory_request';

    public const SUBJECT_BALANCE = 'inventory_stock_balance';

    public const SUBJECT_LOAN = 'inventory_loan';

    public const SUBJECT_DAMAGE = 'inventory_damage_report';

    public const SUBJECT_MAINTENANCE = 'inventory_maintenance';

    public const SUBJECT_WRITEOFF = 'inventory_writeoff';

    public const SUBJECT_STOCKTAKE = 'inventory_stocktake';

    public const SUBJECT_REPORT = 'inventory_report';

    /** Asrama (id dari modul Dormitory) untuk audit penyatuan IV-10. */
    public const SUBJECT_DORMITORY = 'dm_dormitory';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::CATEGORY_CREATED => 'Kategori barang ditambahkan',
            self::CATEGORY_UPDATED => 'Kategori barang diubah',
            self::CATEGORY_DEACTIVATED => 'Kategori barang dinonaktifkan',
            self::CATEGORY_REACTIVATED => 'Kategori barang diaktifkan kembali',
            self::LOCATION_CREATED => 'Lokasi sarpras ditambahkan',
            self::LOCATION_UPDATED => 'Lokasi sarpras diubah',
            self::LOCATION_MOVED => 'Lokasi sarpras dipindahkan',
            self::LOCATION_DEACTIVATED => 'Lokasi sarpras dinonaktifkan',
            self::LOCATION_REACTIVATED => 'Lokasi sarpras diaktifkan kembali',
            self::LOCATION_DELETED => 'Lokasi sarpras dihapus',
            self::PIC_ASSIGNED => 'PIC ruangan ditugaskan',
            self::PIC_ENDED => 'Penugasan PIC ruangan diakhiri',
            self::RECEIPT_CREATED => 'Penerimaan barang dicatat',
            self::RECEIPT_VOIDED => 'Penerimaan barang dibatalkan',
            self::ASSET_UPDATED => 'Data aset diubah',
            self::ASSET_CONDITION_CORRECTED => 'Kondisi aset dikoreksi',
            self::LABELS_PRINTED => 'Label aset dicetak',
            self::ASSETS_IMPORTED => 'Aset lama diimpor',
            self::LOCATIONS_IMPORTED => 'Lokasi & PIC ruangan diimpor',
            self::STOCK_IMPORTED => 'Stok awal habis pakai diimpor',
            self::FUND_SOURCE_CREATED => 'Sumber dana ditambahkan',
            self::FUND_SOURCE_UPDATED => 'Sumber dana diubah',
            self::FUND_SOURCE_DEACTIVATED => 'Sumber dana dinonaktifkan',
            self::FUND_SOURCE_REACTIVATED => 'Sumber dana diaktifkan',
            self::FUND_SOURCE_DELETED => 'Sumber dana dihapus',
            self::PRINT_PROFILE_SAVED => 'Identitas cetak disimpan',
            self::ASSETS_MOVED => 'Aset dipindah (mutasi)',
            self::SUPPLY_CREATED => 'Barang habis pakai ditambahkan',
            self::SUPPLY_UPDATED => 'Barang habis pakai diubah',
            self::SUPPLY_DEACTIVATED => 'Barang habis pakai dinonaktifkan',
            self::SUPPLY_REACTIVATED => 'Barang habis pakai diaktifkan kembali',
            self::SUPPLY_RECEIPT_CREATED => 'Penerimaan barang habis pakai dicatat',
            self::SUPPLY_RECEIPT_VOIDED => 'Penerimaan barang habis pakai dibatalkan',
            self::STOCK_ISSUED => 'Barang habis pakai keluar',
            self::STOCK_ISSUE_VOIDED => 'Barang keluar dibatalkan',
            self::REQUEST_SUBMITTED => 'Permintaan barang diajukan',
            self::REQUEST_FULFILLED => 'Permintaan barang diserahkan',
            self::REQUEST_REJECTED => 'Permintaan barang ditolak',
            self::REQUEST_CANCELLED => 'Permintaan barang dibatalkan',
            self::STOCK_MINIMUM_SET => 'Stok minimum diatur',
            self::LOAN_CREATED => 'Aset dipinjamkan',
            self::LOAN_RETURNED => 'Aset pinjaman dikembalikan',
            self::LOAN_REQUESTED => 'Peminjaman diajukan',
            self::LOAN_HANDED => 'Pengajuan peminjaman diserahkan',
            self::LOAN_REJECTED => 'Pengajuan peminjaman ditolak',
            self::LOAN_CANCELLED => 'Pengajuan peminjaman dibatalkan',
            self::DAMAGE_REPORTED => 'Kerusakan aset dilaporkan',
            self::DAMAGE_ACCEPTED => 'Laporan kerusakan diterima',
            self::DAMAGE_REJECTED => 'Laporan kerusakan ditolak',
            self::DAMAGE_CANCELLED => 'Laporan kerusakan dibatalkan',
            self::MAINTENANCE_STARTED => 'Perawatan aset dimulai',
            self::MAINTENANCE_FINISHED => 'Perawatan aset selesai',
            self::MAINTENANCE_CANCELLED => 'Perawatan aset dibatalkan',
            self::WRITEOFF_SUBMITTED => 'Penghapusan aset diajukan',
            self::WRITEOFF_ESCALATED => 'Penghapusan aset diteruskan ke Yayasan',
            self::WRITEOFF_APPROVED => 'Penghapusan aset disetujui',
            self::WRITEOFF_REJECTED => 'Penghapusan aset ditolak',
            self::WRITEOFF_CANCELLED => 'Pengajuan penghapusan dibatalkan',
            self::STOCKTAKE_STARTED => 'Sesi stok opname dibuka',
            self::STOCKTAKE_CLOSED => 'Sesi stok opname ditutup',
            self::STOCKTAKE_CANCELLED => 'Sesi stok opname dibatalkan',
            self::REPORT_EXPORTED => 'Laporan Sarpras diunduh',
            self::ROOM_CARDS_PRINTED => 'Kartu inventaris ruangan dicetak',
            self::DORMITORY_LOCATIONS_LINKED => 'Lokasi Sarpras dibuat/ditautkan dari asrama',
            self::DORMITORY_LINK_CHANGED => 'Tautan ruangan ke kamar asrama diubah',
            self::DORMITORY_INVENTORY_MOVED => 'Inventaris kamar asrama dipindah ke Sarpras',
            self::ROOM_CHECKED => 'Barang kamar asrama dicek',
            self::SUPPLY_COUNT_STARTED => 'Sesi hitung stok dibuat',
            self::SUPPLY_COUNT_CLOSED => 'Sesi hitung stok ditutup & diterapkan',
            self::SUPPLY_COUNT_CANCELLED => 'Sesi hitung stok dibatalkan',
            self::OWNERSHIP_TRANSFER_SUBMITTED => 'Pindah kepemilikan aset diajukan',
            self::OWNERSHIP_TRANSFER_ACCEPTED => 'Pindah kepemilikan aset diterima',
            self::OWNERSHIP_TRANSFER_REJECTED => 'Pindah kepemilikan aset ditolak',
            self::OWNERSHIP_TRANSFER_CANCELLED => 'Pindah kepemilikan aset dibatalkan',
            self::RECEIPT_EXPENSE_LINKED => 'Penerimaan ditautkan ke pengeluaran',
            self::RECEIPT_EXPENSE_UNLINKED => 'Tautan penerimaan ke pengeluaran dilepas',
            self::DEPRECIATION_SETTINGS_SET => 'Pengaturan penyusutan diubah',
            self::DEPRECIATION_PROCESSED => 'Penyusutan bulanan diproses',
            self::DEPRECIATION_VOIDED => 'Proses penyusutan dibatalkan',
        ];
    }
}
