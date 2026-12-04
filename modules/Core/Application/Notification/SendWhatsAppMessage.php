<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Kirim satu pesan WhatsApp yang sudah dicatat ANTRE (PRD-010 DM-16, DM-17).
 *
 * 1. WA Web (WAHA) dulu bila diatur, batas harian belum tercapai, dan pesan ini belum pernah dialihkan: tunggu slot
 *    jeda acak (hanya di antrean sungguhan), lalu kirim teks template.
 * 2. Bila WA Web gagal / tidak bisa dipakai → catat alasan (`fallback_reason`) lalu kirim template lewat Kapso.
 *    Pesan yang sudah dialihkan tidak dicoba lewat WA Web lagi (termasuk saat dicoba ulang antrean).
 * 3. Kapso: galat sementara dicoba ulang 3 kali; galat tetap langsung GAGAL. Kapso tidak diatur → GAGAL dengan
 *    alasan WA Web, atau NONAKTIF bila WA Web juga tidak diatur.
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

    public function handle(WhatsAppGateway $kapso, WhatsAppWebGateway $web, WhatsAppWebPacer $pacer, WhatsAppTemplates $templates): void
    {
        $row = DB::table('whatsapp_messages')->where('id', $this->messageId)->where('status', 'ANTRE')
            ->first(['tenant_id', 'phone', 'template', 'parameters', 'fallback_reason']);

        if ($row === null) {
            return;
        }

        /** @var list<string> $parameters */
        $parameters = array_values(array_map('strval', (array) json_decode((string) $row->parameters, true)));
        $fallback = $row->fallback_reason === null ? null : (string) $row->fallback_reason;

        if ($fallback === null && $web->isConfigured()) {
            $fallback = $this->viaWeb($web, $pacer, $templates, (string) $row->tenant_id, (string) $row->phone, (string) $row->template, $parameters);

            if ($fallback === null) {
                return;
            }

            $this->mark(['channel' => null, 'fallback_reason' => mb_substr($fallback, 0, 300)]);
        }

        if (! $kapso->isConfigured()) {
            $this->mark($fallback === null
                ? ['status' => 'NONAKTIF', 'error' => 'WhatsApp belum diatur (WA Web dan Kapso kosong).']
                : ['status' => 'GAGAL', 'error' => mb_substr($fallback.' Cadangan Kapso belum diatur.', 0, 300)]);

            return;
        }

        try {
            $providerId = $kapso->sendTemplate((string) $row->phone, new WhatsAppTemplate((string) $row->template, $parameters));
        } catch (WhatsAppException $exception) {
            // Coba ulang lewat antrean sungguhan saja; di antrean sync (test/dev) galat tidak boleh menggagalkan aksi pengguna.
            if ($exception->retryable && $this->onRealQueue() && $this->attempts() < $this->tries) {
                throw $exception;
            }

            $this->mark(['status' => 'GAGAL', 'error' => mb_substr($exception->getMessage(), 0, 300)]);

            return;
        }

        $this->mark(['status' => 'TERKIRIM', 'channel' => 'KAPSO', 'provider_message_id' => $providerId, 'sent_at' => now(), 'error' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->mark(['status' => 'GAGAL', 'error' => mb_substr($exception?->getMessage() ?? 'Gagal dikirim.', 0, 300)]);
    }

    /**
     * Coba kirim lewat WA Web. Null bila terkirim; selain itu alasan untuk beralih ke Kapso.
     *
     * @param  list<string>  $parameters
     */
    private function viaWeb(WhatsAppWebGateway $web, WhatsAppWebPacer $pacer, WhatsAppTemplates $templates, string $tenantId, string $phone, string $template, array $parameters): ?string
    {
        $text = $templates->webText($template, $parameters);

        if ($text === null) {
            return 'WA Web: teks template belum terdaftar.';
        }

        $wait = $pacer->reserve($tenantId, $this->messageId);

        if ($wait === null) {
            return 'Batas harian WA Web tercapai.';
        }

        if ($wait > 0 && $this->onRealQueue()) {
            Sleep::for($wait)->seconds();
        }

        try {
            $providerId = $web->sendText($phone, $text);
        } catch (WhatsAppException $exception) {
            return $exception->getMessage();
        }

        $this->mark(['status' => 'TERKIRIM', 'channel' => 'WAWEB', 'provider_message_id' => $providerId, 'sent_at' => now(), 'error' => null]);

        return null;
    }

    private function onRealQueue(): bool
    {
        return $this->job !== null && $this->job->getConnectionName() !== 'sync';
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function mark(array $values): void
    {
        DB::table('whatsapp_messages')->where('id', $this->messageId)->where('status', 'ANTRE')->update($values + ['updated_at' => now()]);
    }
}
