<?php

namespace Modules\Partner\Http\Controllers\Concerns;

use Modules\Finance\Contracts\LinkedExpenses;
use Modules\Partner\Domain\Settlement\Settlement;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Unduh bukti bayar penarikan (PRD-015 §7.2 butir 5, MT-6). Pemanggil sudah memeriksa haknya atas penarikan itu. */
trait SendsPaymentProof
{
    private function proofResponse(LinkedExpenses $expenses, Settlement $settlement): BinaryFileResponse
    {
        $file = $expenses->proof($settlement->tenant_id, LinkedExpenses::SOURCE_PARTNER, $settlement->id) ?? abort(404);

        // Nama asli dari HP petugas tidak ikut keluar.
        return response()->download($file['path'], "Bukti {$settlement->number}.".pathinfo($file['path'], PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }
}
