<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Dormitory\Http\Controllers\AttendanceController;
use Modules\Dormitory\Http\Controllers\AttendanceKindController;
use Modules\Dormitory\Http\Controllers\BuildingController;
use Modules\Dormitory\Http\Controllers\ChildViolationController;
use Modules\Dormitory\Http\Controllers\ChildVisitController;
use Modules\Dormitory\Http\Controllers\DormitoryController;
use Modules\Dormitory\Http\Controllers\DormitoryKioskController;
use Modules\Dormitory\Http\Controllers\InventoryController;
use Modules\Dormitory\Http\Controllers\MutationController;
use Modules\Dormitory\Http\Controllers\MyRoomsController;
use Modules\Dormitory\Http\Controllers\OccupancyReportController;
use Modules\Dormitory\Http\Controllers\OverflowController;
use Modules\Dormitory\Http\Controllers\PermitController;
use Modules\Dormitory\Http\Controllers\PermitVerificationController;
use Modules\Dormitory\Http\Controllers\PlacementController;
use Modules\Dormitory\Http\Controllers\PlacementImportController;
use Modules\Dormitory\Http\Controllers\ResidentController;
use Modules\Dormitory\Http\Controllers\RoomController;
use Modules\Dormitory\Http\Controllers\RoomResourceController;
use Modules\Dormitory\Http\Controllers\SupervisorController;
use Modules\Dormitory\Http\Controllers\ViolationController;
use Modules\Dormitory\Http\Controllers\VisitController;
use Modules\Dormitory\Http\Controllers\YearEndController;

/*
 * Route web modul Dormitory (PRD-008 §10, §15 DM-1). Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 * Semua halaman asrama bekerja di dalam yayasan, jadi wajib memakai `work.context`.
 */
