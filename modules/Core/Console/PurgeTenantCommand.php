<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Tenancy\PurgeTenant;
use Modules\Core\Application\Tenancy\TenantPurgeBlocked;
use Modules\Core\Domain\Tenancy\Tenant;
use Throwable;

/**
 * Hapus PERMANEN satu yayasan beserta seluruh datanya (docs/operations/HAPUS-YAYASAN.md).
 *
 * Pengaman: aplikasi wajib dalam mode pemeliharaan (`php artisan down`); semua penghapusan dijalankan dalam satu
 * transaksi, hasilnya ditampilkan dulu, dan baru disimpan setelah kode yayasan diketik ulang (atau `--confirm=KODE`).
 * `--dry-run` menjalankan semuanya lalu membatalkan, sehingga angka yang tampil = yang akan terhapus.
 */
final class PurgeTenantCommand extends Command
{
    protected $signature = 'educore:purge-tenant
        {tenant : Kode yayasan yang akan dihapus}
        {--dry-run : Hitung saja lalu batalkan; tidak ada yang dihapus}
        {--confirm= : Kode yayasan sekali lagi, untuk menjalankan tanpa pertanyaan}';

    protected $description = 'Hapus PERMANEN satu yayasan beserta seluruh datanya (yayasan lain tidak tersentuh)';

    public function handle(PurgeTenant $purge, AuditLogger $audit): int
    {
        $code = Str::upper(trim((string) $this->argument('tenant')));
        $tenant = Tenant::query()->where('code', $code)->first();

        if (! $tenant instanceof Tenant) {
            $known = Tenant::query()->orderBy('code')->pluck('code')->implode(', ');
            $this->components->error("Yayasan dengan kode {$code} tidak ditemukan.".($known === '' ? '' : " Kode yang ada: {$known}."));

            return self::FAILURE;
        }

        if (! $this->laravel->isDownForMaintenance()) {
            $this->components->error('Aplikasi masih bisa diakses. Jalankan `php artisan down` dulu, lalu ulangi perintah ini.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $tenantId = (string) $tenant->id;
        $tenantName = (string) $tenant->name;
        $directory = "tenants/{$tenantId}";
        $files = count(Storage::disk('local')->allFiles($directory));

        $this->components->warn("Yayasan: {$tenantName} ({$code}). ".($dryRun ? 'MODE UJI — tidak ada yang disimpan.' : 'Penghapusan PERMANEN. Pastikan backup database sudah dibuat.'));

        try {
            $steps = $purge->plan();
        } catch (TenantPurgeBlocked $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            $result = $purge->execute($tenantId, $steps);
        } catch (Throwable $exception) {
            DB::rollBack();
            $this->components->error('Gagal; tidak ada yang dihapus. '.$exception->getMessage());

            return self::FAILURE;
        }

        $rows = $result->rows;
        arsort($rows);
        $this->table(['Tabel', 'Baris'], array_map(fn (string $table, int $count): array => [$table, number_format($count, 0, ',', '.')], array_keys($rows), $rows));
        $this->components->twoColumnDetail('Total baris data yayasan', number_format($result->totalRows(), 0, ',', '.'));
        $this->components->twoColumnDetail('Orang & akun login yang ikut dihapus', "{$result->persons} orang, {$result->users} akun");
        $this->components->twoColumnDetail('Akun yang tetap ada (yayasan lain / superadmin)', (string) $result->keptUsers);
        $this->components->twoColumnDetail('File unggahan', "{$files} file di storage/app/private/{$directory}");

        if ($dryRun) {
            DB::rollBack();
            $this->components->info('Mode uji selesai; semua dibatalkan. Jalankan tanpa --dry-run untuk menghapus.');

            return self::SUCCESS;
        }

        $typed = $this->option('confirm');
        $typed = is_string($typed) ? $typed : ($this->input->isInteractive() ? (string) $this->ask("Ketik kode yayasan ({$code}) untuk menghapus PERMANEN") : '');

        if (Str::upper(trim($typed)) !== $code) {
            DB::rollBack();
            $this->components->warn('Kode tidak cocok. Dibatalkan; tidak ada yang dihapus.');

            return self::FAILURE;
        }

        DB::commit();

        Storage::disk('local')->deleteDirectory($directory);

        $summary = [
            'kode' => $code,
            'nama' => $tenantName,
            'baris' => $result->totalRows(),
            'tabel' => count($result->rows),
            'orang' => $result->persons,
            'akun' => $result->users,
            'file' => $files,
        ];
        $audit->record(AuditAction::TENANT_PURGED, 'tenant', $tenantId, $summary, global: true);
        Log::warning('Yayasan dihapus permanen lewat educore:purge-tenant.', $summary);

        $this->components->info("Yayasan {$tenantName} ({$code}) sudah dihapus. Lanjutkan: `php artisan cache:clear`, lalu `php artisan up`.");

        return self::SUCCESS;
    }
}
