<?php

namespace Modules\Partner;

use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Authorization\PartnerAccess;

/**
 * Modul Partner (Mitra), spesifikasi: PRD-015.
 *
 * Aturan dependency (PRD-015 §3): Partner → Core + kontrak publik Finance. Modul usaha (Laundry, nanti Kantin) memakai
 * Partner, bukan sebaliknya. Di-boot sesudah Finance karena role Bendahara & Admin Keuangan diperluas di sini.
 */
class PartnerServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        PartnerAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(PartnerAuditAction::labels());
    }
}
