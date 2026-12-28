<?php

use Illuminate\Support\Facades\Route;
use Modules\Partner\Http\Controllers\PartnerController;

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
});
