<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Buat pasangan kunci push (VAPID) untuk disalin ke .env (PRD-016 §4). Sekali per server; tidak menulis file apa pun.
 */
final class PushKeysCommand extends Command
{
    protected $signature = 'notifications:push-keys';

    protected $description = 'Buat kunci push notifikasi untuk disalin ke .env (sekali saja per server)';

    public function handle(): int
    {
        if (trim((string) config('services.webpush.public_key')) !== '') {
            $this->components->warn('Kunci push sudah terisi. Bila diganti, semua perangkat harus mengaktifkan notifikasi lagi.');

            if (! $this->confirm('Tetap buat kunci baru?')) {
                return self::SUCCESS;
            }
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (Throwable $exception) {
            $this->components->error('Kunci gagal dibuat: '.$exception->getMessage().' Di Windows biasanya karena openssl.cnf tidak ditemukan; jalankan perintah ini di server.');

            return self::FAILURE;
        }

        $this->components->info('Salin dua baris ini ke .env, lalu jalankan `php artisan config:clear`. Jangan dibagikan atau di-commit.');
        $this->line("WEBPUSH_PUBLIC_KEY={$keys['publicKey']}");
        $this->line("WEBPUSH_PRIVATE_KEY={$keys['privateKey']}");

        return self::SUCCESS;
    }
}
