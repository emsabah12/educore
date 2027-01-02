<?php

use Illuminate\Support\Facades\Route;
use Modules\Academic\Http\Controllers\AcademicDashboardController;
use Modules\Academic\Http\Controllers\AgendaController;
use Modules\Academic\Http\Controllers\AttendanceController;
use Modules\Academic\Http\Controllers\CalendarController;
use Modules\Academic\Http\Controllers\ClassController;
use Modules\Academic\Http\Controllers\ClassHubController;
use Modules\Academic\Http\Controllers\ClassMemberController;
use Modules\Academic\Http\Controllers\ClassSubjectController;
use Modules\Academic\Http\Controllers\ClassYearEndController;
use Modules\Academic\Http\Controllers\DutyRosterController;
use Modules\Academic\Http\Controllers\GradeController;
use Modules\Academic\Http\Controllers\GradeLedgerController;
use Modules\Academic\Http\Controllers\GuardianAccountController;
use Modules\Academic\Http\Controllers\GuardianController;
use Modules\Academic\Http\Controllers\GuardianLookupController;
use Modules\Academic\Http\Controllers\LessonSlotController;
use Modules\Academic\Http\Controllers\MyChildrenController;
use Modules\Academic\Http\Controllers\MyClassesController;
use Modules\Academic\Http\Controllers\ReportCardController;
use Modules\Academic\Http\Controllers\ReportFormatController;
use Modules\Academic\Http\Controllers\ScheduleBoardController;
use Modules\Academic\Http\Controllers\ScheduleController;
use Modules\Academic\Http\Controllers\SchedulePeriodController;
use Modules\Academic\Http\Controllers\SetupImportController;
use Modules\Academic\Http\Controllers\StudentActionController;
use Modules\Academic\Http\Controllers\StudentCardController;
use Modules\Academic\Http\Controllers\StudentController;
use Modules\Academic\Http\Controllers\StudentGuardianController;
use Modules\Academic\Http\Controllers\StudentIdCardController;
use Modules\Academic\Http\Controllers\StudentImportController;
use Modules\Academic\Http\Controllers\StudentPhotoController;
use Modules\Academic\Http\Controllers\SubjectController;
use Modules\Academic\Http\Controllers\TeachingController;

/*
 * Route web modul Academic (PRD-002 §6). Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 * Semua halaman Academic bekerja di dalam yayasan, jadi wajib memakai `work.context`.
 */
