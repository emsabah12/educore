<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hapus catatan pesan WhatsApp yang lebih dari 180 hari (berisi nama santri di parameter) — PRD-010 DM-16.
 */
final class PruneWhatsAppMessagesCommand extends Command
{
    protected $signature = 'notifications:prune-whatsapp';

    protected $description = 'Hapus catatan pesan WhatsApp yang lebih dari 180 hari.';

    public function handle(): int
    {
        $deleted = DB::table('whatsapp_messages')->where('created_at', '<', now()->subDays(180))->delete();
        $this->info("{$deleted} catatan pesan WhatsApp dihapus.");

        return self::SUCCESS;
    }
}
