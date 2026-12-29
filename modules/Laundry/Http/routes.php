<?php

use Illuminate\Support\Facades\Route;
use Modules\Laundry\Http\Controllers\CardController;
use Modules\Laundry\Http\Controllers\ChildComplaintController;
use Modules\Laundry\Http\Controllers\MyCardController;
use Modules\Laundry\Http\Controllers\MyParticipantController;
use Modules\Laundry\Http\Controllers\ParticipantController;
use Modules\Laundry\Http\Controllers\ParticipantImportController;
use Modules\Laundry\Http\Controllers\ReportController;
use Modules\Laundry\Http\Controllers\TariffController;

/*
 * Route web modul Laundry (PRD-014). Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 */
Route::middleware(['auth', 'work.context'])->group(function () {
    // Peserta (LD-1). Lihat: laundry.participants.view; ubah: laundry.participants.manage di lembaganya.
    Route::get('laundry/peserta', [ParticipantController::class, 'index'])->name('laundry.participants.index');
    Route::post('laundry/peserta', [ParticipantController::class, 'store'])->name('laundry.participants.store');
    Route::get('laundry/peserta/cari-santri', [ParticipantController::class, 'searchStudents'])->middleware('throttle:60,1')->name('laundry.participants.search');
    Route::post('laundry/peserta/{participant}/ganti-mitra', [ParticipantController::class, 'switchPartner'])->whereUuid('participant')->name('laundry.participants.switch');
    Route::post('laundry/peserta/{participant}/berhenti', [ParticipantController::class, 'stop'])->whereUuid('participant')->name('laundry.participants.stop');
    Route::post('laundry/peserta/{participant}/batalkan', [ParticipantController::class, 'cancel'])->whereUuid('participant')->name('laundry.participants.cancel');

    // Kartu Laundri & laporan (LD-3): laundry.participants.view.
    Route::get('laundry/kartu', [CardController::class, 'index'])->name('laundry.cards.index');
    Route::get('laundry/kartu/cetak', [CardController::class, 'print'])->name('laundry.cards.print');
    Route::get('laundry/laporan', [ReportController::class, 'index'])->name('laundry.reports.index');
    Route::get('laundry/laporan/unduh', [ReportController::class, 'export'])->middleware('throttle:20,1')->name('laundry.reports.export');

    // Tarif & fee (LD-2): laundry.fees.manage di lembaganya.
    Route::get('laundry/tarif', [TariffController::class, 'index'])->name('laundry.tariffs.index');
    Route::post('laundry/tarif', [TariffController::class, 'store'])->name('laundry.tariffs.store');

    // Impor peserta per lembaga.
    Route::get('laundry/impor/{organization}', [ParticipantImportController::class, 'index'])->whereUuid('organization')->name('laundry.import.index');
    Route::get('laundry/impor/{organization}/template', [ParticipantImportController::class, 'template'])->whereUuid('organization')->name('laundry.import.template');
    Route::post('laundry/impor/{organization}', [ParticipantImportController::class, 'upload'])->whereUuid('organization')->name('laundry.import.upload');
    Route::post('laundry/impor/{organization}/simpan', [ParticipantImportController::class, 'save'])->whereUuid('organization')->name('laundry.import.save');
    Route::post('laundry/impor/{organization}/batal', [ParticipantImportController::class, 'cancel'])->whereUuid('organization')->name('laundry.import.cancel');

    // Mitra: hanya lihat pesertanya sendiri.
    Route::get('usaha-saya/peserta-laundry', MyParticipantController::class)->name('laundry.my-participants');
    // Portal orang tua/wali (MT-3): akses dari tautan orang tua/wali.
    Route::get('anak-saya/{student}/komplain-laundry', [ChildComplaintController::class, 'index'])->whereUuid('student')->name('laundry.child-complaints.index');
    Route::post('anak-saya/{student}/komplain-laundry', [ChildComplaintController::class, 'store'])->whereUuid('student')->middleware('throttle:5,1')->name('laundry.child-complaints.store');

    Route::get('usaha-saya/kartu-laundri', [MyCardController::class, 'index'])->name('laundry.my-cards.index');
    Route::get('usaha-saya/kartu-laundri/cetak', [MyCardController::class, 'print'])->name('laundry.my-cards.print');
});
