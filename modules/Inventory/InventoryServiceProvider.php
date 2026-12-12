<?php

namespace Modules\Inventory;

use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Console\PruneAssetImportsCommand;

/**
 * Modul Inventory (Sarpras), spesifikasi: PRD-013.
 *
 * Aturan dependency (OD-IV-04): Inventory → Core + kontrak publik HR & Academic. Modul lain tidak bergantung ke
 * Inventory. Provider ini di-boot terakhir (bootstrap/providers.php) karena role bawaan Core diperluas di sini.
 */
class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        InventoryAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(InventoryAuditAction::labels());

        // Menu Sarpras → Aset untuk PIC ruangan tanpa izin lihat inventaris (PRD-013 §6.4); halaman tetap dicek server.
        Inertia::share('inventory', fn (): array => ['roomPic' => $this->app->make(AssetDirectory::class)->isRoomPic()]);

        if ($this->app->runningInConsole()) {
            $this->commands([PruneAssetImportsCommand::class]);
        }

        // File impor aset sementara tidak boleh tertinggal lebih dari 24 jam (IV-2c).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inventory:prune-imports')->hourly()->withoutOverlapping();
        });
    }
}
