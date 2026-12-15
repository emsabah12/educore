<?php

namespace Modules\Finance\Console;

use Illuminate\Console\Command;
use Modules\Finance\Application\Import\PendingPaymentImport;

/**
 * Hapus file impor pembayaran yang tertinggal lebih dari 24 jam (PRD-003 §22.1). Dijadwalkan tiap jam.
 */
final class PrunePaymentImportsCommand extends Command
{
    protected $signature = 'finance:prune-imports';

    protected $description = 'Hapus file impor pembayaran sementara yang lebih dari 24 jam';

    public function handle(PendingPaymentImport $store): int
    {
        $this->info("File impor pembayaran terhapus: {$store->prune()}");

        return self::SUCCESS;
    }
}
