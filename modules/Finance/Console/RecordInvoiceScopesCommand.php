<?php

namespace Modules\Finance\Console;

use Illuminate\Console\Command;
use Modules\Finance\Application\Invoice\InvoiceScopes;

/**
 * Isi lingkup (sekolah/kelas, asrama/kamar) tagihan yang terbit sebelum FN-10b (PRD-003 §25.4). Dijalankan sekali
 * sesudah migrasi; aman diulang (tagihan yang sudah direkam dilewati).
 */
final class RecordInvoiceScopesCommand extends Command
{
    protected $signature = 'finance:record-invoice-scopes';

    protected $description = 'Rekam sekolah/kelas & asrama/kamar pada tagihan lama yang belum direkam';

    public function handle(InvoiceScopes $scopes): int
    {
        $total = $scopes->recordPending(1000, function (int $done): void {
            $this->line("… {$done} tagihan");
        });

        $this->info("Lingkup tagihan direkam: {$total} tagihan.");

        return self::SUCCESS;
    }
}
