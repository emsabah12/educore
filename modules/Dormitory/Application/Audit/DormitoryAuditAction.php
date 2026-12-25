<?php

namespace Modules\Dormitory\Application\Audit;

/**
 * Aksi modul Dormitory yang dicatat di audit log (PRD-008 §15), dengan label untuk halaman Log audit.
 * Isi catatan bed/loker tidak dicatat; cukup kode & nama isian.
 */
final class DormitoryAuditAction
{
    public const DORMITORY_CREATED = 'dormitory.dormitory_created';

    public const DORMITORY_UPDATED = 'dormitory.dormitory_updated';

    public const DORMITORY_DEACTIVATED = 'dormitory.dormitory_deactivated';

    public const DORMITORY_REACTIVATED = 'dormitory.dormitory_reactivated';

    public const BUILDING_CREATED = 'dormitory.building_created';

    public const BUILDING_UPDATED = 'dormitory.building_updated';

    public const BUILDING_DEACTIVATED = 'dormitory.building_deactivated';

    public const BUILDING_REACTIVATED = 'dormitory.building_reactivated';

    public const ROOM_CREATED = 'dormitory.room_created';

    public const ROOM_UPDATED = 'dormitory.room_updated';

    public const ROOM_DEACTIVATED = 'dormitory.room_deactivated';

    public const ROOM_REACTIVATED = 'dormitory.room_reactivated';

    public const RESOURCES_ADDED = 'dormitory.resources_added';

    public const RESOURCE_UPDATED = 'dormitory.resource_updated';

    public const RESOURCE_DEACTIVATED = 'dormitory.resource_deactivated';

    public const RESOURCE_REACTIVATED = 'dormitory.resource_reactivated';

    public const RESOURCE_DELETED = 'dormitory.resource_deleted';

    public const PLACEMENT_PLANNED = 'dormitory.placement_planned';

    public const PLACEMENT_CHECKED_IN = 'dormitory.placement_checked_in';

    public const PLACEMENT_RESOURCE_CHANGED = 'dormitory.placement_resource_changed';

    public const PLACEMENT_CANCELLED = 'dormitory.placement_cancelled';

    public const PLACEMENT_CHECKED_OUT = 'dormitory.placement_checked_out';

    public const SUPERVISOR_ASSIGNED = 'dormitory.supervisor_assigned';

    public const SUPERVISOR_ENDED = 'dormitory.supervisor_ended';

    public const MUTATION_REQUESTED = 'dormitory.mutation_requested';

    public const MUTATION_APPROVED = 'dormitory.mutation_approved';

    public const MUTATION_REJECTED = 'dormitory.mutation_rejected';

    public const MUTATION_CANCELLED = 'dormitory.mutation_cancelled';

    public const MUTATION_EMERGENCY = 'dormitory.mutation_emergency';

    public const MUTATION_REVIEWED = 'dormitory.mutation_reviewed';

    public const YEAR_END_RUN = 'dormitory.year_end_run';

    public const PLACEMENTS_IMPORTED = 'dormitory.placements_imported';

    /** Jenis absen asrama ditambah/diubah/dinonaktifkan/diaktifkan/dihapus (DM-7). */
    public const ATTENDANCE_KIND_CHANGED = 'dormitory.attendance_kind_changed';

    /** Absen asrama satu kamar disimpan atau dikoreksi (DM-7; hanya jumlah per status, tanpa keterangan). */
    public const ATTENDANCE_RECORDED = 'dormitory.attendance_recorded';

    public const PERMIT_REQUESTED = 'dormitory.permit_requested';

    public const PERMIT_APPROVED = 'dormitory.permit_approved';

    public const PERMIT_REJECTED = 'dormitory.permit_rejected';

    public const PERMIT_CANCELLED = 'dormitory.permit_cancelled';

    public const PERMIT_DEPARTED = 'dormitory.permit_departed';

    public const PERMIT_RETURNED = 'dormitory.permit_returned';

    public const SUBJECT_PERMIT = 'dm_permit';

    public const VISIT_RECORDED = 'dormitory.visit_recorded';

    public const VISIT_ENDED = 'dormitory.visit_ended';

    public const VISIT_SCHEDULE_CHANGED = 'dormitory.visit_schedule_changed';

    public const SUBJECT_VISIT = 'dm_visit';

    public const VIOLATION_RECORDED = 'dormitory.violation_recorded';

    public const VIOLATION_CANCELLED = 'dormitory.violation_cancelled';

    public const VIOLATION_TYPE_SAVED = 'dormitory.violation_type_saved';

    public const SANCTION_LEVELS_CHANGED = 'dormitory.sanction_levels_changed';

    public const SUBJECT_VIOLATION = 'dm_violation';

    public const SUBJECT_VIOLATION_TYPE = 'dm_violation_type';

    public const INVENTORY_ITEM_ADDED = 'dormitory.inventory_item_added';

    public const INVENTORY_ITEM_UPDATED = 'dormitory.inventory_item_updated';

    public const INVENTORY_ITEM_REMOVED = 'dormitory.inventory_item_removed';

    public const INVENTORY_CHECKED = 'dormitory.inventory_checked';

    /** PRD-013 IV-10: inventaris kamar asrama disatukan ke Sarpras (DM-12 asrama itu jadi baca saja). */
    public const INVENTORY_UNIFIED = 'dormitory.inventory_unified';

    public const SUBJECT_INVENTORY_ITEM = 'dm_inventory_item';

    public const OVERFLOW_REQUESTED = 'dormitory.overflow_requested';

    public const OVERFLOW_APPROVED = 'dormitory.overflow_approved';

    public const OVERFLOW_REJECTED = 'dormitory.overflow_rejected';

