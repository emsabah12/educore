<?php

namespace Modules\Dormitory\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Dormitory\Application\Notification\DormitoryEmails;

/**
 * Email "santri terlambat kembali" (PRD-010 DM-15), sekali per izin. Dijadwalkan tiap 5 menit.
 */
final class NotifyLateReturnsCommand extends Command
{
    protected $signature = 'dormitory:notify-late';

    protected $description = 'Kirim email santri yang terlambat kembali dari izin (sekali per izin).';

    public function handle(DormitoryEmails $emails): int
    {
        $count = $emails->lateReturns(CarbonImmutable::now());
        $this->info("{$count} izin terlambat diberitahukan.");

        return self::SUCCESS;
    }
}
