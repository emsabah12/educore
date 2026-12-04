<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Application\Notification\WhatsAppException;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppTemplates;

/**
 * Cek status template WhatsApp terdaftar di Meta, dan (dengan --ajukan) ajukan yang belum ada (PRD-010 DM-16b).
 * Teks yang diajukan diambil dari registri, jadi selalu sama dengan yang dipakai kode.
 */
final class WhatsAppTemplatesCommand extends Command
{
    protected $signature = 'whatsapp:templates {--ajukan : Ajukan template yang belum ada ke Meta}';

    protected $description = 'Cek status template WhatsApp di Meta; --ajukan untuk mengajukan yang belum ada.';

    public function handle(WhatsAppGateway $gateway, WhatsAppTemplates $templates): int
    {
        try {
            $statuses = $gateway->templateStatuses(array_column($templates->all(), 'name'));
            $rows = [];

            foreach ($templates->all() as $template) {
                $status = $statuses[$template['name']] ?? null;

                if ($status === null && $this->option('ajukan')) {
                    $status = $gateway->createTemplate($template['name'], $template['text'], $template['example']).' (baru diajukan)';
                }

                $rows[] = [$template['name'], $status ?? 'BELUM ADA'];
            }
        } catch (WhatsAppException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Template', 'Status'], $rows);

        if (! $this->option('ajukan') && in_array('BELUM ADA', array_column($rows, 1), true)) {
            $this->line('Ajukan yang belum ada: php artisan whatsapp:templates --ajukan');
        }

        return self::SUCCESS;
    }
}
