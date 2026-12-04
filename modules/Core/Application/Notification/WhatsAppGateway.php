<?php

namespace Modules\Core\Application\Notification;

/**
 * Penyedia WhatsApp (PRD-010 DM-16, OD-DA-31). Bawaan Kapso; di test diganti penyedia tiruan.
 */
interface WhatsAppGateway
{
    /** Kredensial lengkap? Bila tidak, pesan dicatat NONAKTIF tanpa dikirim. */
    public function isConfigured(): bool;

    /**
     * Kirim satu pesan template. Mengembalikan kode pesan dari penyedia (wamid).
     *
     * @param  string  $phone  nomor internasional tanpa +, mis. 6281234567890
     *
     * @throws WhatsAppException
     */
    public function sendTemplate(string $phone, WhatsAppTemplate $template): string;

    /** Tanda tangan webhook dari penyedia sah? */
    public function verifyWebhook(string $rawBody, ?string $signature): bool;
}
