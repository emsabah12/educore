<?php

namespace Modules\Academic\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Kabar anak tidak hadir untuk satu lembar presensi, sesudah masa tunda (PRD-016 NT-3).
 */
final class SendAbsenceNotices implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<string>  $enrollmentIds
     */
    public function __construct(
        public readonly string $sessionId,
        public readonly array $enrollmentIds,
        public readonly string $actorId,
    ) {
        $this->afterCommit();
    }

    public function handle(AbsenceNotifications $notifications): void
    {
        // Satu transaksi: job yang diulang antrean tidak mengirim ganda.
        DB::transaction(fn () => $notifications->send($this->sessionId, $this->enrollmentIds, $this->actorId));
    }
}