Route::middleware(['auth', 'work.context'])->group(function () {
    // Kalender akademik (AC-1a, PRD-002 §4.4). Hanya di tingkat Yayasan.
    Route::get('akademik/kalender', [CalendarController::class, 'index'])->name('academic.calendar.index');
    Route::post('akademik/kalender', [CalendarController::class, 'storeCalendar'])->name('academic.calendar.store');
    // `pemakaian` didaftarkan sebelum `{calendar}`.
    Route::post('akademik/kalender/pemakaian', [CalendarController::class, 'assign'])->name('academic.calendar.assign');
    Route::post('akademik/kalender/mode-presensi', [CalendarController::class, 'assignAttendanceMode'])->name('academic.attendance-mode.assign');
    Route::post('akademik/kalender/metode-jadwal', [CalendarController::class, 'assignScheduleMode'])->name('academic.schedule-mode.assign');
    Route::post('akademik/kalender/aturan-penilaian', [CalendarController::class, 'assignGrading'])->name('academic.grading.assign');
    Route::patch('akademik/kalender/{calendar}', [CalendarController::class, 'renameCalendar'])->whereUuid('calendar')->name('academic.calendar.update');
    Route::post('akademik/kalender/{calendar}/tahun-ajaran', [CalendarController::class, 'storeYear'])->whereUuid('calendar')->name('academic.years.store');
    Route::patch('akademik/tahun-ajaran/{year}', [CalendarController::class, 'updateYear'])->whereUuid('year')->name('academic.years.update');
    Route::post('akademik/tahun-ajaran/{year}/berjalan', [CalendarController::class, 'setCurrent'])->whereUuid('year')->name('academic.years.current');
    // Hari libur (PRD-002 §18 P4): sama dengan kalender, hanya Admin Yayasan.
    Route::post('akademik/kalender/{calendar}/libur-mingguan', [CalendarController::class, 'weeklyOffDays'])->whereUuid('calendar')->name('academic.calendar.weekly-off');
    Route::post('akademik/tahun-ajaran/{year}/hari-libur', [CalendarController::class, 'storeHoliday'])->whereUuid('year')->name('academic.holidays.store');
    Route::patch('akademik/hari-libur/{holiday}', [CalendarController::class, 'updateHoliday'])->whereUuid('holiday')->name('academic.holidays.update');
    Route::delete('akademik/hari-libur/{holiday}', [CalendarController::class, 'destroyHoliday'])->whereUuid('holiday')->name('academic.holidays.destroy');

    // Dashboard Akademik (PRD-002 §23 AC-10): pemilik izin lihat siswa, angka sesuai cakupan lembaga.
    Route::get('akademik/dashboard', [AcademicDashboardController::class, 'index'])->name('academic.dashboard');
    // Agenda akademik (PRD-002 §24 AC-11): lihat = izin lihat siswa; kelola = Admin Yayasan / Operator Akademik.
    Route::get('akademik/agenda', [AgendaController::class, 'index'])->name('academic.agenda.index');
    Route::post('akademik/agenda', [AgendaController::class, 'store'])->name('academic.agenda.store');
    Route::patch('akademik/agenda/{event}', [AgendaController::class, 'update'])->whereUuid('event')->name('academic.agenda.update');
    Route::delete('akademik/agenda/{event}', [AgendaController::class, 'destroy'])->whereUuid('event')->name('academic.agenda.destroy');

    // Siswa (PRD-002 §6). Daftar & detail (AC-1c-a): pemilik izin lihat siswa, disaring per pohon lembaga.
    // Tambah (AC-1b): Operator Akademik di lembaganya, Admin Yayasan di semua lembaga.
    // `siswa/tambah` didaftarkan sebelum `siswa/{student}`.
    Route::get('siswa', [StudentController::class, 'index'])->name('academic.students.index');
    Route::get('siswa/tambah', [StudentController::class, 'create'])->name('academic.students.create');
    // Impor siswa (AC-1e). Satu file = satu lembaga; simpan semua atau tidak sama sekali.
    Route::get('siswa/impor', [StudentImportController::class, 'index'])->name('academic.students.import');
    Route::get('siswa/impor/template', [StudentImportController::class, 'template'])->name('academic.students.import.template');
    Route::post('siswa/impor', [StudentImportController::class, 'upload'])->name('academic.students.import.upload');
    Route::post('siswa/impor/simpan', [StudentImportController::class, 'save'])->name('academic.students.import.save');
    Route::post('siswa/impor/batal', [StudentImportController::class, 'cancel'])->name('academic.students.import.cancel');
    Route::post('siswa', [StudentController::class, 'store'])->name('academic.students.store');
    // Cetak kartu siswa/santri (PRD-012 KT-2): Master data → Cetak kartu → Siswa.
    Route::get('kartu/siswa', [StudentIdCardController::class, 'index'])->name('academic.id-cards.index');
    Route::post('kartu/siswa/desain', [StudentIdCardController::class, 'saveDesign'])->name('academic.id-cards.design');
    Route::get('kartu/siswa/desain/{organization}/{side}', [StudentIdCardController::class, 'designImage'])
        ->whereUuid('organization')->whereIn('side', ['depan', 'belakang'])->name('academic.id-cards.design-image');
    Route::post('kartu/siswa/cetak', [StudentIdCardController::class, 'print'])->name('academic.id-cards.print');
    Route::post('kartu/siswa/{student}/kode-baru', [StudentIdCardController::class, 'replace'])->whereUuid('student')->name('academic.id-cards.replace');

    // Foto siswa (PRD-012 KT-1): lihat/unggah/hapus per siswa + halaman unggah foto massal.
    Route::get('siswa/foto-massal', [StudentPhotoController::class, 'bulk'])->name('academic.students.photos.bulk');
    Route::get('siswa/{student}/foto', [StudentPhotoController::class, 'show'])->whereUuid('student')->name('academic.students.photo');
    Route::post('siswa/{student}/foto', [StudentPhotoController::class, 'store'])->whereUuid('student')->name('academic.students.photo.store');
    Route::delete('siswa/{student}/foto', [StudentPhotoController::class, 'destroy'])->whereUuid('student')->name('academic.students.photo.destroy');
    Route::get('siswa/{student}', [StudentController::class, 'show'])->whereUuid('student')->name('academic.students.show');

    // Aksi di detail siswa (AC-1c-b1). Hak akses dicek per aksi di controller (OD-AC-09, §5.3).
    Route::patch('siswa/{student}', [StudentActionController::class, 'updateProfile'])->whereUuid('student')->name('academic.students.update');
    Route::patch('siswa/{student}/data-pelengkap', [StudentActionController::class, 'updateSupplement'])->whereUuid('student')->name('academic.students.supplement');
    Route::patch('siswa/{student}/kesehatan', [StudentActionController::class, 'updateHealth'])->whereUuid('student')->name('academic.students.health');
    Route::post('siswa/{student}/pendaftaran', [StudentActionController::class, 'enroll'])->whereUuid('student')->name('academic.enrollments.store');
    Route::patch('siswa/{student}/pendaftaran/{enrollment}', [StudentActionController::class, 'updateEnrollment'])
        ->whereUuid(['student', 'enrollment'])->name('academic.enrollments.update');
    Route::post('siswa/{student}/pendaftaran/{enrollment}/tutup', [StudentActionController::class, 'closeEnrollment'])
        ->whereUuid(['student', 'enrollment'])->name('academic.enrollments.close');
    // Buka kembali pendaftaran (§18 P2): Admin Yayasan saja.
    Route::post('siswa/{student}/pendaftaran/{enrollment}/buka-kembali', [StudentActionController::class, 'reopenEnrollment'])
        ->whereUuid(['student', 'enrollment'])->name('academic.enrollments.reopen');

    // Cari orang tua/wali tercatat dari form Tambah siswa (revisi 2026-10-28). Dibatasi 30 kali/menit.
    Route::get('orang-tua/cari', GuardianLookupController::class)->middleware('throttle:30,1')->name('academic.guardians.lookup');

    // Master data orang tua/wali (PRD-002 §29.2, AC-16a-2).
    Route::get('orang-tua', [GuardianController::class, 'index'])->name('academic.guardians.index');
    Route::post('orang-tua', [GuardianController::class, 'store'])->name('academic.guardians.register');
    Route::get('orang-tua/cari-siswa', [GuardianController::class, 'students'])->middleware('throttle:60,1')->name('academic.guardians.students');
    Route::get('orang-tua/{guardian}', [GuardianController::class, 'show'])->whereUuid('guardian')->name('academic.guardians.show');
    Route::patch('orang-tua/{guardian}', [GuardianController::class, 'update'])->whereUuid('guardian')->name('academic.guardians.save');
    Route::post('orang-tua/{guardian}/siswa', [GuardianController::class, 'attach'])->whereUuid('guardian')->name('academic.guardians.attach');

    // Orang tua/wali di detail siswa (AC-1c-b2). Pencarian (nama/HP) dibatasi 30 kali/menit.
    Route::get('siswa/{student}/orang-tua/cari', [StudentGuardianController::class, 'search'])
        ->whereUuid('student')->middleware('throttle:30,1')->name('academic.guardians.search');
    Route::post('siswa/{student}/orang-tua', [StudentGuardianController::class, 'store'])->whereUuid('student')->name('academic.guardians.store');
    Route::patch('siswa/{student}/orang-tua/{guardian}', [StudentGuardianController::class, 'update'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardians.update');
    Route::delete('siswa/{student}/orang-tua/{guardian}', [StudentGuardianController::class, 'destroy'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardians.destroy');
    Route::post('siswa/{student}/orang-tua/{guardian}/kontak-utama', [StudentGuardianController::class, 'makePrimary'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardians.primary');
    // Persetujuan notifikasi WhatsApp orang tua/wali (PRD-010 DM-16).
    Route::post('siswa/{student}/orang-tua/{guardian}/whatsapp', [StudentGuardianController::class, 'whatsapp'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardians.whatsapp');
    // Akun login orang tua/wali (AC-7a, PRD-002 §21.1). Hak akses sama dengan kelola orang tua/wali.
    Route::post('siswa/{student}/orang-tua/{guardian}/akun', [GuardianAccountController::class, 'store'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardian-accounts.store');
    Route::post('siswa/{student}/orang-tua/{guardian}/akun/atur-ulang', [GuardianAccountController::class, 'resetPassword'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardian-accounts.reset');
    Route::post('siswa/{student}/orang-tua/{guardian}/akun/nonaktifkan', [GuardianAccountController::class, 'deactivate'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardian-accounts.deactivate');
    Route::post('siswa/{student}/orang-tua/{guardian}/akun/aktifkan', [GuardianAccountController::class, 'activate'])
        ->whereUuid(['student', 'guardian'])->name('academic.guardian-accounts.activate');

    // Anak saya (AC-7a/b, PRD-002 §21.2–21.3): orang tua/wali yang login melihat data anaknya (hanya baca).
    Route::get('anak-saya', [MyChildrenController::class, 'index'])->name('academic.my-children.index');
    Route::get('anak-saya/{student}', [MyChildrenController::class, 'show'])->whereUuid('student')->name('academic.my-children.show');
    // AC-7b (PRD-002 §21.3): presensi per bulan, nilai final per semester, cetak rapor.
    Route::get('anak-saya/{student}/presensi', [MyChildrenController::class, 'attendance'])->whereUuid('student')->name('academic.my-children.attendance');
    Route::get('anak-saya/{student}/nilai', [MyChildrenController::class, 'grades'])->whereUuid('student')->name('academic.my-children.grades');
    Route::get('anak-saya/{student}/rapor', [MyChildrenController::class, 'reportCard'])->whereUuid('student')->name('academic.my-children.report');

    // Mata pelajaran (AC-3a, PRD-002 §16). Lihat: izin lihat siswa; kelola: academic.classes.manage di lembaga mapel.
    Route::get('akademik/mapel', [SubjectController::class, 'index'])->name('academic.subjects.index');
    Route::post('akademik/mapel', [SubjectController::class, 'store'])->name('academic.subjects.store');
    Route::patch('akademik/mapel/{subject}', [SubjectController::class, 'update'])->whereUuid('subject')->name('academic.subjects.update');
    Route::post('akademik/mapel/{subject}/status', [SubjectController::class, 'status'])->whereUuid('subject')->name('academic.subjects.status');
    Route::delete('akademik/mapel/{subject}', [SubjectController::class, 'destroy'])->whereUuid('subject')->name('academic.subjects.destroy');
    Route::get('akademik/format-rapor', [ReportFormatController::class, 'index'])->name('academic.report-formats.index');
    Route::post('akademik/format-rapor/{organization}', [ReportFormatController::class, 'update'])->whereUuid('organization')->name('academic.report-formats.update');
    Route::post('akademik/format-rapor/{organization}/butir', [ReportFormatController::class, 'storeItem'])->whereUuid('organization')->name('academic.report-items.store');
    Route::post('akademik/format-rapor/{organization}/butir/contoh', [ReportFormatController::class, 'personalityExamples'])->whereUuid('organization')->name('academic.report-items.examples');
    Route::patch('akademik/format-rapor/butir/{item}', [ReportFormatController::class, 'updateItem'])->whereUuid('item')->name('academic.report-items.update');
    Route::delete('akademik/format-rapor/butir/{item}', [ReportFormatController::class, 'destroyItem'])->whereUuid('item')->name('academic.report-items.destroy');
    Route::post('akademik/mapel/kelompok', [SubjectController::class, 'storeGroup'])->name('academic.subject-groups.store');
    Route::patch('akademik/mapel/kelompok/{group}', [SubjectController::class, 'updateGroup'])->whereUuid('group')->name('academic.subject-groups.update');
    Route::delete('akademik/mapel/kelompok/{group}', [SubjectController::class, 'destroyGroup'])->whereUuid('group')->name('academic.subject-groups.destroy');

    // Impor data awal akademik (AC-13, PRD-002 §26): kelas & mata pelajaran (AC-13a).
    Route::get('akademik/impor/{jenis}', [SetupImportController::class, 'show'])->whereIn('jenis', SetupImportController::KINDS)->name('academic.setup-import.show');
    Route::get('akademik/impor/{jenis}/template', [SetupImportController::class, 'template'])->whereIn('jenis', SetupImportController::KINDS)->name('academic.setup-import.template');
    Route::post('akademik/impor/{jenis}', [SetupImportController::class, 'upload'])->whereIn('jenis', SetupImportController::KINDS)->name('academic.setup-import.upload');
    Route::post('akademik/impor/{jenis}/simpan', [SetupImportController::class, 'save'])->whereIn('jenis', SetupImportController::KINDS)->name('academic.setup-import.save');
    Route::post('akademik/impor/{jenis}/batal', [SetupImportController::class, 'cancel'])->whereIn('jenis', SetupImportController::KINDS)->name('academic.setup-import.cancel');

    // Menu "pilih kelas" (UX-10/UX-12, PRD-000 §16, §18): daftar kelas → halaman per kelas yang sudah ada.
    Route::get('akademik/presensi-kelas', [ClassHubController::class, 'show'])->defaults('feature', 'presensi')->name('academic.hub.attendance');
    Route::get('akademik/rekap-presensi', [ClassHubController::class, 'show'])->defaults('feature', 'rekap')->name('academic.hub.recap');
    Route::get('akademik/kartu-siswa', [ClassHubController::class, 'show'])->defaults('feature', 'kartu')->name('academic.hub.cards');
    Route::get('akademik/leger', [ClassHubController::class, 'show'])->defaults('feature', 'leger')->name('academic.hub.ledger');
    Route::get('akademik/rapor', [ClassHubController::class, 'show'])->defaults('feature', 'rapor')->name('academic.hub.reports');
    Route::get('akademik/akhir-tahun', [ClassHubController::class, 'show'])->defaults('feature', 'akhir-tahun')->name('academic.hub.year-end');

    // Kelas/rombel (AC-1d-a, PRD-002 §6). Lihat: izin lihat siswa; kelola: academic.classes.manage di lembaga kelas.
    Route::get('kelas', [ClassController::class, 'index'])->name('academic.classes.index');
    Route::post('kelas', [ClassController::class, 'store'])->name('academic.classes.store');
    Route::patch('kelas/{class}', [ClassController::class, 'update'])->whereUuid('class')->name('academic.classes.update');
    Route::post('kelas/{class}/status', [ClassController::class, 'status'])->whereUuid('class')->name('academic.classes.status');
    Route::delete('kelas/{class}', [ClassController::class, 'destroy'])->whereUuid('class')->name('academic.classes.destroy');

    // Anggota kelas (AC-1d-b). Lihat: izin lihat siswa; kelola: academic.classes.manage di lembaga kelas.
    Route::get('kelas/{class}', [ClassMemberController::class, 'show'])->whereUuid('class')->name('academic.classes.show');
    // Unduh daftar siswa kelas (.xlsx, §18 P1).
    Route::get('kelas/{class}/unduh', [ClassMemberController::class, 'export'])->whereUuid('class')->name('academic.classes.export');
    Route::post('kelas/{class}/anggota', [ClassMemberController::class, 'add'])->whereUuid('class')->name('academic.class-members.store');
    Route::post('kelas/anggota/{member}/pindah', [ClassMemberController::class, 'move'])->whereUuid('member')->name('academic.class-members.move');
    Route::post('kelas/anggota/{member}/keluar', [ClassMemberController::class, 'remove'])->whereUuid('member')->name('academic.class-members.remove');

    // Mapel kelas & guru pengampu (AC-3b). Kelola: academic.classes.manage di lembaga kelas.
    Route::post('kelas/{class}/mapel', [ClassSubjectController::class, 'store'])->whereUuid('class')->name('academic.class-subjects.store');
    Route::post('kelas/{class}/mapel/salin', [ClassSubjectController::class, 'copy'])->whereUuid('class')->name('academic.class-subjects.copy');
    Route::patch('kelas/mapel/{classSubject}', [ClassSubjectController::class, 'update'])->whereUuid('classSubject')->name('academic.class-subjects.update');
    Route::delete('kelas/mapel/{classSubject}', [ClassSubjectController::class, 'destroy'])->whereUuid('classSubject')->name('academic.class-subjects.destroy');

    // Jadwal pelajaran (AC-3c). Kelola: academic.classes.manage di lembaga kelas.
    Route::post('kelas/{class}/jadwal', [ScheduleController::class, 'store'])->whereUuid('class')->name('academic.schedule.store');
    Route::patch('kelas/jadwal/{entry}', [ScheduleController::class, 'update'])->whereUuid('entry')->name('academic.schedule.update');
    Route::delete('kelas/jadwal/{entry}', [ScheduleController::class, 'destroy'])->whereUuid('entry')->name('academic.schedule.destroy');

    // Jadwal khusus / periode Ramadan (AC-14c-1b, PRD-002 §27.2). Kelola: academic.classes.manage di lembaga periode.
    // Menu Jadwal pelajaran: tabel jadwal per kelas (PRD-002 §28, AC-15a).
    Route::get('akademik/jadwal-pelajaran', [ScheduleBoardController::class, 'show'])->name('academic.schedule-board');
    Route::get('akademik/jadwal-pelajaran/guru', [ScheduleBoardController::class, 'teacher'])->name('academic.schedule-board.teacher');
    Route::get('akademik/jadwal-pelajaran/rekap', [ScheduleBoardController::class, 'recap'])->name('academic.schedule-board.recap');
    Route::get('akademik/jadwal-pelajaran/rekap/unduh', [ScheduleBoardController::class, 'export'])->name('academic.schedule-board.recap-export');
    Route::get('akademik/jadwal-pelajaran/cetak', [ScheduleBoardController::class, 'print'])->name('academic.schedule-board.print');

    Route::get('akademik/jadwal-khusus', [SchedulePeriodController::class, 'index'])->name('academic.schedule-periods.index');
    Route::post('akademik/jadwal-khusus', [SchedulePeriodController::class, 'store'])->name('academic.schedule-periods.store');
    Route::post('akademik/jadwal-khusus/aktifkan', [SchedulePeriodController::class, 'activate'])->name('academic.schedule-periods.activate');
    Route::get('akademik/jadwal-khusus/{period}', [SchedulePeriodController::class, 'show'])->whereUuid('period')->name('academic.schedule-periods.show');
    Route::patch('akademik/jadwal-khusus/{period}', [SchedulePeriodController::class, 'update'])->whereUuid('period')->name('academic.schedule-periods.update');
    Route::delete('akademik/jadwal-khusus/{period}', [SchedulePeriodController::class, 'destroy'])->whereUuid('period')->name('academic.schedule-periods.destroy');
    Route::post('akademik/jadwal-khusus/{period}/salin', [SchedulePeriodController::class, 'copy'])->whereUuid('period')->name('academic.schedule-periods.copy');
    Route::put('akademik/jadwal-khusus/{period}/paket-jam', [SchedulePeriodController::class, 'slotSet'])->whereUuid('period')->name('academic.schedule-periods.slot-set');
    Route::post('akademik/jadwal-khusus/{period}/salin-slot', [SchedulePeriodController::class, 'copyBySlot'])->whereUuid('period')->name('academic.schedule-periods.copy-slots');
    Route::get('akademik/jadwal-khusus/{period}/kelas/{class}', [SchedulePeriodController::class, 'editClass'])->whereUuid(['period', 'class'])->name('academic.schedule-periods.class');
    Route::post('akademik/jadwal-khusus/{period}/draf', [SchedulePeriodController::class, 'draft'])->whereUuid('period')->name('academic.schedule-periods.draft');

    // Jam pelajaran: paket jam & slot per hari (AC-14a, PRD-002 §27.3). Kelola: academic.classes.manage di lembaganya.
    Route::get('akademik/jam-pelajaran', [LessonSlotController::class, 'index'])->name('academic.lesson-slots.index');
    Route::post('akademik/jam-pelajaran', [LessonSlotController::class, 'store'])->name('academic.lesson-slots.store');
    Route::post('akademik/jam-pelajaran/cocokkan', [LessonSlotController::class, 'matchSchedules'])->name('academic.lesson-slots.match');
    Route::patch('akademik/jam-pelajaran/{set}', [LessonSlotController::class, 'update'])->whereUuid('set')->name('academic.lesson-slots.update');
    Route::delete('akademik/jam-pelajaran/{set}', [LessonSlotController::class, 'destroy'])->whereUuid('set')->name('academic.lesson-slots.destroy');
    Route::put('akademik/jam-pelajaran/{set}/slot', [LessonSlotController::class, 'saveSlots'])->whereUuid('set')->name('academic.lesson-slots.slots');

    // Kelas saya (AC-3d): wali kelas & guru pengampu yang sedang login. Akses dari data penugasan mengajar.
    Route::get('kelas-saya', [MyClassesController::class, 'index'])->name('academic.my-classes.index');
    Route::get('kelas-saya/{class}', [MyClassesController::class, 'show'])->whereUuid('class')->name('academic.my-classes.show');
    Route::get('kelas-saya/{class}/unduh', [MyClassesController::class, 'export'])->whereUuid('class')->name('academic.my-classes.export');

    // Presensi harian (AC-4a). Operator: academic.classes.manage; wali kelas: lewat Kelas saya.
    // Kartu presensi siswa/santri (PRD-009 KR-1).
    Route::get('kelas/{class}/kartu', [StudentCardController::class, 'classIndex'])->whereUuid('class')->name('academic.class-cards.index');
    Route::get('kelas-saya/{class}/kartu', [StudentCardController::class, 'mineIndex'])->whereUuid('class')->name('academic.my-class-cards.index');
    Route::post('siswa/{student}/kartu-presensi', [StudentCardController::class, 'store'])->whereUuid('student')->middleware('throttle:30,1')->name('academic.student-cards.store');
    Route::post('siswa/{student}/kartu-presensi/{card}/cabut', [StudentCardController::class, 'revoke'])->whereUuid(['student', 'card'])->name('academic.student-cards.revoke');
    Route::get('kelas/{class}/presensi', [AttendanceController::class, 'show'])->whereUuid('class')->name('academic.attendance.show');
    Route::post('kelas/{class}/presensi', [AttendanceController::class, 'store'])->whereUuid('class')->name('academic.attendance.store');
    Route::get('kelas-saya/{class}/presensi', [AttendanceController::class, 'showMine'])->whereUuid('class')->name('academic.my-attendance.show');
    Route::post('kelas-saya/{class}/presensi', [AttendanceController::class, 'storeMine'])->whereUuid('class')->name('academic.my-attendance.store');
    // Presensi per pertemuan (AC-4c). Operator: academic.classes.manage; guru pengampu: lewat Kelas saya.
    Route::get('kelas/jadwal/{entry}/presensi', [AttendanceController::class, 'showLesson'])->whereUuid('entry')->name('academic.lesson-attendance.show');
    Route::post('kelas/jadwal/{entry}/presensi', [AttendanceController::class, 'storeLesson'])->whereUuid('entry')->name('academic.lesson-attendance.store');
    Route::get('kelas-saya/jadwal/{entry}/presensi', [AttendanceController::class, 'showMyLesson'])->whereUuid('entry')->name('academic.my-lesson-attendance.show');
    Route::post('kelas-saya/jadwal/{entry}/presensi', [AttendanceController::class, 'storeMyLesson'])->whereUuid('entry')->name('academic.my-lesson-attendance.store');
    // Guru pengganti mengisi presensi siswa pertemuan yang ia gantikan (AC-6b-2).
    Route::get('kelas-saya/menggantikan/{entry}/{date}/presensi', [AttendanceController::class, 'showSubstitute'])->whereUuid('entry')->where('date', '\d{4}-\d{2}-\d{2}')->name('academic.substitute-attendance.show');
    Route::post('kelas-saya/menggantikan/{entry}/{date}/presensi', [AttendanceController::class, 'storeSubstitute'])->whereUuid('entry')->where('date', '\d{4}-\d{2}-\d{2}')->name('academic.substitute-attendance.store');
    // Rekap presensi (AC-4b). Lihat: izin lihat siswa; wali kelas: lewat Kelas saya.
    Route::get('kelas/{class}/rekap-presensi', [AttendanceController::class, 'recap'])->whereUuid('class')->name('academic.attendance.recap');

    // Presensi mengajar & jadwal piket (PRD-002 §20, AC-6a). Petugas: academic.teaching.manage atau guru piket hari ini.
    Route::get('akademik/presensi-mengajar', [TeachingController::class, 'index'])->name('academic.teaching.index');
    Route::post('akademik/presensi-mengajar/{entry}', [TeachingController::class, 'store'])->whereUuid('entry')->name('academic.teaching.store');
    Route::get('akademik/perlu-pengganti', [TeachingController::class, 'substitutes'])->name('academic.substitutes.index');
    Route::post('akademik/presensi-mengajar/{entry}/batalkan-pengganti', [TeachingController::class, 'clearSubstitute'])->whereUuid('entry')->name('academic.substitutes.clear');
    Route::get('akademik/rekap-mengajar', [TeachingController::class, 'recap'])->name('academic.teaching.recap');
    Route::get('akademik/rekap-mengajar/unduh', [TeachingController::class, 'recapExport'])->name('academic.teaching.recap.export');
    Route::post('kelas-saya/jadwal/{entry}/mengajar', [TeachingController::class, 'markTaught'])->whereUuid('entry')->name('academic.my-teaching.store');
    Route::get('akademik/jadwal-piket', [DutyRosterController::class, 'index'])->name('academic.duty.index');
    Route::post('akademik/jadwal-piket', [DutyRosterController::class, 'update'])->name('academic.duty.update');

    // Lembar nilai (PRD-002 §19 AC-5b): pintu operator/pemantau dan pintu guru pengampu (Kelas saya).
    Route::get('kelas/mapel/{classSubject}/nilai', [GradeController::class, 'show'])->whereUuid('classSubject')->name('academic.grades.show');
    Route::post('kelas/mapel/{classSubject}/nilai', [GradeController::class, 'store'])->whereUuid('classSubject')->name('academic.grades.store');
    Route::post('kelas/mapel/{classSubject}/nilai/final', [GradeController::class, 'finalize'])->whereUuid('classSubject')->name('academic.grades.finalize');
    Route::post('kelas/mapel/{classSubject}/nilai/buka-kembali', [GradeController::class, 'reopen'])->whereUuid('classSubject')->name('academic.grades.reopen');
    Route::post('kelas/mapel/{classSubject}/nilai/aturan-terbaru', [GradeController::class, 'applyRules'])->whereUuid('classSubject')->name('academic.grades.apply-rules');
    Route::get('kelas-saya/mapel/{classSubject}/nilai', [GradeController::class, 'showMine'])->whereUuid('classSubject')->name('academic.my-grades.show');
    Route::post('kelas-saya/mapel/{classSubject}/nilai', [GradeController::class, 'storeMine'])->whereUuid('classSubject')->name('academic.my-grades.store');
    Route::post('kelas-saya/mapel/{classSubject}/nilai/final', [GradeController::class, 'finalizeMine'])->whereUuid('classSubject')->name('academic.my-grades.finalize');

    // Leger nilai kelas (PRD-002 §19 AC-5c): pemantau/pengelola kelas dan wali kelas (Kelas saya).
    Route::get('kelas/{class}/leger', [GradeLedgerController::class, 'show'])->whereUuid('class')->name('academic.ledger.show');
    Route::get('kelas/{class}/leger/unduh', [GradeLedgerController::class, 'export'])->whereUuid('class')->name('academic.ledger.export');
    Route::get('kelas-saya/{class}/leger', [GradeLedgerController::class, 'showMine'])->whereUuid('class')->name('academic.my-ledger.show');
    Route::get('kelas-saya/{class}/leger/unduh', [GradeLedgerController::class, 'exportMine'])->whereUuid('class')->name('academic.my-ledger.export');

    // Rapor (PRD-002 §19 AC-5d): daftar + catatan wali kelas, dan halaman cetak.
    Route::get('kelas/{class}/rapor', [ReportCardController::class, 'index'])->whereUuid('class')->name('academic.reports.index');
    Route::post('kelas/{class}/rapor/catatan', [ReportCardController::class, 'saveNotes'])->whereUuid('class')->name('academic.reports.notes');
    Route::get('kelas/{class}/rapor/cetak', [ReportCardController::class, 'print'])->whereUuid('class')->name('academic.reports.print');
    Route::get('kelas/{class}/rapor/ekskul-kepribadian', [ReportCardController::class, 'items'])->whereUuid('class')->name('academic.reports.items');
    Route::post('kelas/{class}/rapor/ekskul-kepribadian', [ReportCardController::class, 'saveItems'])->whereUuid('class')->name('academic.reports.items.save');
    Route::get('kelas-saya/{class}/rapor', [ReportCardController::class, 'indexMine'])->whereUuid('class')->name('academic.my-reports.index');
    Route::post('kelas-saya/{class}/rapor/catatan', [ReportCardController::class, 'saveNotesMine'])->whereUuid('class')->name('academic.my-reports.notes');
    Route::get('kelas-saya/{class}/rapor/cetak', [ReportCardController::class, 'printMine'])->whereUuid('class')->name('academic.my-reports.print');
    Route::get('kelas-saya/{class}/rapor/ekskul-kepribadian', [ReportCardController::class, 'itemsMine'])->whereUuid('class')->name('academic.my-reports.items');
    Route::post('kelas-saya/{class}/rapor/ekskul-kepribadian', [ReportCardController::class, 'saveItemsMine'])->whereUuid('class')->name('academic.my-reports.items.save');
    Route::get('kelas-saya/{class}/rekap-presensi', [AttendanceController::class, 'recapMine'])->whereUuid('class')->name('academic.my-attendance.recap');

    // Proses akhir tahun per kelas (AC-2): naik, tinggal kelas, lulus. Kelola: academic.classes.manage
    // (+ academic.students.manage untuk lulus) di lembaga kelas.
    Route::get('kelas/{class}/akhir-tahun', [ClassYearEndController::class, 'show'])->whereUuid('class')->name('academic.classes.year-end');
    Route::post('kelas/{class}/akhir-tahun', [ClassYearEndController::class, 'store'])->whereUuid('class')->name('academic.classes.year-end.store');
});
