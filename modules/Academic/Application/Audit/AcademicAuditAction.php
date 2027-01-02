<?php

namespace Modules\Academic\Application\Audit;

/**
 * Aksi modul Academic yang dicatat di audit log (PRD-002 §8), dengan label untuk halaman Log audit.
 * Label didaftarkan ke Core lewat AuditAction::registerLabels() di AcademicServiceProvider.
 *
 * Perubahan pemakaian kalender (aturan `academic.calendar`) dicatat Core sebagai perubahan aturan.
 */
final class AcademicAuditAction
{
    public const CALENDAR_CREATED = 'academic.calendar_created';

    public const CALENDAR_RENAMED = 'academic.calendar_renamed';

    public const YEAR_CREATED = 'academic.year_created';

    public const YEAR_UPDATED = 'academic.year_updated';

    public const YEAR_SET_CURRENT = 'academic.year_set_current';

    public const STUDENT_CREATED = 'academic.student_created';

    public const ENROLLMENT_CREATED = 'academic.enrollment_created';

    public const GUARDIAN_LINKED = 'academic.guardian_linked';

    public const STUDENT_UPDATED = 'academic.student_updated';

    public const ENROLLMENT_UPDATED = 'academic.enrollment_updated';

    public const ENROLLMENT_CLOSED = 'academic.enrollment_closed';

    public const GUARDIAN_UPDATED = 'academic.guardian_updated';

    public const GUARDIAN_UNLINKED = 'academic.guardian_unlinked';

    public const PRIMARY_CONTACT_CHANGED = 'academic.primary_contact_changed';

    public const CLASS_CREATED = 'academic.class_created';

    public const CLASS_UPDATED = 'academic.class_updated';

    public const CLASS_DEACTIVATED = 'academic.class_deactivated';

    public const CLASS_REACTIVATED = 'academic.class_reactivated';

    public const CLASS_DELETED = 'academic.class_deleted';

    public const CLASS_MEMBERS_ADDED = 'academic.class_members_added';

    public const CLASS_MEMBER_MOVED = 'academic.class_member_moved';

    public const CLASS_MEMBER_REMOVED = 'academic.class_member_removed';

    public const STUDENTS_IMPORTED = 'academic.students_imported';

    public const CLASS_YEAR_END_PROCESSED = 'academic.class_year_end_processed';

    public const SUBJECT_CREATED = 'academic.subject_created';

    public const SUBJECT_UPDATED = 'academic.subject_updated';

    public const SUBJECT_DEACTIVATED = 'academic.subject_deactivated';

    public const SUBJECT_REACTIVATED = 'academic.subject_reactivated';

    public const SUBJECT_DELETED = 'academic.subject_deleted';

    public const SUBJECT_GROUP_CREATED = 'academic.subject_group_created';

    public const SUBJECT_GROUP_UPDATED = 'academic.subject_group_updated';

    public const SUBJECT_GROUP_DELETED = 'academic.subject_group_deleted';

    public const CLASS_SUBJECTS_ADDED = 'academic.class_subjects_added';

    public const CLASS_SUBJECT_TEACHER_CHANGED = 'academic.class_subject_teacher_changed';

    public const CLASS_SUBJECT_REMOVED = 'academic.class_subject_removed';

    public const SCHEDULE_ENTRY_ADDED = 'academic.schedule_entry_added';

    public const SCHEDULE_ENTRY_UPDATED = 'academic.schedule_entry_updated';

    public const SCHEDULE_ENTRY_REMOVED = 'academic.schedule_entry_removed';

    public const SCHEDULE_PERIOD_ADDED = 'academic.schedule_period_added';

    public const SCHEDULE_PERIOD_UPDATED = 'academic.schedule_period_updated';

    public const SCHEDULE_PERIOD_REMOVED = 'academic.schedule_period_removed';

    public const SCHEDULE_PERIOD_FILLED = 'academic.schedule_period_filled';

    public const SCHEDULE_PERIOD_ACTIVATED = 'academic.schedule_period_activated';

    public const SCHEDULE_PERIOD_DEACTIVATED = 'academic.schedule_period_deactivated';

    public const SLOT_SET_ADDED = 'academic.slot_set_added';

    public const SLOT_SET_UPDATED = 'academic.slot_set_updated';

    public const SLOT_SET_REMOVED = 'academic.slot_set_removed';

    public const SLOTS_SAVED = 'academic.slots_saved';

    public const SCHEDULE_SLOTS_MATCHED = 'academic.schedule_slots_matched';

