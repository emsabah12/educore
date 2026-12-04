<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kirim satu pesan WhatsApp yang sudah dicatat ANTRE (PRD-010 DM-16). Dicoba ulang 3 kali untuk galat sementara;
 * galat tetap (mis. template belum disetujui) langsung GAGAL. Tanpa kredensial → NONAKTIF.
 */
final class SendWhatsAppMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $messageId)
    {
        $this->afterCommit();
    }

    public function handle(WhatsAppGateway $gateway): void
    {
        $row = DB::table('whatsapp_messages')->where('id', $this->messageId)->where('status', 'ANTRE')->first(['phone', 'template', 'parameters']);

        if ($row === null) {
            return;
        }

        if (! $gateway->isConfigured()) {
            $this->mark(['status' => 'NONAKTIF', 'error' => 'WhatsApp belum diatur (kredensial Kapso kosong).']);

            return;
        }

        /** @var list<string> $parameters */
        $parameters = array_values(array_map('strval', (array) json_decode((string) $row->parameters, true)));

        try {
            $providerId = $gateway->sendTemplate((string) $row->phone, new WhatsAppTemplate((string) $row->template, $parameters));
        } catch (WhatsAppException $exception) {
            // Coba ulang lewat antrean sungguhan saja; di antrean sync (test/dev) galat tidak boleh menggagalkan aksi pengguna.
            if ($exception->retryable && $this->job !== null && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
                throw $exception;
            }

            $this->mark(['status' => 'GAGAL', 'error' => mb_substr($exception->getMessage(), 0, 300)]);

            return;
        }

        $this->mark(['status' => 'TERKIRIM', 'provider_message_id' => $providerId, 'sent_at' => now(), 'error' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->mark(['status' => 'GAGAL', 'error' => mb_substr($exception?->getMessage() ?? 'Gagal dikirim.', 0, 300)]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function mark(array $values): void
    {
        DB::table('whatsapp_messages')->where('id', $this->messageId)->where('status', 'ANTRE')->update($values + ['updated_at' => now()]);
    }
}
