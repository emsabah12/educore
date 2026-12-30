<?php

namespace Modules\Finance\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Application\Notification\SendEmailNotification;

/**
 * Kelompokkan tagihan baru per orang tua/wali sesudah tagihannya tersimpan (PRD-016 NT-2).
 */
final class PrepareInvoiceNotices implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<string>  $invoiceIds
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly array $invoiceIds,
        public readonly ?string $actorId,
    ) {
        $this->afterCommit()->onQueue(SendEmailNotification::BULK_QUEUE);
    }

    public function handle(FinanceNotifications $notifications): void
    {
        $notifications->prepareInvoiceNotices($this->tenantId, $this->invoiceIds, $this->actorId);
    }
}
