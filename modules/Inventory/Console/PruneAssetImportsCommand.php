<?php

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Application\Import\PendingAssetImport;

/**
 * Hapus file impor aset yang tertinggal lebih dari 24 jam (PRD-013 §6.6). Dijadwalkan tiap jam.
 */
final class PruneAssetImportsCommand extends Command
{
    protected $signature = 'inventory:prune-imports';

    protected $description = 'Hapus file impor aset sementara yang lebih dari 24 jam';

    public function handle(PendingAssetImport $store): int
    {
        $this->info("File impor aset terhapus: {$store->prune()}");

        return self::SUCCESS;
    }
}