    public const ATTENDANCE_RECORDED = 'academic.attendance_recorded';

    public const ENROLLMENT_REOPENED = 'academic.enrollment_reopened';

    public const WEEKLY_OFF_DAYS_CHANGED = 'academic.weekly_off_days_changed';

    public const HOLIDAY_ADDED = 'academic.holiday_added';

    public const HOLIDAY_UPDATED = 'academic.holiday_updated';

    public const HOLIDAY_REMOVED = 'academic.holiday_removed';

    public const AGENDA_ADDED = 'academic.agenda_added';

    public const AGENDA_UPDATED = 'academic.agenda_updated';

    public const AGENDA_REMOVED = 'academic.agenda_removed';

    public const GRADES_SAVED = 'academic.grades_saved';

    public const GRADE_SHEET_FINALIZED = 'academic.grade_sheet_finalized';

    public const GRADE_SHEET_REOPENED = 'academic.grade_sheet_reopened';

    public const GRADE_SHEET_RULES_APPLIED = 'academic.grade_sheet_rules_applied';

    public const REPORT_NOTES_SAVED = 'academic.report_notes_saved';

    public const REPORT_FORMAT_SAVED = 'academic.report_format_saved';

    public const REPORT_ITEM_SAVED = 'academic.report_item_saved';

    public const REPORT_ITEM_DELETED = 'academic.report_item_deleted';

    public const REPORT_ITEMS_GRADED = 'academic.report_items_graded';

    public const DUTY_ROSTER_UPDATED = 'academic.duty_roster_updated';

    public const TEACHING_RECORDED = 'academic.teaching_recorded';

    public const SUBJECT_CALENDAR = 'ac_calendar';

    public const SUBJECT_YEAR = 'ac_academic_year';

    public const SUBJECT_AGENDA = 'ac_agenda_event';

    public const SUBJECT_SCHEDULE_PERIOD = 'ac_schedule_period';

    public const SUBJECT_SLOT_SET = 'ac_lesson_slot_set';

    /** Orang tua/wali (id keanggotaan), dari Master data. */
    public const SUBJECT_GUARDIAN = 'academic.guardian';

    public const SUBJECT_STUDENT = 'ac_student';

    public const SUBJECT_ENROLLMENT = 'ac_enrollment';

    public const SUBJECT_CLASS = 'ac_class';

    public const SUBJECT_SUBJECT = 'ac_subject';

    public const SUBJECT_SUBJECT_GROUP = 'ac_subject_group';

    public const SUBJECT_REPORT_FORMAT = 'ac_report_format';

