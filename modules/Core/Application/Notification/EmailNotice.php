<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email notifikasi lewat antrean (PRD-010 DM-15). Dikirim sesudah transaksi pemicunya selesai (afterCommit), jadi aksi
 * yang gagal/di-rollback tidak pernah mengirim email; antrean diproses scheduler tiap menit.
 */
final class EmailNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $recipientName,
        public readonly EmailMessage $message,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) config('app.url'), '/');
        $mail = (new MailMessage)
            ->subject($this->message->subject)
            ->greeting("Halo, {$this->recipientName}.");

        foreach ($this->message->lines as $line) {
            $mail->line($line);
        }

        return $mail
            ->action($this->message->actionLabel, $base.$this->message->path)
            ->line("Email ini dikirim otomatis. Atur email yang ingin Anda terima di {$base}/settings/notifikasi.")
            ->salutation('Salam, '.config('app.name'));
    }
}