Route::middleware(['auth', 'work.context'])->group(function () {
    // Daftar & detail asrama. Lihat: dormitory.facilities.view; kelola: dormitory.facilities.manage di node pemilik.
    Route::get('asrama', [DormitoryController::class, 'index'])->name('dormitory.dormitories.index');
    Route::post('asrama', [DormitoryController::class, 'store'])->name('dormitory.dormitories.store');

    // Penghuni (DM-2). Lihat: dormitory.residents.view; kelola: dormitory.residents.manage di node pemilik.
    Route::get('asrama/penghuni', [ResidentController::class, 'index'])->name('dormitory.residents.index');
    Route::get('asrama/penghuni/unduh', [ResidentController::class, 'export'])->middleware('throttle:20,1')->name('dormitory.residents.export');

    // Laporan hunian (DM-6, PRD-008 §21).
    Route::get('asrama/laporan', [OccupancyReportController::class, 'index'])->name('dormitory.report.index');
    Route::get('asrama/laporan/unduh', [OccupancyReportController::class, 'export'])->middleware('throttle:20,1')->name('dormitory.report.export');
    // Absen asrama (DM-7, PRD-008 §22).
    Route::get('asrama/absen', [AttendanceController::class, 'index'])->name('dormitory.attendance.index');
    Route::get('asrama/absen/unduh', [AttendanceController::class, 'export'])->middleware('throttle:20,1')->name('dormitory.attendance.export');
    Route::get('asrama/kamar/{room}/absen', [AttendanceController::class, 'sheet'])->whereUuid('room')->name('dormitory.attendance.sheet');
    Route::post('asrama/kamar/{room}/absen', [AttendanceController::class, 'save'])->whereUuid('room')->name('dormitory.attendance.save');
    Route::get('kamar-saya/{room}/rekap-absen', [AttendanceController::class, 'myRecap'])->whereUuid('room')->name('dormitory.attendance.my-recap');
    Route::get('kamar-saya/{room}/rekap-absen/unduh', [AttendanceController::class, 'myRecapExport'])->whereUuid('room')->middleware('throttle:20,1')->name('dormitory.attendance.my-recap.export');
    Route::post('asrama/{dormitory}/jenis-absen', [AttendanceKindController::class, 'store'])->whereUuid('dormitory')->name('dormitory.attendance-kinds.store');
    // Izin keluar/pulang santri (PRD-010 DM-9).
    Route::get('asrama/izin', [PermitController::class, 'index'])->name('dormitory.permits.index');
    Route::get('asrama/izin/calon', [PermitController::class, 'candidates'])->middleware('throttle:60,1')->name('dormitory.permits.candidates');
    Route::post('asrama/izin', [PermitController::class, 'store'])->name('dormitory.permits.store');
    Route::post('asrama/izin/{permit}/setujui', [PermitController::class, 'approve'])->whereUuid('permit')->name('dormitory.permits.approve');
    Route::post('asrama/izin/{permit}/tolak', [PermitController::class, 'reject'])->whereUuid('permit')->name('dormitory.permits.reject');
    Route::post('asrama/izin/{permit}/batalkan', [PermitController::class, 'cancel'])->whereUuid('permit')->name('dormitory.permits.cancel');
    Route::post('asrama/izin/{permit}/berangkat', [PermitController::class, 'depart'])->whereUuid('permit')->name('dormitory.permits.depart');
    Route::post('asrama/izin/{permit}/kembali', [PermitController::class, 'returned'])->whereUuid('permit')->name('dormitory.permits.return');
    // Surat izin ber-QR (DM-9b): yang boleh melihat izin itu; hanya izin yang sudah disetujui.
    Route::get('asrama/izin/{permit}/surat', [PermitController::class, 'letter'])->whereUuid('permit')->name('dormitory.permits.letter');

    // Kunjungan wali santri (PRD-010 DM-10).
    Route::get('asrama/kunjungan', [VisitController::class, 'index'])->name('dormitory.visits.index');
    Route::get('asrama/kunjungan/calon', [VisitController::class, 'candidates'])->middleware('throttle:60,1')->name('dormitory.visits.candidates');
    Route::post('asrama/kunjungan', [VisitController::class, 'store'])->name('dormitory.visits.store');
    Route::post('asrama/kunjungan/{visit}/pulang', [VisitController::class, 'end'])->whereUuid('visit')->name('dormitory.visits.end');
    Route::post('asrama/{dormitory}/jadwal-kunjungan', [VisitController::class, 'storeSchedule'])->whereUuid('dormitory')->name('dormitory.visit-schedules.store');
    Route::delete('asrama/{dormitory}/jadwal-kunjungan/{schedule}', [VisitController::class, 'destroySchedule'])->whereUuid(['dormitory', 'schedule'])->name('dormitory.visit-schedules.destroy');
    // Kelebihan muatan darurat dengan izin khusus (PRD-010 DM-13).
    Route::get('asrama/kelebihan-muatan', [OverflowController::class, 'index'])->name('dormitory.overflow.index');
    Route::get('asrama/kelebihan-muatan/calon', [OverflowController::class, 'candidates'])->middleware('throttle:60,1')->name('dormitory.overflow.candidates');
    Route::post('asrama/kelebihan-muatan', [OverflowController::class, 'store'])->name('dormitory.overflow.store');
    Route::post('asrama/kelebihan-muatan/{overflow}/setujui', [OverflowController::class, 'approve'])->whereUuid('overflow')->name('dormitory.overflow.approve');
    Route::post('asrama/kelebihan-muatan/{overflow}/tolak', [OverflowController::class, 'reject'])->whereUuid('overflow')->name('dormitory.overflow.reject');
    Route::post('asrama/kelebihan-muatan/{overflow}/batalkan', [OverflowController::class, 'cancel'])->whereUuid('overflow')->name('dormitory.overflow.cancel');

    // Inventaris aset kamar (PRD-010 DM-12).
    Route::get('asrama/inventaris', [InventoryController::class, 'index'])->name('dormitory.inventory.index');
    Route::get('asrama/inventaris/unduh', [InventoryController::class, 'export'])->middleware('throttle:20,1')->name('dormitory.inventory.export');
    Route::post('asrama/kamar/{room}/inventaris', [InventoryController::class, 'store'])->whereUuid('room')->name('dormitory.inventory.store');
    Route::patch('asrama/kamar/{room}/inventaris/{item}', [InventoryController::class, 'update'])->whereUuid(['room', 'item'])->name('dormitory.inventory.update');
    Route::post('asrama/kamar/{room}/inventaris/{item}/hapus', [InventoryController::class, 'remove'])->whereUuid(['room', 'item'])->name('dormitory.inventory.remove');
    Route::get('asrama/kamar/{room}/cek-inventaris', [InventoryController::class, 'sheet'])->whereUuid('room')->name('dormitory.inventory.sheet');
    Route::post('asrama/kamar/{room}/cek-inventaris', [InventoryController::class, 'check'])->whereUuid('room')->name('dormitory.inventory.check');

    // Pelanggaran & poin asrama (PRD-010 DM-11).
    Route::get('asrama/pelanggaran', [ViolationController::class, 'index'])->name('dormitory.violations.index');
    Route::get('asrama/pelanggaran/calon', [ViolationController::class, 'candidates'])->middleware('throttle:60,1')->name('dormitory.violations.candidates');
    Route::post('asrama/pelanggaran', [ViolationController::class, 'store'])->name('dormitory.violations.store');
    Route::post('asrama/pelanggaran/{violation}/batalkan', [ViolationController::class, 'cancel'])->whereUuid('violation')->name('dormitory.violations.cancel');
    Route::post('asrama/pelanggaran/lembaga/{organization}/jenis', [ViolationController::class, 'storeType'])->whereUuid('organization')->name('dormitory.violation-types.store');
    Route::post('asrama/pelanggaran/lembaga/{organization}/jenis/contoh', [ViolationController::class, 'samples'])->whereUuid('organization')->name('dormitory.violation-types.samples');
    Route::patch('asrama/pelanggaran/lembaga/{organization}/jenis/{type}', [ViolationController::class, 'updateType'])->whereUuid(['organization', 'type'])->name('dormitory.violation-types.update');
    Route::post('asrama/pelanggaran/lembaga/{organization}/sanksi', [ViolationController::class, 'storeLevel'])->whereUuid('organization')->name('dormitory.sanction-levels.store');
    Route::delete('asrama/pelanggaran/lembaga/{organization}/sanksi/{level}', [ViolationController::class, 'destroyLevel'])->whereUuid(['organization', 'level'])->name('dormitory.sanction-levels.destroy');
    Route::get('anak-saya/{student}/pelanggaran', [ChildViolationController::class, 'index'])->whereUuid('student')->name('dormitory.child-violations.index');
    // Portal orang tua: riwayat kunjungan anak (OD-DA-12); akses dari tautan orang tua/wali, tanpa role.
    Route::get('anak-saya/{student}/kunjungan', [ChildVisitController::class, 'index'])->whereUuid('student')->name('dormitory.child-visits.index');
    // Kios presensi asrama (PRD-009 KR-3).
    Route::post('asrama/{dormitory}/kios', [DormitoryKioskController::class, 'store'])->whereUuid('dormitory')->name('dormitory.kiosks.store');
    Route::post('asrama/kios/{kiosk}/kode-baru', [DormitoryKioskController::class, 'reissue'])->whereUuid('kiosk')->name('dormitory.kiosks.reissue');
    Route::post('asrama/kios/{kiosk}/cabut', [DormitoryKioskController::class, 'revoke'])->whereUuid('kiosk')->name('dormitory.kiosks.revoke');
    Route::patch('asrama/jenis-absen/{kind}', [AttendanceKindController::class, 'update'])->whereUuid('kind')->name('dormitory.attendance-kinds.update');
    Route::post('asrama/jenis-absen/{kind}/status', [AttendanceKindController::class, 'status'])->whereUuid('kind')->name('dormitory.attendance-kinds.status');
    Route::post('asrama/jenis-absen/{kind}/urutan', [AttendanceKindController::class, 'move'])->whereUuid('kind')->name('dormitory.attendance-kinds.move');
    Route::delete('asrama/jenis-absen/{kind}', [AttendanceKindController::class, 'destroy'])->whereUuid('kind')->name('dormitory.attendance-kinds.destroy');
    Route::get('asrama/penghuni/{membership}', [ResidentController::class, 'person'])->whereUuid('membership')->name('dormitory.residents.person');
    Route::get('asrama/kamar/{room}/calon', [PlacementController::class, 'candidates'])->whereUuid('room')->middleware('throttle:60,1')->name('dormitory.placements.candidates');
    Route::post('asrama/kamar/{room}/penghuni', [PlacementController::class, 'store'])->whereUuid('room')->name('dormitory.placements.store');
    Route::post('asrama/kamar/{room}/penghuni-banyak', [PlacementController::class, 'storeMany'])->whereUuid('room')->name('dormitory.placements.store-many');
    Route::post('asrama/penempatan/{placement}/check-in', [PlacementController::class, 'checkIn'])->whereUuid('placement')->name('dormitory.placements.check-in');
    Route::post('asrama/penempatan/{placement}/batalkan', [PlacementController::class, 'cancel'])->whereUuid('placement')->name('dormitory.placements.cancel');
    Route::post('asrama/penempatan/{placement}/check-out', [PlacementController::class, 'checkOut'])->whereUuid('placement')->name('dormitory.placements.check-out');
    Route::post('asrama/penempatan/{placement}/bed-loker', [PlacementController::class, 'resources'])->whereUuid('placement')->name('dormitory.placements.resources');

    // Mutasi kamar (DM-4). Hak di asal & tujuan diperiksa controller.
    Route::get('asrama/mutasi', [MutationController::class, 'index'])->name('dormitory.mutations.index');
    Route::get('asrama/penempatan/{placement}/tujuan-mutasi', [MutationController::class, 'targets'])->whereUuid('placement')->middleware('throttle:60,1')->name('dormitory.mutations.targets');
    Route::post('asrama/penempatan/{placement}/mutasi', [MutationController::class, 'store'])->whereUuid('placement')->name('dormitory.mutations.store');
    Route::post('asrama/penempatan/{placement}/mutasi-darurat', [MutationController::class, 'emergency'])->whereUuid('placement')->name('dormitory.mutations.emergency');
    Route::post('asrama/mutasi/{mutation}/setujui', [MutationController::class, 'approve'])->whereUuid('mutation')->name('dormitory.mutations.approve');
    Route::post('asrama/mutasi/{mutation}/tolak', [MutationController::class, 'reject'])->whereUuid('mutation')->name('dormitory.mutations.reject');
    Route::post('asrama/mutasi/{mutation}/tarik', [MutationController::class, 'cancel'])->whereUuid('mutation')->name('dormitory.mutations.cancel');
    Route::post('asrama/mutasi/{mutation}/tinjau', [MutationController::class, 'review'])->whereUuid('mutation')->name('dormitory.mutations.review');

    // Wali kamar (DM-3). Atur: dormitory.facilities.manage di node pemilik.
    Route::get('asrama/kamar/{room}/wali-kamar/calon', [SupervisorController::class, 'candidates'])->whereUuid('room')->middleware('throttle:60,1')->name('dormitory.supervisors.candidates');
    Route::post('asrama/kamar/{room}/wali-kamar', [SupervisorController::class, 'store'])->whereUuid('room')->name('dormitory.supervisors.store');
    Route::post('asrama/wali-kamar/{supervisor}/akhiri', [SupervisorController::class, 'end'])->whereUuid('supervisor')->name('dormitory.supervisors.end');

    // Kamar saya (DM-3): untuk pegawai yang punya penugasan wali kamar aktif; tanpa permission (OD-DM-09).
    Route::get('kamar-saya', [MyRoomsController::class, 'index'])->name('dormitory.my-rooms.index');

    // Gedung, kamar, bed/loker — didaftarkan sebelum `asrama/{dormitory}`.
    Route::patch('asrama/gedung/{building}', [BuildingController::class, 'update'])->whereUuid('building')->name('dormitory.buildings.update');
    Route::post('asrama/gedung/{building}/status', [BuildingController::class, 'status'])->whereUuid('building')->name('dormitory.buildings.status');
    Route::post('asrama/gedung/{building}/kamar', [RoomController::class, 'store'])->whereUuid('building')->name('dormitory.rooms.store');

    Route::get('asrama/kamar/{room}', [RoomController::class, 'show'])->whereUuid('room')->name('dormitory.rooms.show');
    Route::patch('asrama/kamar/{room}', [RoomController::class, 'update'])->whereUuid('room')->name('dormitory.rooms.update');
    Route::post('asrama/kamar/{room}/status', [RoomController::class, 'status'])->whereUuid('room')->name('dormitory.rooms.status');
    Route::post('asrama/kamar/{room}/bed-loker', [RoomResourceController::class, 'store'])->whereUuid('room')->name('dormitory.resources.store');

    Route::patch('asrama/{kind}/{resource}', [RoomResourceController::class, 'update'])->whereIn('kind', ['bed', 'loker'])->whereUuid('resource')->name('dormitory.resources.update');
    Route::post('asrama/{kind}/{resource}/status', [RoomResourceController::class, 'status'])->whereIn('kind', ['bed', 'loker'])->whereUuid('resource')->name('dormitory.resources.status');
    Route::delete('asrama/{kind}/{resource}', [RoomResourceController::class, 'destroy'])->whereIn('kind', ['bed', 'loker'])->whereUuid('resource')->name('dormitory.resources.destroy');

    // Impor penempatan (DM-5b). Kelola penghuni di node pemilik.
    Route::get('asrama/{dormitory}/impor', [PlacementImportController::class, 'index'])->whereUuid('dormitory')->name('dormitory.import.index');
    Route::get('asrama/{dormitory}/impor/template', [PlacementImportController::class, 'template'])->whereUuid('dormitory')->name('dormitory.import.template');
    Route::post('asrama/{dormitory}/impor', [PlacementImportController::class, 'upload'])->whereUuid('dormitory')->name('dormitory.import.upload');
    Route::post('asrama/{dormitory}/impor/simpan', [PlacementImportController::class, 'save'])->whereUuid('dormitory')->name('dormitory.import.save');
    Route::post('asrama/{dormitory}/impor/batal', [PlacementImportController::class, 'cancel'])->whereUuid('dormitory')->name('dormitory.import.cancel');

    // Proses akhir tahun (DM-5a). Kelola penghuni di node pemilik.
    Route::get('asrama/{dormitory}/akhir-tahun', [YearEndController::class, 'show'])->whereUuid('dormitory')->name('dormitory.year-end.show');
    Route::post('asrama/{dormitory}/akhir-tahun', [YearEndController::class, 'run'])->whereUuid('dormitory')->name('dormitory.year-end.run');
    Route::get('asrama/{dormitory}', [DormitoryController::class, 'show'])->whereUuid('dormitory')->name('dormitory.dormitories.show');
    Route::patch('asrama/{dormitory}', [DormitoryController::class, 'update'])->whereUuid('dormitory')->name('dormitory.dormitories.update');
    Route::post('asrama/{dormitory}/status', [DormitoryController::class, 'status'])->whereUuid('dormitory')->name('dormitory.dormitories.status');
    Route::get('asrama/{dormitory}/pindah-pemilik', [DormitoryController::class, 'movePreview'])->whereUuid('dormitory')->middleware('throttle:60,1')->name('dormitory.dormitories.move-preview');
    Route::post('asrama/{dormitory}/pindah-pemilik', [DormitoryController::class, 'move'])->whereUuid('dormitory')->name('dormitory.dormitories.move');
    Route::post('asrama/{dormitory}/gedung', [BuildingController::class, 'store'])->whereUuid('dormitory')->name('dormitory.buildings.store');
});

// Cek keaslian surat izin dari QR (DM-9b): terbuka tanpa login (petugas gerbang), isi minimal.
Route::get('cek/izin/{token}', PermitVerificationController::class)
    ->where('token', VerificationLinks::TOKEN_PATTERN)
    ->middleware('throttle:30,1')
    ->name('dormitory.permits.verify');
