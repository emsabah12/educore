<?php

namespace Modules\Inventory;

use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;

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
    }
}
