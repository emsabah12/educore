<?php

namespace Modules\Laundry\Console;

use Illuminate\Console\Command;
use Modules\Laundry\Application\Import\PendingParticipantImport;

/**
 * Menghapus file impor peserta sementara yang lebih tua dari 24 jam. Dijadwalkan tiap jam oleh LaundryServiceProvider.
 */
final class PruneParticipantImportsCommand extends Command
{
    protected $signature = 'laundry:prune-imports';

    protected $description = 'Hapus file impor peserta laundry sementara yang lebih tua dari 24 jam';

    public function handle(PendingParticipantImport $store): int
    {
        $deleted = $store->prune();
        $this->components->info("{$deleted} file impor peserta laundry sementara dihapus.");

        return self::SUCCESS;
    }
}
