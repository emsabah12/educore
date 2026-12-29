<?php

namespace Modules\Partner;

use Inertia\Inertia;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Membership\MembershipUses;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Member\PartnerMembers;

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
        // Orang mitra: akunnya tidak boleh diatur lewat jalur akun orang tua/wali (PRD-015 §6.2).
        $this->app->make(MembershipUses::class)->register(PartnerMembers::USE_KEY, PartnerMembers::linkedMembershipIds(...));

        // Menu Untuk saya → Usaha saya (MT-1b): hanya bagi orang dengan tautan aktif di mitra aktif.
        Inertia::share('partner', fn (): array => ['mine' => $this->hasBusiness()]);
    }

    private function hasBusiness(): bool
    {
        $context = $this->app->make(TenantContext::class)->get();

        return $context !== null && $this->app->make(PartnerMembers::class)->current($context->tenantId, $context->membershipId) !== null;
    }
}