    public const OVERFLOW_CANCELLED = 'dormitory.overflow_cancelled';

    public const SUBJECT_OVERFLOW = 'dm_overflow_request';

    public const OWNER_CHANGED = 'dormitory.owner_changed';

    public const SUBJECT_DORMITORY = 'dm_dormitory';

    public const SUBJECT_BUILDING = 'dm_building';

    public const SUBJECT_ROOM = 'dm_room';

    public const SUBJECT_BED = 'dm_bed';

    public const SUBJECT_LOCKER = 'dm_locker';

    public const SUBJECT_PLACEMENT = 'dm_placement';

    public const SUBJECT_SUPERVISOR = 'dm_room_supervisor';

    public const SUBJECT_MUTATION = 'dm_mutation';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::DORMITORY_CREATED => 'Asrama ditambahkan',
            self::DORMITORY_UPDATED => 'Asrama diubah',
            self::DORMITORY_DEACTIVATED => 'Asrama dinonaktifkan',
            self::DORMITORY_REACTIVATED => 'Asrama diaktifkan kembali',
            self::BUILDING_CREATED => 'Gedung asrama ditambahkan',
            self::BUILDING_UPDATED => 'Gedung asrama diubah',
            self::BUILDING_DEACTIVATED => 'Gedung asrama dinonaktifkan',
            self::BUILDING_REACTIVATED => 'Gedung asrama diaktifkan kembali',
            self::ROOM_CREATED => 'Kamar asrama ditambahkan',
            self::ROOM_UPDATED => 'Kamar asrama diubah',
            self::ROOM_DEACTIVATED => 'Kamar asrama dinonaktifkan',
            self::ROOM_REACTIVATED => 'Kamar asrama diaktifkan kembali',
            self::RESOURCES_ADDED => 'Bed/loker ditambahkan',
            self::RESOURCE_UPDATED => 'Bed/loker diubah',
            self::RESOURCE_DEACTIVATED => 'Bed/loker dinonaktifkan',
            self::RESOURCE_REACTIVATED => 'Bed/loker diaktifkan kembali',
            self::RESOURCE_DELETED => 'Bed/loker dihapus',
            self::PLACEMENT_PLANNED => 'Penempatan asrama direncanakan',
            self::PLACEMENT_CHECKED_IN => 'Penghuni asrama check-in',
            self::PLACEMENT_RESOURCE_CHANGED => 'Bed/loker penghuni diganti',
            self::PLACEMENT_CANCELLED => 'Rencana penempatan asrama dibatalkan',
            self::PLACEMENT_CHECKED_OUT => 'Penghuni asrama check-out',
            self::SUPERVISOR_ASSIGNED => 'Wali kamar ditambahkan',
            self::SUPERVISOR_ENDED => 'Penugasan wali kamar diakhiri',
            self::MUTATION_REQUESTED => 'Mutasi kamar diajukan',
            self::MUTATION_APPROVED => 'Mutasi kamar disetujui & dilaksanakan',
            self::MUTATION_REJECTED => 'Mutasi kamar ditolak',
            self::MUTATION_CANCELLED => 'Pengajuan mutasi ditarik',
            self::MUTATION_EMERGENCY => 'Mutasi kamar darurat',
            self::MUTATION_REVIEWED => 'Mutasi darurat ditinjau',
            self::YEAR_END_RUN => 'Proses akhir tahun asrama',
            self::PLACEMENTS_IMPORTED => 'Penempatan diimpor dari file',
            self::ATTENDANCE_KIND_CHANGED => 'Jenis absen asrama diubah',
            self::ATTENDANCE_RECORDED => 'Absen asrama diisi',
            self::PERMIT_REQUESTED => 'Izin santri dicatat',
            self::PERMIT_APPROVED => 'Izin santri disetujui',
            self::PERMIT_REJECTED => 'Izin santri ditolak',
            self::PERMIT_CANCELLED => 'Izin santri dibatalkan',
            self::PERMIT_DEPARTED => 'Santri berangkat (izin)',
            self::PERMIT_RETURNED => 'Santri kembali dari izin',
            self::VISIT_RECORDED => 'Kunjungan wali santri dicatat',
            self::VISIT_ENDED => 'Kunjungan wali santri selesai',
            self::VISIT_SCHEDULE_CHANGED => 'Jadwal kunjungan diubah',
            self::VIOLATION_RECORDED => 'Pelanggaran santri dicatat',
            self::VIOLATION_CANCELLED => 'Catatan pelanggaran dibatalkan',
            self::VIOLATION_TYPE_SAVED => 'Jenis pelanggaran disimpan',
            self::SANCTION_LEVELS_CHANGED => 'Batas sanksi pelanggaran diubah',
            self::INVENTORY_ITEM_ADDED => 'Barang inventaris kamar ditambahkan',
            self::INVENTORY_ITEM_UPDATED => 'Barang inventaris kamar diubah',
            self::INVENTORY_ITEM_REMOVED => 'Barang inventaris kamar dihapus dari daftar',
            self::INVENTORY_CHECKED => 'Inventaris kamar dicek',
            self::INVENTORY_UNIFIED => 'Inventaris kamar asrama disatukan ke Sarpras',
            self::OVERFLOW_REQUESTED => 'Kelebihan muatan darurat diajukan',
            self::OVERFLOW_APPROVED => 'Kelebihan muatan darurat disetujui & dilaksanakan',
            self::OVERFLOW_REJECTED => 'Kelebihan muatan darurat ditolak',
            self::OVERFLOW_CANCELLED => 'Pengajuan kelebihan muatan darurat dibatalkan',
            self::OWNER_CHANGED => 'Asrama dipindah ke lembaga pemilik lain',
        ];
    }
}
