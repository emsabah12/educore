<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Tenancy\Tenant;

/**
 * Membuat yayasan baru yang KOSONG (tanpa pohon lembaga contoh), mis. sesudah `educore:purge-tenant`.
 * Pohon lembaga lalu disusun sendiri lewat halaman Lembaga oleh Admin Yayasan (`educore:create-admin KODE`).
 */
final class CreateTenantCommand extends Command
{
    protected $signature = 'educore:create-tenant
        {code : Kode yayasan, huruf besar/angka/"-", 2–50 karakter}
        {name : Nama resmi yayasan, 3–200 karakter}';

    protected $description = 'Buat yayasan baru yang kosong (tanpa pohon lembaga contoh)';

    public function handle(AuditLogger $audit): int
    {
        $code = Str::upper(trim((string) $this->argument('code')));
        $name = (string) preg_replace('/\s+/u', ' ', trim((string) $this->argument('name')));

        if (preg_match('/^[A-Z0-9-]{2,50}$/', $code) !== 1) {
            $this->components->error('Kode yayasan hanya boleh huruf besar, angka, dan tanda "-", 2–50 karakter.');

            return self::FAILURE;
        }

        if (mb_strlen($name) < 3 || mb_strlen($name) > 200) {
            $this->components->error('Nama yayasan wajib 3–200 karakter.');

            return self::FAILURE;
        }

        if (Tenant::query()->where('code', $code)->exists()) {
            $this->components->error("Kode {$code} sudah dipakai yayasan lain.");

            return self::FAILURE;
        }

        $tenant = Tenant::query()->create(['code' => $code, 'name' => $name]);
        $audit->record(AuditAction::TENANT_CREATED, 'tenant', (string) $tenant->id, ['kode' => $code, 'nama' => $name], global: true);

        $this->components->info("Yayasan {$name} ({$code}) dibuat.");
        $this->line('Lanjutkan (isi awal per yayasan, aman diulang), lalu buat Admin Yayasan:');
        $this->line('  php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrCatalogSeeder" --force');
        $this->line('  php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrLeaveTypeSeeder" --force');
        $this->line('  php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrPayComponentSeeder" --force');
        $this->line('  php artisan db:seed --class="Modules\\Academic\\Database\\Seeders\\AcademicCalendarSeeder" --force');
        $this->line("  php artisan educore:create-admin {$code}");

        return self::SUCCESS;
    }
}
