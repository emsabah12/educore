<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Modules\Core\Application\IdCard\IdCards;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Core\Http\Controllers\AuditLogController;
use Modules\Core\Http\Controllers\EmailNotificationSettingsController;
use Modules\Core\Http\Controllers\IdCardVerificationController;
use Modules\Core\Http\Controllers\KapsoWebhookController;
use Modules\Core\Http\Controllers\KioskController;
use Modules\Core\Http\Controllers\LoginAccountController;
use Modules\Core\Http\Controllers\MemberAccessController;
use Modules\Core\Http\Controllers\NotificationController;
use Modules\Core\Http\Controllers\OrganizationController;
use Modules\Core\Http\Controllers\PasswordChangeController;
use Modules\Core\Http\Controllers\PlatformController;
use Modules\Core\Http\Controllers\PushDeviceController;
use Modules\Core\Http\Controllers\WahaWebhookController;
use Modules\Core\Http\Controllers\WhatsAppMonitorController;
use Modules\Core\Http\Controllers\WorkContextController;

/*
 * Route web modul Core. Dimuat oleh ModuleServiceProvider dengan middleware group "web".
 *
 * Kelompok pertama sengaja TIDAK memakai `work.context`, karena justru dipakai untuk
 * membentuk konteks kerja. Halaman kerja di dalam yayasan WAJIB memakai `work.context`.
 */