    /**
     * @return array<string, string> aksi => label
     */
    public static function labels(): array
    {
        return [
            self::CALENDAR_CREATED => 'Kalender akademik ditambahkan',
            self::CALENDAR_RENAMED => 'Nama kalender akademik diubah',
            self::YEAR_CREATED => 'Tahun ajaran ditambahkan',
            self::YEAR_UPDATED => 'Tahun ajaran diubah',
            self::YEAR_SET_CURRENT => 'Tahun ajaran berjalan diganti',
            self::STUDENT_CREATED => 'Siswa ditambahkan',
            self::ENROLLMENT_CREATED => 'Siswa didaftarkan ke lembaga',
            self::GUARDIAN_LINKED => 'Orang tua/wali ditautkan',
            self::STUDENT_UPDATED => 'Data diri siswa diubah',
            self::ENROLLMENT_UPDATED => 'Pendaftaran siswa diubah',
            self::ENROLLMENT_CLOSED => 'Pendaftaran siswa ditutup',
            self::GUARDIAN_UPDATED => 'Data orang tua/wali diubah',
            self::GUARDIAN_UNLINKED => 'Orang tua/wali dilepas dari siswa',
            self::PRIMARY_CONTACT_CHANGED => 'Kontak utama siswa diganti',
            self::CLASS_CREATED => 'Kelas ditambahkan',
            self::CLASS_UPDATED => 'Kelas diubah',
            self::CLASS_DEACTIVATED => 'Kelas dinonaktifkan',
            self::CLASS_REACTIVATED => 'Kelas diaktifkan kembali',
            self::CLASS_DELETED => 'Kelas dihapus',
            self::CLASS_MEMBERS_ADDED => 'Siswa dimasukkan ke kelas',
            self::CLASS_MEMBER_MOVED => 'Siswa dipindah kelas',
            self::CLASS_MEMBER_REMOVED => 'Siswa dikeluarkan dari kelas',
            self::STUDENTS_IMPORTED => 'Siswa diimpor dari file',
            self::CLASS_YEAR_END_PROCESSED => 'Proses akhir tahun kelas',
            self::SUBJECT_CREATED => 'Mata pelajaran ditambahkan',
            self::SUBJECT_UPDATED => 'Mata pelajaran diubah',
            self::SUBJECT_DEACTIVATED => 'Mata pelajaran dinonaktifkan',
            self::SUBJECT_REACTIVATED => 'Mata pelajaran diaktifkan kembali',
            self::SUBJECT_DELETED => 'Mata pelajaran dihapus',
            self::SUBJECT_GROUP_CREATED => 'Kelompok mapel ditambahkan',
            self::SUBJECT_GROUP_UPDATED => 'Kelompok mapel diubah',
            self::SUBJECT_GROUP_DELETED => 'Kelompok mapel dihapus',
            self::CLASS_SUBJECTS_ADDED => 'Mata pelajaran ditambahkan ke kelas',
            self::CLASS_SUBJECT_TEACHER_CHANGED => 'Guru pengampu diganti',
            self::CLASS_SUBJECT_REMOVED => 'Mata pelajaran dilepas dari kelas',
            self::SCHEDULE_ENTRY_ADDED => 'Jadwal pelajaran ditambahkan',
            self::SCHEDULE_ENTRY_UPDATED => 'Jadwal pelajaran diubah',
            self::SCHEDULE_ENTRY_REMOVED => 'Jadwal pelajaran dihapus',
            self::SCHEDULE_PERIOD_ADDED => 'Periode jadwal khusus dibuat',
            self::SCHEDULE_PERIOD_UPDATED => 'Periode jadwal khusus diubah',
            self::SCHEDULE_PERIOD_REMOVED => 'Periode jadwal khusus dihapus',
            self::SCHEDULE_PERIOD_FILLED => 'Jadwal periode khusus disalin dari jadwal reguler',
            self::SCHEDULE_PERIOD_ACTIVATED => 'Periode jadwal khusus diaktifkan',
            self::SCHEDULE_PERIOD_DEACTIVATED => 'Periode jadwal khusus dikembalikan ke draf',
            self::SLOT_SET_ADDED => 'Paket jam pelajaran dibuat',
            self::SLOT_SET_UPDATED => 'Paket jam pelajaran diubah',
            self::SLOT_SET_REMOVED => 'Paket jam pelajaran dihapus',
            self::SLOTS_SAVED => 'Jam pelajaran disimpan',
            self::SCHEDULE_SLOTS_MATCHED => 'Jadwal lama dicocokkan dengan jam pelajaran',
            self::ATTENDANCE_RECORDED => 'Presensi siswa disimpan',
            self::ENROLLMENT_REOPENED => 'Pendaftaran siswa dibuka kembali',
            self::WEEKLY_OFF_DAYS_CHANGED => 'Hari libur mingguan diubah',
            self::HOLIDAY_ADDED => 'Hari libur ditambahkan',
            self::HOLIDAY_UPDATED => 'Hari libur diubah',
            self::HOLIDAY_REMOVED => 'Hari libur dihapus',
            self::AGENDA_ADDED => 'Agenda akademik ditambahkan',
            self::AGENDA_UPDATED => 'Agenda akademik diubah',
            self::AGENDA_REMOVED => 'Agenda akademik dihapus',
            self::GRADES_SAVED => 'Nilai siswa disimpan',
            self::GRADE_SHEET_FINALIZED => 'Nilai mapel difinalkan',
            self::GRADE_SHEET_REOPENED => 'Nilai mapel dibuka kembali',
            self::GRADE_SHEET_RULES_APPLIED => 'Aturan nilai mapel diperbarui',
            self::REPORT_NOTES_SAVED => 'Catatan wali kelas di rapor disimpan',
            self::REPORT_FORMAT_SAVED => 'Format rapor lembaga disimpan',
            self::REPORT_ITEM_SAVED => 'Butir ekstrakurikuler/kepribadian disimpan',
            self::REPORT_ITEM_DELETED => 'Butir ekstrakurikuler/kepribadian dihapus',
            self::REPORT_ITEMS_GRADED => 'Nilai ekstrakurikuler & kepribadian disimpan',
            self::DUTY_ROSTER_UPDATED => 'Jadwal piket diubah',
            self::TEACHING_RECORDED => 'Presensi mengajar dicatat',
        ];
    }
}
