<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Modules\Finance\Application\Verification\DocumentVerification;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman cek keaslian kuitansi / slip tabungan dari QR (UX-4a). Terbuka tanpa login; isi minimal (lihat
 * DocumentVerification). Kode yang tidak dikenal → 404 dengan pesan ramah. Tidak diindeks mesin pencari.
 */
final class DocumentVerificationController
{
    public function __invoke(Request $request, string $token, DocumentVerification $verification): Response
    {
        $document = $verification->find($token);

        $response = Inertia::render('public/verify-document', ['document' => $document])
            ->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $document === null ? $response->setStatusCode(HttpResponse::HTTP_NOT_FOUND) : $response;
    }
}
