<?php

namespace Modules\Core\Application\Notification;

/**
 * Jalur WA Web tidak resmi (PRD-010 DM-17, OD-DA-39): pesan teks biasa lewat sesi WhatsApp yang ditautkan dengan
 * scan QR. Bawaan WAHA self-host; di test diganti tiruan. Bila gagal, pengirim beralih ke Kapso (OD-DA-40).
 */
interface WhatsAppWebGateway
{
    public const SESSION_WORKING = 'WORKING';

    /** Server WAHA tidak bisa dihubungi atau menjawab galat. */
    public const SESSION_UNREACHABLE = 'TIDAK_TERJANGKAU';

    /** Alamat, kunci API, dan nama sesi lengkap? Bila tidak, semua pesan langsung lewat Kapso. */
    public function isConfigured(): bool;

    /**
     * Status sesi (WORKING, SCAN_QR_CODE, STARTING, STOPPED, FAILED, …) atau SESSION_UNREACHABLE. Disimpan
     * sementara 60 detik kecuali $fresh.
     */
    public function sessionStatus(bool $fresh = false): string;

    /**
     * Kirim satu pesan teks. Mengembalikan kode pesan dari WhatsApp.
     *
     * @param  string  $phone  nomor internasional tanpa +, mis. 6281234567890
     *
     * @throws WhatsAppException
     */
    public function sendText(string $phone, string $text): string;

    /** Tanda tangan webhook dari server WAHA sah? */
    public function verifyWebhook(string $rawBody, ?string $signature): bool;

    /** Nomor HP (628…) untuk alamat LID (…@lid), bila diketahui sesi. */
    public function phoneForLid(string $lid): ?string;
}
