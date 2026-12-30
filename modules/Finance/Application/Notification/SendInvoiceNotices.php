<?php

namespace Modules\Finance\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Application\Notification\SendEmailNotification;

/**
 * Kabar tagihan baru untuk sebagian orang tua/wali (PRD-016 NT-2).
 */
final class SendInvoiceNotices implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, list<array{student_id: string, name: string, count: int, total: int, due: string}>>  $byGuardian
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $feeType,
        public readonly array $byGuardian,
    ) {
        $this->afterCommit()->onQueue(SendEmailNotification::BULK_QUEUE);
    }

    public function handle(FinanceNotifications $notifications): void
    {
        $notifications->sendInvoiceNotices($this->tenantId, $this->feeType, $this->byGuardian);
    }
}
