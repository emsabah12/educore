<?php

use Illuminate\Support\Facades\Route;
use Modules\Partner\Http\Controllers\ComplaintController;
use Modules\Partner\Http\Controllers\MyBusinessController;
use Modules\Partner\Http\Controllers\MyComplaintController;
use Modules\Partner\Http\Controllers\MySettlementController;
use Modules\Partner\Http\Controllers\PartnerController;
use Modules\Partner\Http\Controllers\PartnerMemberController;
use Modules\Partner\Http\Controllers\PartnerPayableController;
use Modules\Partner\Http\Controllers\SettlementController;

/*
 * Route web modul Mitra (PRD-015). Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 */
Route::middleware(['auth', 'work.context'])->group(function () {
    // Data mitra & tempat usaha (MT-1a). Lihat: partner.partners.view; ubah: partner.partners.manage tingkat Yayasan.
    Route::get('mitra', [PartnerController::class, 'index'])->name('partner.partners.index');
    Route::post('mitra', [PartnerController::class, 'store'])->name('partner.partners.store');
    Route::get('mitra/{partner}', [PartnerController::class, 'show'])->whereUuid('partner')->name('partner.partners.show');
    Route::patch('mitra/{partner}', [PartnerController::class, 'update'])->whereUuid('partner')->name('partner.partners.update');
    Route::post('mitra/{partner}/nonaktifkan', [PartnerController::class, 'deactivate'])->whereUuid('partner')->name('partner.partners.deactivate');
    Route::post('mitra/{partner}/aktifkan', [PartnerController::class, 'activate'])->whereUuid('partner')->name('partner.partners.activate');
    Route::post('mitra/{partner}/usaha', [PartnerController::class, 'storeUnit'])->whereUuid('partner')->name('partner.units.store');
    Route::post('mitra/{partner}/usaha/{unit}/nonaktifkan', [PartnerController::class, 'deactivateUnit'])->whereUuid(['partner', 'unit'])->name('partner.units.deactivate');
    Route::post('mitra/{partner}/usaha/{unit}/aktifkan', [PartnerController::class, 'activateUnit'])->whereUuid(['partner', 'unit'])->name('partner.units.activate');

    // Daftar utang mitra (MT-4). Lihat: partner.partners.view di lembaganya.
    Route::get('mitra/utang', PartnerPayableController::class)->name('partner.payables.index');

    // Penarikan hak mitra, dulu "settlement" (MT-2). Lihat: partner.partners.view; buat/batalkan: partner.settlements.manage di lembaganya.
    Route::get('mitra/settlement', [SettlementController::class, 'index'])->name('partner.settlements.index');
    Route::get('mitra/settlement/buat', [SettlementController::class, 'create'])->name('partner.settlements.create');
    Route::post('mitra/settlement', [SettlementController::class, 'store'])->middleware('throttle:30,1')->name('partner.settlements.store');
    Route::get('mitra/settlement/{settlement}', [SettlementController::class, 'show'])->whereUuid('settlement')->name('partner.settlements.show');
    Route::post('mitra/settlement/{settlement}/batalkan', [SettlementController::class, 'cancel'])->whereUuid('settlement')->name('partner.settlements.cancel');

    Route::get('mitra/settlement/{settlement}/bukti', [SettlementController::class, 'proof'])->whereUuid('settlement')->name('partner.settlements.proof');
    Route::get('mitra/settlement/{settlement}/tanda-terima', [SettlementController::class, 'receipt'])->whereUuid('settlement')->name('partner.settlements.receipt');

    // Penarikan yang diajukan mitra (MT-5): partner.withdrawals.check di lembaganya.
    Route::get('mitra/penarikan', [SettlementController::class, 'requested'])->name('partner.withdrawals.index');
    Route::post('mitra/settlement/{settlement}/periksa', [SettlementController::class, 'check'])->whereUuid('settlement')->name('partner.withdrawals.check');

    // Komplain kinerja mitra (MT-3): partner.complaints.create (catat) & partner.complaints.manage (tangani).
    Route::get('mitra/komplain', [ComplaintController::class, 'index'])->name('partner.complaints.index');
    Route::post('mitra/komplain', [ComplaintController::class, 'store'])->middleware('throttle:20,1')->name('partner.complaints.store');
    Route::get('mitra/komplain/cari-santri', [ComplaintController::class, 'searchStudents'])->middleware('throttle:60,1')->name('partner.complaints.search');
    Route::post('mitra/komplain/{complaint}/teruskan', [ComplaintController::class, 'forward'])->whereUuid('complaint')->name('partner.complaints.forward');
    Route::post('mitra/komplain/{complaint}/tolak', [ComplaintController::class, 'reject'])->whereUuid('complaint')->name('partner.complaints.reject');
    Route::post('mitra/komplain/{complaint}/tutup', [ComplaintController::class, 'close'])->whereUuid('complaint')->name('partner.complaints.close');

    // Akun mitra (MT-1b): hanya Admin Yayasan.
    Route::post('mitra/{partner}/akun', [PartnerMemberController::class, 'store'])->whereUuid('partner')->name('partner.members.store');
    Route::post('mitra/{partner}/akun/tautkan', [PartnerMemberController::class, 'link'])->whereUuid('partner')->name('partner.members.link');
    Route::post('mitra/{partner}/akun/{member}/akhiri', [PartnerMemberController::class, 'end'])->whereUuid(['partner', 'member'])->name('partner.members.end');
    Route::post('mitra/{partner}/akun/{member}/atur-ulang-sandi', [PartnerMemberController::class, 'resetPassword'])->whereUuid(['partner', 'member'])->name('partner.members.reset-password');

    // Usaha saya (MT-1b): hak dari tautan mitra; mitranya diambil dari akun yang login, tidak pernah dari alamat.
    Route::get('usaha-saya/komplain', [MyComplaintController::class, 'index'])->name('partner.my-complaints.index');
    Route::post('usaha-saya/komplain/{complaint}/tanggapi', [MyComplaintController::class, 'respond'])->whereUuid('complaint')->middleware('throttle:20,1')->name('partner.my-complaints.respond');
    Route::get('usaha-saya/settlement', [MySettlementController::class, 'index'])->name('partner.my-settlements.index');
    Route::post('usaha-saya/settlement', [MySettlementController::class, 'store'])->middleware('throttle:20,1')->name('partner.my-settlements.store');
    Route::get('usaha-saya/settlement/{settlement}', [MySettlementController::class, 'show'])->whereUuid('settlement')->name('partner.my-settlements.show');
    Route::get('usaha-saya/settlement/{settlement}/bukti', [MySettlementController::class, 'proof'])->whereUuid('settlement')->name('partner.my-settlements.proof');
    Route::post('usaha-saya/settlement/{settlement}/konfirmasi', [MySettlementController::class, 'answer'])->whereUuid('settlement')->middleware('throttle:20,1')->name('partner.my-settlements.answer');
    Route::get('usaha-saya', [MyBusinessController::class, 'show'])->name('partner.my-business.show');
    Route::post('usaha-saya/pegawai', [MyBusinessController::class, 'storeEmployee'])->middleware('throttle:20,1')->name('partner.my-business.employees.store');
    Route::post('usaha-saya/pegawai/{member}/akhiri', [MyBusinessController::class, 'endEmployee'])->whereUuid('member')->name('partner.my-business.employees.end');
    Route::post('usaha-saya/pegawai/{member}/atur-ulang-sandi', [MyBusinessController::class, 'resetEmployeePassword'])->whereUuid('member')->middleware('throttle:20,1')->name('partner.my-business.employees.reset-password');
});
