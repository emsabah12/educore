<?php

namespace Modules\Inventory;

use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Dashboard\DashboardCards;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Application\Stock\RequestDirectory;
use Modules\Inventory\Application\Stock\StockDirectory;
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

        // IV-4c (PRD-013 §8.6): notifikasi email & kartu Beranda petugas.
        InventoryEmails::register($this->app->make(EmailNotificationKinds::class));
        $this->app->make(DashboardCards::class)
            ->register('inventory.stock_low', fn (): ?array => $this->stockLowCard())
            ->register('inventory.requests_pending', fn (): ?array => $this->requestsPendingCard());

        if ($this->app->runningInConsole()) {
            $this->commands([PruneAssetImportsCommand::class]);
        }

        // File impor aset sementara tidak boleh tertinggal lebih dari 24 jam (IV-2c).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inventory:prune-imports')->hourly()->withoutOverlapping();
        });
    }

    /**
     * Stok menipis (saldo ≤ minimum) di lembaga yang dikelola.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function stockLowCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(StockDirectory::class)->lowCount($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.stock_low',
            'title' => 'Stok menipis',
            'value' => $count,
            'description' => 'Barang habis pakai yang stoknya sudah di atau di bawah minimum. Segera tambah stok.',
            'href' => '/sarpras/stok?menipis=1',
            'tone' => 'warning',
        ];
    }

    /**
     * Permintaan barang berstatus Diajukan di lembaga yang dikelola.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function requestsPendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $count = $context === null ? 0 : $this->app->make(RequestDirectory::class)->pendingCount($context->tenantId);

        return $count === 0 ? null : [
            'key' => 'inventory.requests_pending',
            'title' => 'Permintaan barang menunggu',
            'value' => $count,
            'description' => 'Permintaan dari pegawai yang belum diserahkan atau ditolak.',
            'href' => '/sarpras/stok?tab=permintaan&status=DIAJUKAN',
            'tone' => 'default',
        ];
    }
}
