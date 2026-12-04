<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Application\Notification\WhatsAppException;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppPhone;
use Modules\Core\Application\Notification\WhatsAppTemplate;
use Modules\Core\Application\Notification\WhatsAppTemplates;
use Modules\Core\Application\Notification\WhatsAppWebGateway;

/**
 * Uji kirim satu template WhatsApp berisi contoh nilai ke nomor tertentu (PRD-010 DM-16b, DM-17). Langsung ke
 * penyedia, tidak lewat antrean dan tidak dicatat sebagai notifikasi.
 *
 * --saluran=otomatis (bawaan): WA Web bila diatur, lalu Kapso bila WA Web gagal — sama dengan pengiriman sungguhan.
 */
final class WhatsAppTestCommand extends Command
{
    protected $signature = 'whatsapp:test {nomor : Nomor HP tujuan, mis. 081234567890}
        {--template=educore_izin_anak_kembali : Nama template terdaftar}
        {--saluran=otomatis : otomatis, waweb, atau kapso}';

    protected $description = 'Uji kirim satu template WhatsApp (contoh nilai) ke nomor tertentu.';

    public function handle(WhatsAppGateway $kapso, WhatsAppWebGateway $web, WhatsAppTemplates $templates): int
    {
        $phone = WhatsAppPhone::normalize((string) $this->argument('nomor'));
        $template = $templates->find((string) $this->option('template'));
        $channel = (string) $this->option('saluran');

        if ($phone === null) {
            $this->error('Nomor tidak sah. Contoh: 081234567890 atau 6281234567890.');

            return self::FAILURE;
        }

        if ($template === null) {
            $this->error('Template tidak terdaftar. Pilihan: '.implode(', ', array_column($templates->all(), 'name')));

            return self::FAILURE;
        }

        if (! in_array($channel, ['otomatis', 'waweb', 'kapso'], true)) {
            $this->error('Saluran tidak dikenal. Pilihan: otomatis, waweb, kapso.');

            return self::FAILURE;
        }

        if ($channel === 'waweb' || ($channel === 'otomatis' && $web->isConfigured())) {
            try {
                $id = $web->sendText($phone, (string) $templates->webText($template['name'], $template['example']));
                $this->info("Terkirim lewat WA Web ke {$phone} ({$template['name']}). Kode pesan: {$id}");

                return self::SUCCESS;
            } catch (WhatsAppException $exception) {
                $this->error($exception->getMessage());

                if ($channel === 'waweb') {
                    $this->line('Cek sesi di dashboard WAHA (harus WORKING) dan isian WAHA_* di .env (lalu php artisan config:clear).');

                    return self::FAILURE;
                }

                $this->line('Beralih ke cadangan Kapso…');
            }
        }

        try {
            $id = $kapso->sendTemplate($phone, new WhatsAppTemplate($template['name'], $template['example']));
        } catch (WhatsAppException $exception) {
            $this->error($exception->getMessage());

            if (str_contains($exception->getMessage(), '132001')) {
                $this->line('Template belum ada/belum disetujui dalam bahasa ini. Cek: php artisan whatsapp:templates');
            }

            return self::FAILURE;
        }

        $this->info("Terkirim ke {$phone} ({$template['name']}). Kode pesan: {$id}");

        return self::SUCCESS;
    }
}
