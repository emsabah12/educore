<?php

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Notification\InventoryEmails;

/**
 * Email "peminjaman aset terlambat" (PRD-013 §9.5, OD-IV-27), sekali per peminjaman. Dijadwalkan tiap pagi.
 */
final class NotifyLateLoansCommand extends Command
{
    protected $signature = 'inventory:notify-late-loans';

    protected $description = 'Kirim email peminjaman aset yang lewat batas kembali (sekali per peminjaman).';

    public function handle(InventoryEmails $emails): int
    {
        $count = $emails->lateLoans(BusinessClock::todayString());
        $this->info("{$count} peminjaman terlambat diberitahukan.");

        return self::SUCCESS;
    }
}
