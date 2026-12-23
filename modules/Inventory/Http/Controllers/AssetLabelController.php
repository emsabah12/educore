<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Inventory\Application\Asset\AssetLabels;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;
use Symfony\Component\HttpFoundation\Response;

/**
 * Label QR aset (PRD-013 §6.5, IV-2b): halaman cetak (form POST ke tab baru dari daftar aset, detail aset, detail
 * penerimaan), gambar QR, dan halaman cek publik `/cek/aset/{kode}`.
 */
final class AssetLabelController
{
    use HandlesInventoryActions;

    public function __construct(private readonly AssetLabels $labels) {}

    public function print(Request $request): Response
    {
        $request->validate([
            'aset' => ['required', 'array', 'min:1', 'max:'.AssetLabels::MAX_LABELS],
            'aset.*' => ['string'],
            'kembali' => ['nullable', 'string', 'max:200'],
        ], [
            'aset.required' => 'Pilih minimal satu aset.',
            'aset.max' => 'Paling banyak '.AssetLabels::MAX_LABELS.' label sekali cetak.',
        ]);

        $ids = array_values(array_filter((array) $request->input('aset'), 'is_string'));
        $result = $this->labels->forPrint($this->tenantId(), $ids);

        if ($result['labels'] === []) {
            abort(404);
        }

        $this->labels->recordPrinted($this->tenantId(), array_column($result['labels'], 'id'));

        return Inertia::render('print/asset-labels', [
            'labels' => $result['labels'],
            'skipped' => $result['skipped'],
            'backUrl' => self::backUrl($request->input('kembali')),
        ])->toResponse($request);
    }

    /** Gambar QR untuk halaman cetak: hanya mengubah alamat cek publik menjadi gambar (pola kartu identitas). */
    public function qr(string $token): Response
    {
        $svg = base64_decode(substr(VerificationLinks::qrDataUri(AssetLabels::verifyUrl($token)), strlen('data:image/svg+xml;base64,')));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=604800, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Halaman cek publik dari QR: tanpa login, isi minimal, tidak diindeks. Kode tak dikenal → 404 ramah. */
    public function verify(Request $request, string $token): Response
    {
        $asset = $this->labels->verify($token);

        // IV-6a (§10.4): pengguna yang sudah masuk mendapat tombol Laporkan kerusakan; hak melapor dicek di halaman
        // tujuan, jadi halaman publik ini tidak menampilkan data tambahan apa pun.
        $response = Inertia::render('public/verify-asset', [
            'asset' => $asset,
            'reportUrl' => $asset !== null && $asset['active'] && $request->user() !== null ? '/lapor-kerusakan/baru?token='.$token : null,
        ])->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $asset === null ? $response->setStatusCode(HttpResponse::HTTP_NOT_FOUND) : $response;
    }

    /** Tautan kembali hanya ke halaman Sarpras di aplikasi ini (bukan alamat luar). */
    private static function backUrl(mixed $value): string
    {
        return is_string($value) && preg_match('#^/sarpras/[A-Za-z0-9/_\-?=&%.+]*$#', $value) === 1 ? $value : '/sarpras/aset';
    }
}
