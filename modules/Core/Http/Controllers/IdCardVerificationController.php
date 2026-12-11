<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Modules\Core\Application\IdCard\IdCards;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman cek keaslian kartu identitas dari QR (PRD-012 KT-2 §4.5). Terbuka tanpa login, isi minimal; kode tidak
 * dikenal → 404 dengan pesan ramah. Tidak diindeks mesin pencari, tidak disimpan cache.
 */
final class IdCardVerificationController
{
    public function __invoke(Request $request, string $token, IdCards $cards): Response
    {
        $card = $cards->verify($token);

        $response = Inertia::render('public/verify-card', ['card' => $card])->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $card === null ? $response->setStatusCode(HttpResponse::HTTP_NOT_FOUND) : $response;
    }
}
