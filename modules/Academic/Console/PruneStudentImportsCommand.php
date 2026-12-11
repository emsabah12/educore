<?php

namespace Modules\Academic\Console;

use Illuminate\Console\Command;
use Modules\Academic\Application\Import\PendingStudentImport;
use Modules\Academic\Application\Import\Setup\PendingSetupImport;

/**
 * Menghapus file impor siswa dan impor data awal akademik (kelas, mapel, …; PRD-002 §26) yang tertinggal (diunggah tetapi tidak disimpan/dibatalkan) lebih dari
 * 24 jam (PRD-002 AC-1e). Dijadwalkan tiap jam oleh AcademicServiceProvider.
 */
final class PruneStudentImportsCommand extends Command
{
    protected $signature = 'academic:prune-imports';

    protected $description = 'Hapus file impor akademik sementara (siswa, kelas, mapel, …) yang lebih tua dari 24 jam';

    public function handle(PendingStudentImport $store, PendingSetupImport $setup): int
    {
        $deleted = $store->prune() + $setup->prune();

        $this->components->info("{$deleted} file impor akademik sementara dihapus.");

        return self::SUCCESS;
    }
}
