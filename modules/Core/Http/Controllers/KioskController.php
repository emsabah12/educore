<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\Core\Support\BusinessClock;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Halaman kios presensi tap kartu (PRD-009; asal PRD-001 §22.2 HR-11b) — tanpa login (OD-HR-31). Satu kios melayani
 * pegawai, siswa (mode SEKOLAH) atau santri satu asrama (mode ASRAMA).
 *
 * - `GET /kios-presensi`: perangkat dikenali dari cookie `educore_kiosk` (token acak; hanya hash-nya di database).
 *   Belum/tidak lagi terdaftar → formulir kode aktivasi.
 * - `POST /kios-presensi/aktivasi`: tukar kode sekali pakai dengan cookie (httpOnly, SameSite=Strict, ±5 tahun).
 * - `POST /kios-presensi/tap` (JSON): nomor chip dari pembaca kartu. Tanpa token CSRF agar kios yang menyala
 *   berhari-hari tidak terkena "sesi kedaluwarsa"; aman karena cookie perangkat SameSite=Strict tidak terkirim dari
 *   situs lain, dan tanpa cookie yang sah permintaan ditolak 401.
 */
final class KioskController
{
    public const COOKIE = 'educore_kiosk';

    private const COOKIE_MINUTES = 60 * 24 * 365 * 5;

    public function show(Request $request, AttendanceKiosks $kiosks): Response
    {
        $token = $request->cookie(self::COOKIE);
        $kiosk = $kiosks->fromToken(is_string($token) ? $token : null);

        if ($kiosk === null) {
            return Inertia::render('public/kiosk-activate', [
                // Pernah terdaftar tetapi dicabut / dibuatkan kode baru.
                'disconnected' => is_string($token) && $token !== '',
            ]);
        }

        return Inertia::render('kiosk/attendance', [
            'kiosk' => ['name' => $kiosk['name'], 'organization' => $kiosk['organization']],
            'serverTime' => now(BusinessClock::timezone())->toIso8601String(),
            'timezone' => BusinessClock::timezone(),
        ]);
    }

    public function activate(Request $request, AttendanceKiosks $kiosks): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Masukkan kode aktivasi dari petugas presensi.']);

        try {
            $token = $kiosks->activate($request->string('code')->value());
        } catch (AttendanceCardException $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        return redirect()->route('kiosk.show')->withCookie(new Cookie(
            self::COOKIE,
            $token,
            now()->addMinutes(self::COOKIE_MINUTES),
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_STRICT,
        ));
    }

    public function tap(Request $request, AttendanceKiosks $kiosks): JsonResponse
    {
        $token = $request->cookie(self::COOKIE);
        $kiosk = $kiosks->fromToken(is_string($token) ? $token : null);

        if ($kiosk === null) {
            return response()->json(['result' => 'PERANGKAT', 'message' => 'Perangkat ini belum/tidak lagi terdaftar. Muat ulang halaman.'], 401);
        }

        $uid = $request->input('uid');

        if (! is_string($uid) || strlen($uid) > 64) {
            return response()->json(['result' => 'TIDAK_DIKENAL', 'name' => null, 'time' => null, 'late' => 0, 'early' => 0, 'message' => 'Kartu tidak terbaca. Tempelkan sekali lagi.']);
        }

        return response()->json($kiosks->tap($kiosk, $uid));
    }
}
