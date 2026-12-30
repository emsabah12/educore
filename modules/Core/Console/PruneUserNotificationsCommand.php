<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hapus isi kotak notifikasi yang lebih dari 180 hari (memuat nama santri), sama dengan catatan WhatsApp — PRD-016.
 */
final class PruneUserNotificationsCommand extends Command
{
    protected $signature = 'notifications:prune-inbox';

    protected $description = 'Hapus notifikasi di kotak notifikasi yang lebih dari 180 hari.';

    public function handle(): int
    {
        $deleted = DB::table('user_notifications')->where('created_at', '<', now()->subDays(180))->delete();
        $this->info("{$deleted} notifikasi lama dihapus.");

        return self::SUCCESS;
    }
}
