<?php

namespace Modules\Partner;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Dashboard\DashboardCards;
use Modules\Core\Application\Membership\MembershipUses;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Finance\Contracts\Events\LinkedExpenseChanged;
use Modules\Finance\Contracts\LinkedExpenseApprovers;
use Modules\Finance\Contracts\LinkedExpenses;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Complaint\ComplaintDirectory;
use Modules\Partner\Application\Complaint\GuardianComplaintDesk;
use Modules\Partner\Application\Member\CurrentPartnerLookup;
use Modules\Partner\Application\Member\PartnerMembers;
use Modules\Partner\Application\Notification\PartnerNotifications;
use Modules\Partner\Application\Partner\PartnerUnitLookup;
use Modules\Partner\Application\Settlement\EntitlementLedger;
use Modules\Partner\Application\Settlement\ManageSettlements;
use Modules\Partner\Application\Settlement\SettlementDirectory;
use Modules\Partner\Console\RemindReceiptsCommand;
use Modules\Partner\Contracts\CurrentPartner;
use Modules\Partner\Contracts\GuardianComplaints;
use Modules\Partner\Contracts\PartnerBillingRegistry;
use Modules\Partner\Contracts\PartnerCustomerRegistry;
use Modules\Partner\Contracts\PartnerEntitlements;
use Modules\Partner\Contracts\PartnerUnits;
use Modules\Partner\Contracts\PartnerUsages;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Domain\Member\MemberRole;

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

    public function register(): void
    {
        // Kontrak publik untuk modul usaha (Laundry, nanti Kantin).
        $this->app->bind(PartnerUnits::class, PartnerUnitLookup::class);
        $this->app->bind(CurrentPartner::class, CurrentPartnerLookup::class);
        $this->app->singleton(PartnerUsages::class);
        $this->app->bind(PartnerEntitlements::class, EntitlementLedger::class);
        $this->app->bind(GuardianComplaints::class, GuardianComplaintDesk::class);
        $this->app->singleton(PartnerCustomerRegistry::class);
        $this->app->singleton(PartnerBillingRegistry::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Status settlement mengikuti pengajuan pengeluarannya (PRD-015 §7, MT-2).
        Event::listen(LinkedExpenseChanged::class, [ManageSettlements::class, 'onExpenseChanged']);

        // Penarikan mitra disetujui Bendahara/Admin Keuangan, bukan Kepala Lembaga/Pimpinan (OD-MT-14, MT-5).
        $this->app->make(LinkedExpenseApprovers::class)->register(LinkedExpenses::SOURCE_PARTNER, PartnerAccess::WITHDRAWALS_APPROVE);

        // Pengingat konfirmasi uang diterima (§7.2 butir 6, MT-6).
        if ($this->app->runningInConsole()) {
            $this->commands([RemindReceiptsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('partner:remind-receipts')->dailyAt('07:00')->timezone(BusinessClock::timezone())->withoutOverlapping();
        });

        PartnerAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(PartnerAuditAction::labels());
        // Jenis notifikasi Mitra (PRD-016 NT-3).
        PartnerNotifications::register($this->app->make(EmailNotificationKinds::class));
        // Orang mitra: akunnya tidak boleh diatur lewat jalur akun orang tua/wali (PRD-015 §6.2).
        $this->app->make(MembershipUses::class)->register(PartnerMembers::USE_KEY, PartnerMembers::linkedMembershipIds(...));

        // Kartu Beranda komplain baru (PRD-015 §8a): bagi yang menangani komplain, di lembaga dalam cakupannya.
        $this->app->make(DashboardCards::class)->register('partner.complaints_new', fn (): ?array => $this->complaintCard());
        // Kartu Beranda kasir: penarikan mitra yang menunggu diperiksa (§7.2, MT-5); hanya bila ada.
        $this->app->make(DashboardCards::class)->register('partner.withdrawals_requested', fn (): ?array => $this->withdrawalCard());

        // Menu Untuk saya → Usaha saya (MT-1b): hanya bagi orang dengan tautan aktif di mitra aktif.
        // `kinds` = jenis usahanya, untuk menu modul usaha (mis. Peserta laundry).
        // Namanya bukan `partner`: kunci itu dipakai halaman detail mitra dan akan menimpa data menu ini.
        Inertia::share('myBusiness', fn (): array => $this->businessMenu());
    }

    /**
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function complaintCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $organizationIds = $context === null ? [] : $this->app->make(AuthorizationService::class)->visibleNodeIds(PartnerAccess::COMPLAINTS_MANAGE);

        if ($context === null || $organizationIds === []) {
            return null;
        }

        $count = $this->app->make(ComplaintDirectory::class)->countNew($context->tenantId, $organizationIds);

        return [
            'key' => 'partner.complaints_new',
            'title' => 'Komplain mitra perlu diperiksa',
            'value' => $count,
            'description' => $count === 0 ? 'Tidak ada komplain mitra yang menunggu.' : "{$count} komplain perlu diteruskan ke mitra atau ditolak.",
            'href' => '/mitra/komplain?status='.ComplaintStatus::New->value,
            'tone' => $count > 0 ? 'warning' : 'default',
        ];
    }

    /**
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function withdrawalCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $organizationIds = $context === null ? [] : $this->app->make(AuthorizationService::class)->visibleNodeIds(PartnerAccess::WITHDRAWALS_CHECK);
        $count = $context === null || $organizationIds === [] ? 0 : $this->app->make(SettlementDirectory::class)->countRequested($context->tenantId, $organizationIds);

        return $count === 0 ? null : [
            'key' => 'partner.withdrawals_requested',
            'title' => 'Penarikan mitra perlu diperiksa',
            'value' => $count,
            'description' => "{$count} penarikan menunggu diperiksa per santri.",
            'href' => '/mitra/penarikan',
            'tone' => 'warning',
        ];
    }

    /**
     * @return array{mine: bool, manager: bool, kinds: list<string>}
     */
    private function businessMenu(): array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $member = $context === null ? null : $this->app->make(PartnerMembers::class)->current($context->tenantId, $context->membershipId);

        if ($member === null) {
            return ['mine' => false, 'manager' => false, 'kinds' => []];
        }

        $kinds = DB::table('pt_partner_units')->where('partner_id', $member->partner_id)->distinct()->pluck('kind');

        return ['mine' => true, 'manager' => $member->role === MemberRole::Manager, 'kinds' => array_values($kinds->map(fn (mixed $kind): string => is_string($kind) ? $kind : '')->all())];
    }
}