Route::middleware(['auth'])->group(function () {
    Route::get('konteks/yayasan', [WorkContextController::class, 'editTenant'])->name('context.tenant.edit');
    Route::post('konteks/yayasan', [WorkContextController::class, 'updateTenant'])->name('context.tenant.update');

    Route::get('konteks/lembaga', [WorkContextController::class, 'editWorkspace'])->name('context.workspace.edit');
    Route::post('konteks/lembaga', [WorkContextController::class, 'updateWorkspace'])->name('context.workspace.update');

    Route::get('belum-terdaftar', [WorkContextController::class, 'unregistered'])->name('context.unregistered');

    Route::get('platform', [PlatformController::class, 'index'])->name('platform.home');

    // Wajib ganti kata sandi sementara (PRD-000 §4.7 F5a); dijaga middleware EnsureAccountUsable.
    Route::get('akun/ganti-sandi', [PasswordChangeController::class, 'edit'])->name('password.force.edit');
    Route::put('akun/ganti-sandi', [PasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.force.update');
});

// Halaman kerja di dalam yayasan: pohon lembaga (PRD-000 §4.6) dan log audit (OD-17).
Route::middleware(['auth', 'work.context'])->group(function () {
    // Notifikasi email (PRD-010 DM-15), di kelompok Pengaturan akun.
    Route::get('settings/notifikasi', [EmailNotificationSettingsController::class, 'edit'])->name('email-notifications.edit');
    Route::post('settings/notifikasi', [EmailNotificationSettingsController::class, 'update'])->name('email-notifications.update');
    Route::post('settings/notifikasi/whatsapp', [EmailNotificationSettingsController::class, 'whatsapp'])->name('email-notifications.whatsapp');
    // Push per perangkat (PRD-016 NT-1).
    Route::post('settings/notifikasi/perangkat', [PushDeviceController::class, 'store'])->middleware('throttle:20,1,push-aktif')->name('push-devices.store');
    Route::post('settings/notifikasi/perangkat/uji', [PushDeviceController::class, 'test'])->middleware('throttle:6,1,push-uji')->name('push-devices.test');
    Route::post('settings/notifikasi/perangkat/{device}/matikan', [PushDeviceController::class, 'destroy'])->whereUuid('device')->name('push-devices.destroy');
    // Kotak notifikasi, ikon lonceng (PRD-016 OD-NT-03).
    Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifikasi/{notification}/buka', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
    // Pemantauan WhatsApp (PRD-010 DM-16b), Admin Yayasan.
    Route::get('pemantauan-whatsapp', [WhatsAppMonitorController::class, 'index'])->name('core.whatsapp.index');
    Route::post('pemantauan-whatsapp/batas', [WhatsAppMonitorController::class, 'updateLimit'])->name('core.whatsapp.limit');
    Route::post('pemantauan-whatsapp/batas-harian', [WhatsAppMonitorController::class, 'updateDailyLimit'])->name('core.whatsapp.daily-limit');
    Route::post('pemantauan-whatsapp/{message}/kirim-ulang', [WhatsAppMonitorController::class, 'resend'])->whereUuid('message')->name('core.whatsapp.resend');

    Route::get('lembaga', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('lembaga', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::patch('lembaga/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
    Route::patch('lembaga/{organization}/data-resmi', [OrganizationController::class, 'details'])->name('organizations.details');
    Route::patch('lembaga/{organization}/induk', [OrganizationController::class, 'move'])->name('organizations.move');
    Route::post('lembaga/{organization}/nonaktifkan', [OrganizationController::class, 'deactivate'])->name('organizations.deactivate');
    Route::post('lembaga/{organization}/aktifkan', [OrganizationController::class, 'activate'])->name('organizations.activate');

    // Log audit baca-saja (OD-17).
    Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');

    // Kelola akun login anggota, dari detail pegawai (PRD-000 §4.7 F5a). Hanya Admin Yayasan.
    Route::post('akses/anggota/{membership}/akun', [LoginAccountController::class, 'store'])
        ->whereUuid('membership')->name('access.accounts.store');
    Route::post('akses/anggota/{membership}/akun/atur-ulang-sandi', [LoginAccountController::class, 'resetPassword'])
        ->whereUuid('membership')->name('access.accounts.reset');
    Route::post('akses/anggota/{membership}/akun/nonaktifkan', [LoginAccountController::class, 'deactivate'])
        ->whereUuid('membership')->name('access.accounts.deactivate');
    Route::post('akses/anggota/{membership}/akun/aktifkan', [LoginAccountController::class, 'activate'])
        ->whereUuid('membership')->name('access.accounts.activate');

    // Penugasan & role tingkat Yayasan (PRD-000 §4.7 F5b). Hanya Admin Yayasan.
    Route::post('akses/anggota/{membership}/role-yayasan', [MemberAccessController::class, 'grantTenantRole'])
        ->whereUuid('membership')->name('access.tenant-roles.store');
    Route::post('akses/anggota/{membership}/role-yayasan/cabut', [MemberAccessController::class, 'revokeTenantRole'])
        ->whereUuid('membership')->name('access.tenant-roles.revoke');
    Route::post('akses/anggota/{membership}/penugasan', [MemberAccessController::class, 'storeAssignment'])
        ->whereUuid('membership')->name('access.assignments.store');
    Route::post('akses/anggota/{membership}/penugasan/{assignment}/cabut', [MemberAccessController::class, 'revokeAssignment'])
        ->whereUuid(['membership', 'assignment'])->name('access.assignments.revoke');
});

// Kios presensi tap kartu (PRD-009; asal HR-11b): tanpa login; perangkat dikenali dari cookie rahasia (OD-HR-31).
Route::get('kios-presensi', [KioskController::class, 'show'])->name('kiosk.show');
Route::post('kios-presensi/aktivasi', [KioskController::class, 'activate'])->middleware('throttle:10,1')->name('kiosk.activate');
// Tanpa CSRF: kios menyala berhari-hari (sesi bisa habis); cookie perangkat SameSite=Strict + wajib sah (lihat KioskController).
Route::post('kios-presensi/tap', [KioskController::class, 'tap'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:120,1')
    ->name('kiosk.tap');

// Webhook Kapso (PRD-010 DM-16): status pesan WhatsApp & balasan BERHENTI. Tanpa login & CSRF; tanda tangan HMAC.
Route::post('webhook/kapso', KapsoWebhookController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:300,1')
    ->name('core.kapso.webhook');

// Webhook WAHA (PRD-010 DM-17): status pesan WA Web & balasan BERHENTI. Tanpa login & CSRF; HMAC SHA512.
Route::post('webhook/waha', WahaWebhookController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:300,1')
    ->name('core.waha.webhook');

// Cek keaslian kartu identitas dari QR (PRD-012 KT-2): terbuka tanpa login, isi minimal.
Route::get('cek-kartu/{token}', IdCardVerificationController::class)
    ->where('token', VerificationLinks::TOKEN_PATTERN)
    ->middleware('throttle:30,1')
    ->name('id-cards.verify');

// Gambar QR kartu identitas untuk halaman cetak (PRD-012 KT-2): hanya mengubah alamat cek menjadi gambar.
Route::get('kartu/qr/{token}', function (string $token) {
    return response(base64_decode(substr(VerificationLinks::qrDataUri(IdCards::verifyUrl($token)), strlen('data:image/svg+xml;base64,'))), 200, [
        'Content-Type' => 'image/svg+xml',
        'Cache-Control' => 'private, max-age=604800, immutable',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('token', VerificationLinks::TOKEN_PATTERN)->middleware(['auth', 'throttle:3000,1'])->name('id-cards.qr');
