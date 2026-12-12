<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\CategoryController;
use Modules\Inventory\Http\Controllers\LocationController;

/*
 * Route web modul Inventory/Sarpras (PRD-013). Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 * Semua halaman bekerja di dalam yayasan, jadi wajib memakai `work.context`.
 */
Route::middleware(['auth', 'work.context'])->group(function () {
    // Kategori barang (IV-1, §5.1): tingkat Yayasan, inventory.categories.manage.
    Route::get('sarpras/kategori', [CategoryController::class, 'index'])->name('inventory.categories.index');
    Route::post('sarpras/kategori', [CategoryController::class, 'store'])->name('inventory.categories.store');
    Route::post('sarpras/kategori/isi-contoh', [CategoryController::class, 'fillDefaults'])->name('inventory.categories.defaults');
    Route::patch('sarpras/kategori/{category}', [CategoryController::class, 'update'])->whereUuid('category')->name('inventory.categories.update');
    Route::post('sarpras/kategori/{category}/nonaktifkan', [CategoryController::class, 'deactivate'])->whereUuid('category')->name('inventory.categories.deactivate');
    Route::post('sarpras/kategori/{category}/aktifkan', [CategoryController::class, 'activate'])->whereUuid('category')->name('inventory.categories.activate');

    // Pohon lokasi & PIC ruangan (IV-1, §5.2–§5.3). Lihat: inventory.items.view; ubah: inventory.items.manage di node pemilik.
    Route::get('sarpras/lokasi', [LocationController::class, 'index'])->name('inventory.locations.index');
    Route::post('sarpras/lokasi', [LocationController::class, 'store'])->name('inventory.locations.store');
    Route::patch('sarpras/lokasi/{location}', [LocationController::class, 'update'])->whereUuid('location')->name('inventory.locations.update');
    Route::delete('sarpras/lokasi/{location}', [LocationController::class, 'destroy'])->whereUuid('location')->name('inventory.locations.destroy');
    Route::post('sarpras/lokasi/{location}/pindahkan', [LocationController::class, 'move'])->whereUuid('location')->name('inventory.locations.move');
    Route::post('sarpras/lokasi/{location}/nonaktifkan', [LocationController::class, 'deactivate'])->whereUuid('location')->name('inventory.locations.deactivate');
    Route::post('sarpras/lokasi/{location}/aktifkan', [LocationController::class, 'activate'])->whereUuid('location')->name('inventory.locations.activate');
    Route::get('sarpras/lokasi/{location}/calon-pic', [LocationController::class, 'candidates'])->whereUuid('location')->middleware('throttle:60,1')->name('inventory.locations.pic-candidates');
    Route::post('sarpras/lokasi/{location}/pic', [LocationController::class, 'assignPic'])->whereUuid('location')->name('inventory.locations.pic.store');
    Route::post('sarpras/pic/{pic}/akhiri', [LocationController::class, 'endPic'])->whereUuid('pic')->name('inventory.pics.end');
});
