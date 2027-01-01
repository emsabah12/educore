<?php

namespace Modules\Partner\Console;

use Illuminate\Console\Command;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Application\Settlement\ManageSettlements;

/**
 * Ingatkan mitra yang belum mengonfirmasi uang penarikannya (PRD-015 §7.2 butir 6, MT-6). Dijadwalkan tiap pagi.
 */
final class RemindReceiptsCommand extends Command
{
    protected $signature = 'partner:remind-receipts';

    protected $description = 'Ingatkan mitra yang belum mengonfirmasi uang penarikan 3 hari sesudah dibayar (sekali per pembayaran).';

    public function handle(ManageSettlements $settlements): int
    {
        $count = $settlements->remindReceipts(BusinessClock::todayString());
        $this->info("{$count} penarikan diingatkan.");

        return self::SUCCESS;
    }
}
