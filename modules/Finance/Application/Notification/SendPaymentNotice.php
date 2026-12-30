<?php

namespace Modules\Finance\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Kabar pembayaran diterima sesudah kuitansinya tersimpan (PRD-016 NT-2).
 */
final class SendPaymentNotice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $paymentId,
        public readonly bool $imported,
        public readonly ?string $actorId,
    ) {
        $this->afterCommit();
    }

    public function handle(FinanceNotifications $notifications): void
    {
        // Satu transaksi: job yang diulang antrean tidak mengirim ganda.
        DB::transaction(fn () => $notifications->sendPaymentNotice($this->paymentId, $this->imported, $this->actorId));
    }
}
