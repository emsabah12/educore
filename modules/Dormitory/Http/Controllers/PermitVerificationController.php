<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Modules\Dormitory\Application\Permit\PermitLetters;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman cek keaslian surat izin santri dari QR (PRD-010 DM-9b). Terbuka tanpa login (dipindai petugas gerbang);
 * isi minimal (lihat PermitLetters::verify). Kode tak dikenal → 404 ramah. Tidak diindeks, tidak disimpan cache.
 */
final class PermitVerificationController
{
    public function __invoke(Request $request, string $token, PermitLetters $letters): Response
    {
        $permit = $letters->verify($token);

        $response = Inertia::render('public/verify-permit', ['permit' => $permit])->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $permit === null ? $response->setStatusCode(HttpResponse::HTTP_NOT_FOUND) : $response;
    }
}
