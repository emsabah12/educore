<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Inventory\Http\Controllers\AssetController;
use Modules\Inventory\Http\Controllers\AssetImportController;
use Modules\Inventory\Http\Controllers\AssetLabelController;
use Modules\Inventory\Http\Controllers\CategoryController;
use Modules\Inventory\Http\Controllers\DamageReportController;
use Modules\Inventory\Http\Controllers\DepreciationController;
use Modules\Inventory\Http\Controllers\DormitoryInventoryController;
use Modules\Inventory\Http\Controllers\InventoryReportController;
use Modules\Inventory\Http\Controllers\InventorySettingsController;
use Modules\Inventory\Http\Controllers\IssueController;
use Modules\Inventory\Http\Controllers\LoanController;
use Modules\Inventory\Http\Controllers\LocationController;
use Modules\Inventory\Http\Controllers\LocationImportController;
use Modules\Inventory\Http\Controllers\MaintenanceController;
use Modules\Inventory\Http\Controllers\MyDamageReportController;
use Modules\Inventory\Http\Controllers\MySupplyRequestController;
use Modules\Inventory\Http\Controllers\OwnershipTransferController;
use Modules\Inventory\Http\Controllers\ReceiptController;
use Modules\Inventory\Http\Controllers\RoomCardController;
use Modules\Inventory\Http\Controllers\StockController;
use Modules\Inventory\Http\Controllers\StocktakeController;
use Modules\Inventory\Http\Controllers\SupplyCountController;
use Modules\Inventory\Http\Controllers\SupplyImportController;
use Modules\Inventory\Http\Controllers\SupplyRequestController;
use Modules\Inventory\Http\Controllers\TransferController;
use Modules\Inventory\Http\Controllers\WriteoffController;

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
    Route::post('sarpras/kategori/{category}/penyusutan', [CategoryController::class, 'depreciation'])->whereUuid('category')->name('inventory.categories.depreciation');

    // Penyusutan bulanan (IV-14b, §18.4–18.6): proses & batalkan oleh pemegang buku tingkat Yayasan.
    Route::get('sarpras/penyusutan', [DepreciationController::class, 'index'])->name('inventory.depreciation.index');
    Route::post('sarpras/penyusutan', [DepreciationController::class, 'process'])->name('inventory.depreciation.process');
    Route::post('sarpras/penyusutan/{run}/batalkan', [DepreciationController::class, 'void'])->whereUuid('run')->name('inventory.depreciation.void');
    Route::post('sarpras/kategori/{category}/aktifkan', [CategoryController::class, 'activate'])->whereUuid('category')->name('inventory.categories.activate');

    // Pohon lokasi & PIC ruangan (IV-1, §5.2–§5.3). Lihat: inventory.items.view; ubah: inventory.items.manage di node pemilik.
    Route::get('sarpras/lokasi', [LocationController::class, 'index'])->name('inventory.locations.index');
    Route::post('sarpras/lokasi', [LocationController::class, 'store'])->name('inventory.locations.store');
    Route::patch('sarpras/lokasi/{location}', [LocationController::class, 'update'])->whereUuid('location')->name('inventory.locations.update');
    Route::delete('sarpras/lokasi/{location}', [LocationController::class, 'destroy'])->whereUuid('location')->name('inventory.locations.destroy');
    Route::post('sarpras/lokasi/{location}/pindahkan', [LocationController::class, 'move'])->whereUuid('location')->name('inventory.locations.move');
    Route::post('sarpras/lokasi/{location}/nonaktifkan', [LocationController::class, 'deactivate'])->whereUuid('location')->name('inventory.locations.deactivate');
    Route::post('sarpras/lokasi/{location}/aktifkan', [LocationController::class, 'activate'])->whereUuid('location')->name('inventory.locations.activate');
    // Impor lokasi & PIC ruangan (IV-15, §19): inventory.items.manage di lembaga pemilik.
    Route::get('sarpras/lokasi/impor', [LocationImportController::class, 'index'])->name('inventory.location-import.index');
    Route::get('sarpras/lokasi/impor/template', [LocationImportController::class, 'template'])->name('inventory.location-import.template');
    Route::post('sarpras/lokasi/impor', [LocationImportController::class, 'upload'])->name('inventory.location-import.upload');
    Route::post('sarpras/lokasi/impor/simpan', [LocationImportController::class, 'save'])->name('inventory.location-import.save');
    Route::post('sarpras/lokasi/impor/batal', [LocationImportController::class, 'cancel'])->name('inventory.location-import.cancel');
    Route::get('sarpras/lokasi/{location}/calon-pic', [LocationController::class, 'candidates'])->whereUuid('location')->middleware('throttle:60,1')->name('inventory.locations.pic-candidates');
    Route::post('sarpras/lokasi/{location}/pic', [LocationController::class, 'assignPic'])->whereUuid('location')->name('inventory.locations.pic.store');
    Route::post('sarpras/pic/{pic}/akhiri', [LocationController::class, 'endPic'])->whereUuid('pic')->name('inventory.pics.end');

    // Penyatuan inventaris kamar asrama (IV-10, §14): inventory.items.manage di lembaga pemilik asrama/pohon.
    Route::get('sarpras/asrama', [DormitoryInventoryController::class, 'index'])->name('inventory.dormitories.index');
    Route::get('sarpras/asrama/{dormitory}/lokasi', [DormitoryInventoryController::class, 'locations'])->whereUuid('dormitory')->name('inventory.dormitories.locations');
    Route::post('sarpras/asrama/{dormitory}/lokasi', [DormitoryInventoryController::class, 'storeLocations'])->whereUuid('dormitory')->name('inventory.dormitories.locations.store');
    Route::get('sarpras/asrama/{dormitory}/pindahkan', [DormitoryInventoryController::class, 'move'])->whereUuid('dormitory')->name('inventory.dormitories.move');
    Route::post('sarpras/asrama/{dormitory}/pindahkan', [DormitoryInventoryController::class, 'storeMove'])->whereUuid('dormitory')->name('inventory.dormitories.move.store');
    Route::post('sarpras/lokasi/{location}/kamar-asrama', [DormitoryInventoryController::class, 'link'])->whereUuid('location')->name('inventory.locations.dormitory-room.link');
    Route::post('sarpras/lokasi/{location}/lepas-kamar-asrama', [DormitoryInventoryController::class, 'unlink'])->whereUuid('location')->name('inventory.locations.dormitory-room.unlink');
    // Barang kamar asrama (tujuan tautan dari Asrama): izin lihat Sarpras/fasilitas asrama, PIC, atau wali kamar.
    Route::get('sarpras/kamar-asrama/{room}', [DormitoryInventoryController::class, 'room'])->whereUuid('room')->name('inventory.dormitory-rooms.show');
    // Lembar cek kamar asrama (IV-10b, §14.4): wali kamar aktif atau pemegang izin kelola.
    Route::get('sarpras/kamar-asrama/{room}/cek', [DormitoryInventoryController::class, 'checkSheet'])->whereUuid('room')->name('inventory.dormitory-rooms.check');
    Route::post('sarpras/kamar-asrama/{room}/cek', [DormitoryInventoryController::class, 'storeCheck'])->whereUuid('room')->name('inventory.dormitory-rooms.check.store');
    Route::get('sarpras/cek-kamar/{check}', [DormitoryInventoryController::class, 'showCheck'])->whereUuid('check')->name('inventory.room-checks.show');

    // Aset tetap (IV-2a, §6.4): lihat = inventory.items.view atau PIC ruangan; ubah = inventory.items.manage.
    Route::get('sarpras/aset', [AssetController::class, 'index'])->name('inventory.assets.index');
    Route::get('sarpras/aset/unduh', [AssetController::class, 'export'])->name('inventory.assets.export');
    Route::get('sarpras/dashboard', [InventoryReportController::class, 'dashboard'])->name('inventory.dashboard');
    Route::get('sarpras/laporan/ringkasan', [InventoryReportController::class, 'summary'])->name('inventory.reports.summary');
    Route::get('sarpras/laporan/ringkasan/unduh', [InventoryReportController::class, 'summaryExport'])->name('inventory.reports.summary.export');
    Route::get('sarpras/laporan/habis-pakai', [InventoryReportController::class, 'supplies'])->name('inventory.reports.supplies');
    Route::get('sarpras/laporan/habis-pakai/unduh', [InventoryReportController::class, 'suppliesExport'])->name('inventory.reports.supplies.export');
    Route::get('sarpras/laporan/kegiatan', [InventoryReportController::class, 'activity'])->name('inventory.reports.activity');
    Route::get('sarpras/laporan/kegiatan/unduh', [InventoryReportController::class, 'activityExport'])->name('inventory.reports.activity.export');
    // IV-17b — jumlah barang per tahun perolehan (§21.5).
    Route::get('sarpras/laporan/per-tahun', [InventoryReportController::class, 'yearRecap'])->name('inventory.reports.year-recap');
    Route::get('sarpras/laporan/per-tahun/unduh', [InventoryReportController::class, 'yearRecapExport'])->name('inventory.reports.year-recap.export');
    Route::get('sarpras/laporan/kir', [RoomCardController::class, 'index'])->name('inventory.reports.room-cards');
    Route::get('sarpras/laporan/kir/cetak', [RoomCardController::class, 'print'])->name('inventory.reports.room-cards.print');
    // Impor aset lama (IV-2c, §6.6): inventory.items.manage di lembaga pemilik.
    Route::get('sarpras/aset/impor', [AssetImportController::class, 'index'])->name('inventory.import.index');
    Route::get('sarpras/aset/impor/template', [AssetImportController::class, 'template'])->name('inventory.import.template');
    Route::post('sarpras/aset/impor', [AssetImportController::class, 'upload'])->name('inventory.import.upload');
    Route::post('sarpras/aset/impor/simpan', [AssetImportController::class, 'save'])->name('inventory.import.save');
    Route::post('sarpras/aset/impor/batal', [AssetImportController::class, 'cancel'])->name('inventory.import.cancel');
    Route::get('sarpras/aset/{asset}', [AssetController::class, 'show'])->whereUuid('asset')->name('inventory.assets.show');
    Route::patch('sarpras/aset/{asset}', [AssetController::class, 'update'])->whereUuid('asset')->name('inventory.assets.update');
    Route::post('sarpras/aset/{asset}/koreksi-kondisi', [AssetController::class, 'correctCondition'])->whereUuid('asset')->name('inventory.assets.condition');

    // Penerimaan barang (IV-2a, §6.2).
    Route::get('sarpras/penerimaan', [ReceiptController::class, 'index'])->name('inventory.receipts.index');
    Route::get('sarpras/penerimaan/baru', [ReceiptController::class, 'create'])->name('inventory.receipts.create');
    Route::post('sarpras/penerimaan', [ReceiptController::class, 'store'])->name('inventory.receipts.store');
    Route::get('sarpras/penerimaan/{receipt}', [ReceiptController::class, 'show'])->whereUuid('receipt')->name('inventory.receipts.show');
    Route::post('sarpras/penerimaan/{receipt}/batalkan', [ReceiptController::class, 'void'])->whereUuid('receipt')->name('inventory.receipts.void');
    Route::get('sarpras/penerimaan/{receipt}/nota', [ReceiptController::class, 'file'])->whereUuid('receipt')->name('inventory.receipts.file');
    // IV-13 (§17): tautan penerimaan ↔ pengeluaran Keuangan.
    Route::get('sarpras/penerimaan/pengeluaran', [ReceiptController::class, 'expenseCandidates'])->name('inventory.receipts.expense-candidates');
    Route::post('sarpras/penerimaan/{receipt}/pengeluaran', [ReceiptController::class, 'linkExpense'])->whereUuid('receipt')->name('inventory.receipts.link-expense');
    Route::post('sarpras/penerimaan/{receipt}/lepas-pengeluaran', [ReceiptController::class, 'unlinkExpense'])->whereUuid('receipt')->name('inventory.receipts.unlink-expense');

    // Barang habis pakai (IV-4a, §8): stok & kartu stok (lihat), katalog (kelola), penerimaan ke gudang.
    Route::get('sarpras/stok', [StockController::class, 'index'])->name('inventory.stock.index');
    // Impor stok awal habis pakai (IV-16, §20): inventory.items.manage di lembaga pemilik.
    Route::get('sarpras/stok/impor', [SupplyImportController::class, 'index'])->name('inventory.supply-import.index');
    Route::get('sarpras/stok/impor/template', [SupplyImportController::class, 'template'])->name('inventory.supply-import.template');
    Route::post('sarpras/stok/impor', [SupplyImportController::class, 'upload'])->name('inventory.supply-import.upload');
    Route::post('sarpras/stok/impor/simpan', [SupplyImportController::class, 'save'])->name('inventory.supply-import.save');
    Route::post('sarpras/stok/impor/batal', [SupplyImportController::class, 'cancel'])->name('inventory.supply-import.cancel');
    Route::get('sarpras/stok/{balance}', [StockController::class, 'card'])->whereUuid('balance')->name('inventory.stock.card');
    Route::post('sarpras/stok/{balance}/minimum', [StockController::class, 'minimum'])->whereUuid('balance')->name('inventory.stock.minimum');
    Route::post('sarpras/katalog', [StockController::class, 'storeSupply'])->name('inventory.supplies.store');
    Route::patch('sarpras/katalog/{supply}', [StockController::class, 'updateSupply'])->whereUuid('supply')->name('inventory.supplies.update');
    Route::post('sarpras/katalog/{supply}/status', [StockController::class, 'supplyStatus'])->whereUuid('supply')->name('inventory.supplies.status');
    Route::get('sarpras/penerimaan/baru-habis-pakai', [ReceiptController::class, 'createSupplies'])->name('inventory.receipts.create-supplies');
    Route::post('sarpras/penerimaan/habis-pakai', [ReceiptController::class, 'storeSupplies'])->name('inventory.receipts.store-supplies');

    // IV-5a — peminjaman aset (§9)
    Route::get('sarpras/peminjaman', [LoanController::class, 'index'])->name('inventory.loans.index');
    Route::get('sarpras/peminjaman/baru', [LoanController::class, 'create'])->name('inventory.loans.create');
    Route::get('sarpras/peminjaman/calon-peminjam', [LoanController::class, 'borrowers'])->middleware('throttle:60,1')->name('inventory.loans.borrowers');
    Route::get('sarpras/peminjaman/calon-barang', [LoanController::class, 'assets'])->middleware('throttle:60,1')->name('inventory.loans.assets');
    Route::post('sarpras/peminjaman', [LoanController::class, 'store'])->name('inventory.loans.store');
    Route::get('sarpras/peminjaman/ajukan', [LoanController::class, 'requestForm'])->name('inventory.loans.requests.create');
    Route::post('sarpras/peminjaman/ajukan', [LoanController::class, 'storeRequest'])->name('inventory.loans.requests.store');
    Route::get('sarpras/peminjaman/{loan}', [LoanController::class, 'show'])->whereUuid('loan')->name('inventory.loans.show');
    Route::post('sarpras/peminjaman/{loan}/kembalikan', [LoanController::class, 'returnItems'])->whereUuid('loan')->name('inventory.loans.return');
    Route::post('sarpras/peminjaman/{loan}/serahkan', [LoanController::class, 'handOver'])->whereUuid('loan')->name('inventory.loans.hand-over');
    Route::post('sarpras/peminjaman/{loan}/tolak', [LoanController::class, 'reject'])->whereUuid('loan')->name('inventory.loans.reject');
    Route::post('sarpras/peminjaman/{loan}/batalkan', [LoanController::class, 'cancel'])->whereUuid('loan')->name('inventory.loans.cancel');

    // IV-4b — barang keluar & permintaan barang (§8.4–§8.5)
    Route::get('sarpras/keluar/baru', [IssueController::class, 'create'])->name('inventory.issues.create');
    Route::get('sarpras/keluar/calon-penerima', [IssueController::class, 'recipients'])->middleware('throttle:60,1')->name('inventory.issues.recipients');
    Route::post('sarpras/keluar', [IssueController::class, 'store'])->name('inventory.issues.store');
    Route::get('sarpras/keluar/{issue}', [IssueController::class, 'show'])->whereUuid('issue')->name('inventory.issues.show');
    Route::post('sarpras/keluar/{issue}/batalkan', [IssueController::class, 'void'])->whereUuid('issue')->name('inventory.issues.void');
    Route::get('sarpras/permintaan/{supplyRequest}', [SupplyRequestController::class, 'show'])->whereUuid('supplyRequest')->name('inventory.requests.show');
    Route::post('sarpras/permintaan/{supplyRequest}/serahkan', [SupplyRequestController::class, 'fulfill'])->whereUuid('supplyRequest')->name('inventory.requests.fulfill');
    Route::post('sarpras/permintaan/{supplyRequest}/tolak', [SupplyRequestController::class, 'reject'])->whereUuid('supplyRequest')->name('inventory.requests.reject');
    Route::get('permintaan-barang', [MySupplyRequestController::class, 'index'])->name('inventory.my-requests.index');
    Route::get('permintaan-barang/baru', [MySupplyRequestController::class, 'create'])->name('inventory.my-requests.create');
    Route::post('permintaan-barang', [MySupplyRequestController::class, 'store'])->name('inventory.my-requests.store');
    Route::get('permintaan-barang/{supplyRequest}', [MySupplyRequestController::class, 'show'])->whereUuid('supplyRequest')->name('inventory.my-requests.show');
    Route::post('permintaan-barang/{supplyRequest}/batalkan', [MySupplyRequestController::class, 'cancel'])->whereUuid('supplyRequest')->name('inventory.my-requests.cancel');

    // IV-6a — laporan kerusakan (§10.1, §10.3–10.4). Pelapor: Untuk saya; petugas: Sarpras → Kerusakan & perawatan.
    Route::get('lapor-kerusakan', [MyDamageReportController::class, 'index'])->name('inventory.my-damage.index');
    Route::get('lapor-kerusakan/baru', [MyDamageReportController::class, 'create'])->name('inventory.my-damage.create');
    Route::get('lapor-kerusakan/calon-barang', [MyDamageReportController::class, 'candidates'])->middleware('throttle:60,1')->name('inventory.my-damage.candidates');
    Route::post('lapor-kerusakan', [MyDamageReportController::class, 'store'])->middleware('throttle:20,1')->name('inventory.my-damage.store');
    Route::get('lapor-kerusakan/{report}', [MyDamageReportController::class, 'show'])->whereUuid('report')->name('inventory.my-damage.show');
    Route::post('lapor-kerusakan/{report}/batalkan', [MyDamageReportController::class, 'cancel'])->whereUuid('report')->name('inventory.my-damage.cancel');
    Route::get('sarpras/kerusakan', [DamageReportController::class, 'index'])->name('inventory.damage.index');
    Route::get('sarpras/kerusakan/{report}', [DamageReportController::class, 'show'])->whereUuid('report')->name('inventory.damage.show');
    Route::post('sarpras/kerusakan/{report}/terima', [DamageReportController::class, 'accept'])->whereUuid('report')->name('inventory.damage.accept');
    Route::post('sarpras/kerusakan/{report}/tolak', [DamageReportController::class, 'reject'])->whereUuid('report')->name('inventory.damage.reject');
    Route::get('sarpras/kerusakan/{report}/foto/{photo}', [DamageReportController::class, 'photo'])->whereUuid('report')->whereUuid('photo')->middleware('throttle:300,1')->name('inventory.damage.photo');

    // IV-6b — perawatan / servis (§10.2–10.4).
    Route::get('sarpras/perawatan/baru', [MaintenanceController::class, 'create'])->name('inventory.maintenance.create');
    Route::post('sarpras/perawatan', [MaintenanceController::class, 'store'])->name('inventory.maintenance.store');
    Route::get('sarpras/perawatan/{maintenance}', [MaintenanceController::class, 'show'])->whereUuid('maintenance')->name('inventory.maintenance.show');
    Route::post('sarpras/perawatan/{maintenance}/selesai', [MaintenanceController::class, 'finish'])->whereUuid('maintenance')->name('inventory.maintenance.finish');
    Route::post('sarpras/perawatan/{maintenance}/batalkan', [MaintenanceController::class, 'cancel'])->whereUuid('maintenance')->name('inventory.maintenance.cancel');
    Route::get('sarpras/perawatan/{maintenance}/nota', [MaintenanceController::class, 'invoice'])->whereUuid('maintenance')->name('inventory.maintenance.invoice');

    // IV-7a — penghapusan aset (§11).
    Route::get('sarpras/penghapusan', [WriteoffController::class, 'index'])->name('inventory.writeoffs.index');
    Route::get('sarpras/penghapusan/ajukan', [WriteoffController::class, 'create'])->name('inventory.writeoffs.create');
    Route::get('sarpras/penghapusan/calon-barang', [WriteoffController::class, 'assets'])->middleware('throttle:60,1')->name('inventory.writeoffs.assets');
    Route::post('sarpras/penghapusan', [WriteoffController::class, 'store'])->name('inventory.writeoffs.store');
    Route::get('sarpras/penghapusan/{writeoff}', [WriteoffController::class, 'show'])->whereUuid('writeoff')->name('inventory.writeoffs.show');
    Route::post('sarpras/penghapusan/{writeoff}/setujui', [WriteoffController::class, 'approve'])->whereUuid('writeoff')->name('inventory.writeoffs.approve');
    Route::post('sarpras/penghapusan/{writeoff}/tolak', [WriteoffController::class, 'reject'])->whereUuid('writeoff')->name('inventory.writeoffs.reject');
    Route::post('sarpras/penghapusan/{writeoff}/batalkan', [WriteoffController::class, 'cancel'])->whereUuid('writeoff')->name('inventory.writeoffs.cancel');
    // IV-7b — lampiran, berita acara cetak, pengaturan batas.
    Route::get('sarpras/penghapusan/{writeoff}/lampiran/{file}', [WriteoffController::class, 'file'])->whereUuid('writeoff')->whereUuid('file')->middleware('throttle:300,1')->name('inventory.writeoffs.file');
    Route::get('sarpras/penghapusan/{writeoff}/berita-acara', [WriteoffController::class, 'report'])->whereUuid('writeoff')->name('inventory.writeoffs.report');
    Route::get('sarpras/pengaturan', [InventorySettingsController::class, 'index'])->name('inventory.settings.index');
    Route::post('sarpras/pengaturan/batas-penghapusan', [InventorySettingsController::class, 'setWriteoffLimit'])->name('inventory.settings.writeoff-limit');
    // IV-17a — sumber dana aset (§21.2) & identitas cetak per lembaga (§21.3).
    Route::post('sarpras/pengaturan/sumber-dana', [InventorySettingsController::class, 'storeFundSource'])->name('inventory.fund-sources.store');
    Route::post('sarpras/pengaturan/sumber-dana/isi-contoh', [InventorySettingsController::class, 'fillFundSources'])->name('inventory.fund-sources.fill');
    Route::put('sarpras/pengaturan/sumber-dana/{fundSource}', [InventorySettingsController::class, 'updateFundSource'])->whereUuid('fundSource')->name('inventory.fund-sources.update');
    Route::post('sarpras/pengaturan/sumber-dana/{fundSource}/status', [InventorySettingsController::class, 'toggleFundSource'])->whereUuid('fundSource')->name('inventory.fund-sources.toggle');
    Route::delete('sarpras/pengaturan/sumber-dana/{fundSource}', [InventorySettingsController::class, 'destroyFundSource'])->whereUuid('fundSource')->name('inventory.fund-sources.destroy');
    Route::post('sarpras/pengaturan/identitas-cetak', [InventorySettingsController::class, 'savePrintProfile'])->name('inventory.print-profile.save');

    // IV-8a — stok opname aset tetap (§12).
    Route::get('sarpras/opname', [StocktakeController::class, 'index'])->name('inventory.stocktakes.index');
    Route::get('sarpras/opname/buat', [StocktakeController::class, 'create'])->name('inventory.stocktakes.create');
    Route::get('sarpras/opname/ruangan', [StocktakeController::class, 'rooms'])->name('inventory.stocktakes.rooms');
    Route::post('sarpras/opname', [StocktakeController::class, 'store'])->name('inventory.stocktakes.store');
    Route::get('sarpras/opname/{stocktake}', [StocktakeController::class, 'show'])->whereUuid('stocktake')->name('inventory.stocktakes.show');
    Route::get('sarpras/opname/{stocktake}/cari', [StocktakeController::class, 'search'])->whereUuid('stocktake')->middleware('throttle:120,1')->name('inventory.stocktakes.search');
    Route::get('sarpras/opname/{stocktake}/ruang/{room}', [StocktakeController::class, 'sheet'])->whereUuid('stocktake')->name('inventory.stocktakes.sheet');
    Route::post('sarpras/opname/{stocktake}/ruang/{room}/barang/{item}', [StocktakeController::class, 'record'])->whereUuid('stocktake')->middleware('throttle:600,1')->name('inventory.stocktakes.record');
    Route::post('sarpras/opname/{stocktake}/ruang/{room}/pindai', [StocktakeController::class, 'scan'])->whereUuid('stocktake')->middleware('throttle:600,1')->name('inventory.stocktakes.scan');
    Route::post('sarpras/opname/{stocktake}/ruang/{room}/selesai', [StocktakeController::class, 'roomDone'])->whereUuid('stocktake')->name('inventory.stocktakes.room-done');
    Route::post('sarpras/opname/{stocktake}/tutup', [StocktakeController::class, 'close'])->whereUuid('stocktake')->name('inventory.stocktakes.close');
    Route::post('sarpras/opname/{stocktake}/batalkan', [StocktakeController::class, 'cancel'])->whereUuid('stocktake')->name('inventory.stocktakes.cancel');

    // IV-11 — hitung stok barang habis pakai per gudang (§15).
    Route::post('sarpras/hitung-stok', [SupplyCountController::class, 'store'])->name('inventory.supply-counts.store');
    Route::get('sarpras/hitung-stok/{count}', [SupplyCountController::class, 'show'])->whereUuid('count')->name('inventory.supply-counts.show');
    Route::get('sarpras/hitung-stok/{count}/lembar', [SupplyCountController::class, 'sheet'])->whereUuid('count')->name('inventory.supply-counts.sheet');
    Route::post('sarpras/hitung-stok/{count}/barang/{item}', [SupplyCountController::class, 'record'])->whereUuid('count')->middleware('throttle:600,1')->name('inventory.supply-counts.record');
    Route::post('sarpras/hitung-stok/{count}/tambah', [SupplyCountController::class, 'add'])->whereUuid('count')->name('inventory.supply-counts.add');
    Route::post('sarpras/hitung-stok/{count}/selesai', [SupplyCountController::class, 'toggleDone'])->whereUuid('count')->name('inventory.supply-counts.done');
    Route::post('sarpras/hitung-stok/{count}/tutup', [SupplyCountController::class, 'close'])->whereUuid('count')->name('inventory.supply-counts.close');
    Route::post('sarpras/hitung-stok/{count}/batalkan', [SupplyCountController::class, 'cancel'])->whereUuid('count')->name('inventory.supply-counts.cancel');

    // Mutasi lokasi (IV-3, §7): kelola = inventory.items.manage di lembaga pemilik setiap barang.
    Route::get('sarpras/mutasi', [TransferController::class, 'index'])->name('inventory.transfers.index');
    Route::post('sarpras/mutasi', [TransferController::class, 'store'])->name('inventory.transfers.store');
    Route::get('sarpras/mutasi/{transfer}', [TransferController::class, 'show'])->whereUuid('transfer')->name('inventory.transfers.show');
    Route::get('sarpras/mutasi/{transfer}/berita-acara', [TransferController::class, 'report'])->whereUuid('transfer')->name('inventory.transfers.report');
    Route::post('sarpras/aset/{asset}/pindahkan', [TransferController::class, 'storeOne'])->whereUuid('asset')->name('inventory.assets.move');
    Route::post('sarpras/aset/{asset}/penyusutan', [AssetController::class, 'depreciation'])->whereUuid('asset')->name('inventory.assets.depreciation');

    // Pindah kepemilikan antar lembaga (IV-12a, §16): ajukan/batalkan di lembaga asal, terima/tolak di lembaga tujuan.
    Route::post('sarpras/mutasi/kepemilikan', [OwnershipTransferController::class, 'store'])->name('inventory.ownership-transfers.store');
    Route::get('sarpras/mutasi/kepemilikan/{transfer}', [OwnershipTransferController::class, 'show'])->whereUuid('transfer')->name('inventory.ownership-transfers.show');
    Route::post('sarpras/mutasi/kepemilikan/{transfer}/terima', [OwnershipTransferController::class, 'accept'])->whereUuid('transfer')->name('inventory.ownership-transfers.accept');
    Route::post('sarpras/mutasi/kepemilikan/{transfer}/tolak', [OwnershipTransferController::class, 'reject'])->whereUuid('transfer')->name('inventory.ownership-transfers.reject');
    Route::post('sarpras/mutasi/kepemilikan/{transfer}/batalkan', [OwnershipTransferController::class, 'cancel'])->whereUuid('transfer')->name('inventory.ownership-transfers.cancel');
    // IV-12b (§16.3): berita acara serah terima & mutasi ruangan.
    Route::get('sarpras/mutasi/kepemilikan/{transfer}/berita-acara', [OwnershipTransferController::class, 'report'])->whereUuid('transfer')->name('inventory.ownership-transfers.report');

    // Label QR (IV-2b, §6.5): cetak = inventory.items.manage di lembaga pemilik (disaring per aset).
    Route::post('sarpras/label/cetak', [AssetLabelController::class, 'print'])->name('inventory.labels.print');
});

// Gambar QR label untuk halaman cetak: hanya mengubah alamat cek publik menjadi gambar (pola kartu identitas).
Route::get('sarpras/label/qr/{token}', [AssetLabelController::class, 'qr'])
    ->where('token', VerificationLinks::TOKEN_PATTERN)
    ->middleware(['auth', 'throttle:3000,1'])
    ->name('inventory.labels.qr');

// Cek aset dari QR label (IV-2b, §6.5): terbuka tanpa login, isi minimal.
Route::get('cek/aset/{token}', [AssetLabelController::class, 'verify'])
    ->where('token', VerificationLinks::TOKEN_PATTERN)
    ->middleware('throttle:30,1')
    ->name('inventory.assets.verify');
