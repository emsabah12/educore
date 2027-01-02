<?php

namespace Modules\Dormitory;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Query\Builder;
use Inertia\Inertia;
use Modules\Academic\Contracts\DormitoryResidency;
use Modules\Core\Application\Attendance\KioskTapHandlers;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Dashboard\DashboardCards;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\WhatsAppTemplates;
use Modules\Core\Application\Portal\GuardianPortalLinks;
use Modules\Core\Application\Profile\ProfileSections;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Dormitory\Application\Attendance\DormitoryKioskTap;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Facility\DormitoryFacilityReader;
use Modules\Dormitory\Application\Facility\FacilityDirectory;
use Modules\Dormitory\Application\Inventory\DormitoryInventoryUnifier;
use Modules\Dormitory\Application\Mutation\MutationDirectory;
use Modules\Dormitory\Application\Notification\DormitoryEmails;
use Modules\Dormitory\Application\Overflow\OverflowDirectory;
use Modules\Dormitory\Application\Permit\PermitDirectory;
use Modules\Dormitory\Application\Placement\PlacementDormitoryResidents;
use Modules\Dormitory\Application\Placement\ResidentReview;
use Modules\Dormitory\Application\Profile\DormitoryProfileSection;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Application\Violation\ViolationDirectory;
use Modules\Dormitory\Application\Visit\VisitDirectory;
use Modules\Dormitory\Console\NotifyLateReturnsCommand;
use Modules\Dormitory\Console\PrunePlacementImportsCommand;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Dormitory\Contracts\DormitoryResidents;
use Modules\Dormitory\Contracts\DormitoryRoomInventory;

/**
 * Modul Dormitory (Asrama), spesifikasi: PRD-008.
 *
 * Aturan dependency: Dormitory → Core, Academic & HR (hanya kontrak publik). Modul lain hanya boleh memakai
 * kontrak publik Dormitory (`Modules\Dormitory\Contracts`, mis. Finance untuk biaya asrama, PRD-003 §20). Provider ini di-boot SETELAH Finance (bootstrap/providers.php) karena role bawaan Core diperluas di sini.
 */
class DormitoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        // Santri penghuni asrama untuk Finance (biaya asrama, PRD-003 §20).
        $this->app->singleton(DormitoryResidents::class, PlacementDormitoryResidents::class);
        // PRD-013 IV-10: kontrak untuk Sarpras (penyatuan inventaris kamar asrama).
        $this->app->singleton(DormitoryFacilities::class, DormitoryFacilityReader::class);
        $this->app->singleton(DormitoryRoomInventory::class, DormitoryInventoryUnifier::class);
    }

    public function boot(): void
    {
        parent::boot();

        DormitoryAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(DormitoryAuditAction::labels());
        // Bagian Asrama di detail siswa/pegawai & portal orang tua (PRD-010 DM-8).
        // Portal orang tua: tombol "Kunjungan" bagi anak yang pernah tinggal di asrama (PRD-010 DM-10, OD-DA-12).
        $this->app->make(GuardianPortalLinks::class)->register(
            'dormitory.visits',
            'Kunjungan',
            'kunjungan',
            'users',
            fn (string $tenantId, string $membershipId): bool => $this->app->make(VisitDirectory::class)->everResident($tenantId, $membershipId),
        );
        // Portal orang tua: tombol "Pelanggaran" (PRD-010 DM-11, OD-DA-15).
        $this->app->make(GuardianPortalLinks::class)->register(
            'dormitory.violations',
            'Pelanggaran',
            'pelanggaran',
            'shield-alert',
            fn (string $tenantId, string $membershipId): bool => $this->app->make(VisitDirectory::class)->everResident($tenantId, $membershipId),
        );
        $this->app->make(ProfileSections::class)->register('dormitory', fn (string $tenantId, string $membershipId, string $viewer): ?array => $this->app->make(DormitoryProfileSection::class)($tenantId, $membershipId, $viewer));
        // Tempat tinggal "Asrama" di data siswa (PRD-002 §29.1).
        $this->app->make(DormitoryResidency::class)->provideUsing(fn (string $tenantId, array $membershipIds): array => array_keys($this->app->make(DormitoryResidents::class)->placementsOn($tenantId, $membershipIds, BusinessClock::todayString())));
        // Tap kartu di kios asrama (PRD-009 KR-3).
        $this->app->make(KioskTapHandlers::class)->register('dormitory.resident', fn (array $kiosk, string $membershipId, string $name): ?array => $this->app->make(DormitoryKioskTap::class)($kiosk, $membershipId, $name));

        // Menu Untuk saya → Kamar saya (DM-3): hanya bagi pegawai aktif yang punya penugasan wali kamar aktif.
        Inertia::share('dormitory', fn (): array => ['myRooms' => $this->hasMyRooms()]);

        // Notifikasi email (PRD-010 DM-15).
        DormitoryEmails::register($this->app->make(EmailNotificationKinds::class));
        DormitoryEmails::registerTemplates($this->app->make(WhatsAppTemplates::class));

        if ($this->app->runningInConsole()) {
            $this->commands([PrunePlacementImportsCommand::class, NotifyLateReturnsCommand::class]);
        }

        // File impor penempatan sementara tidak boleh tertinggal lebih dari 24 jam (DM-5b).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('dormitory:prune-imports')->hourly()->withoutOverlapping();
            $schedule->command('dormitory:notify-late')->everyFiveMinutes()->withoutOverlapping();
        });

        // Kartu Beranda penyetuju mutasi (DM-4, PRD-008 §18.3).
        $this->app->make(DashboardCards::class)
            ->register('dormitory.mutations_pending', fn (): ?array => $this->mutationCard(false))
            ->register('dormitory.emergency_unreviewed', fn (): ?array => $this->mutationCard(true))
            // Pengurus (DM-5a, PRD-008 §10, §19.1).
            ->register('dormitory.residents_review', fn (): ?array => $this->residentsCard(false))
            ->register('dormitory.rooms_over_capacity', fn (): ?array => $this->residentsCard(true))
            // Perizinan santri (PRD-010 DM-9).
            ->register('dormitory.permits_pending', fn (): ?array => $this->permitCard(false))
            ->register('dormitory.permits_overdue', fn (): ?array => $this->permitCard(true))
            // Pelanggaran & poin (PRD-010 DM-11).
            ->register('dormitory.violations_sanction', fn (): ?array => $this->violationCard())
            // Kelebihan muatan darurat (PRD-010 DM-13).
            ->register('dormitory.overflow_pending', fn (): ?array => $this->overflowCard(false))
            ->register('dormitory.overflow_overdue', fn (): ?array => $this->overflowCard(true));
    }

    /**
     * Pengajuan kelebihan muatan menunggu (penyetuju) atau santri kelebihan muatan yang lewat batas (pengelola penghuni).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function overflowCard(bool $overdue): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds($overdue ? DormitoryAccess::RESIDENTS_MANAGE : DormitoryAccess::OVERFLOW_APPROVE);

        if ($context === null || $nodes === []) {
            return null;
        }

        $directory = $this->app->make(OverflowDirectory::class);
        $count = $overdue ? $directory->overdueCount($context->tenantId, $nodes) : $directory->pendingCount($context->tenantId, $nodes);

        if ($count === 0) {
            return null;
        }

        return $overdue ? [
            'key' => 'dormitory.overflow_overdue',
            'title' => 'Kelebihan muatan darurat lewat batas',
            'value' => $count,
            'description' => 'Santri tanpa bed/loker yang sudah lewat tanggal batasnya. Pindahkan atau beri bed/loker.',
            'href' => '/asrama/kelebihan-muatan?tab=berjalan',
            'tone' => 'danger',
        ] : [
            'key' => 'dormitory.overflow_pending',
            'title' => 'Pengajuan kelebihan muatan menunggu',
            'value' => $count,
            'description' => 'Perlu persetujuan Kepala Asrama.',
            'href' => '/asrama/kelebihan-muatan',
            'tone' => 'warning',
        ];
    }

    /**
     * Santri yang mencapai batas sanksi terendah di tahun ajaran berjalan (pencatat pelanggaran).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function violationCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(DormitoryAccess::VIOLATIONS_MANAGE);

        if ($context === null || $nodes === []) {
            return null;
        }

        $count = $this->app->make(ViolationDirectory::class)->reachedCount($context->tenantId, $nodes);

        return [
            'key' => 'dormitory.violations_sanction',
            'title' => 'Santri mencapai batas sanksi',
            'value' => $count,
            'description' => $count === 0 ? 'Belum ada santri yang mencapai batas sanksi tahun ajaran ini.' : 'Tinjau rekap poin dan tindak lanjuti sesuai aturan asrama.',
            'href' => '/asrama/pelanggaran?tab=rekap',
            'tone' => $count > 0 ? 'warning' : 'default',
        ];
    }

    /**
     * Izin menunggu persetujuan (penyetuju) dan santri terlambat kembali (pencatat izin).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function permitCard(bool $overdue): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();

        if ($context === null) {
            return null;
        }

        $authorization = $this->app->make(AuthorizationService::class);
        $approve = $authorization->visibleNodeIds(DormitoryAccess::PERMITS_APPROVE);
        $manage = $authorization->visibleNodeIds(DormitoryAccess::PERMITS_MANAGE);

        if (($overdue ? $manage : $approve) === []) {
            return null;
        }

        $counts = $this->app->make(PermitDirectory::class)->counts($context->tenantId, $approve, $manage);

        return $overdue ? [
            'key' => 'dormitory.permits_overdue',
            'title' => 'Santri terlambat kembali',
            'value' => $counts['overdue'],
            'description' => $counts['overdue'] === 0 ? 'Semua santri yang izin masih dalam waktunya.' : 'Sudah lewat rencana kembali. Hubungi orang tua atau catat kembali bila sudah tiba.',
            'href' => '/asrama/izin?tab=berjalan',
            'tone' => $counts['overdue'] > 0 ? 'danger' : 'default',
        ] : [
            'key' => 'dormitory.permits_pending',
            'title' => 'Izin santri menunggu',
            'value' => $counts['pending'],
            'description' => $counts['pending'] === 0 ? 'Tidak ada izin yang menunggu persetujuan.' : 'Setujui atau tolak izin keluar/pulang santri.',
            'href' => '/asrama/izin?tab=menunggu',
            'tone' => $counts['pending'] > 0 ? 'warning' : 'default',
        ];
    }

    /**
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function residentsCard(bool $overCapacity): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();

        if ($context === null) {
            return null;
        }

        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(DormitoryAccess::RESIDENTS_MANAGE);

        if ($nodes === []) {
            return null;
        }

        if ($overCapacity) {
            $count = count(array_filter(
                $this->app->make(FacilityDirectory::class)->roomsMatching(fn (Builder $query): Builder => $query
                    ->where('r.tenant_id', $context->tenantId)
                    ->whereIn('r.organization_id', $nodes)
                    ->where('r.is_active', true)),
                fn (array $room): bool => $room['over_capacity'],
            ));

            return [
                'key' => 'dormitory.rooms_over_capacity',
                'title' => 'Kamar kelebihan muatan',
                'value' => $count,
                'description' => $count === 0 ? 'Tidak ada kamar yang kelebihan muatan.' : 'Penghuni melebihi kapasitas atau memegang bed/loker rusak. Perbaiki, ganti bed/loker, atau mutasi.',
                'href' => '/asrama',
                'tone' => $count > 0 ? 'warning' : 'default',
            ];
        }

        $count = count($this->app->make(ResidentReview::class)->flaggedIn($context->tenantId, $nodes));

        return [
            'key' => 'dormitory.residents_review',
            'title' => 'Penghuni perlu ditinjau',
            'value' => $count,
            'description' => $count === 0 ? 'Semua penghuni masih terdaftar di lembaganya.' : 'Santri yang sudah tidak terdaftar di lembaga milik asramanya. Check-out bila sudah keluar.',
            'href' => '/asrama/penghuni?tinjau=1',
            'tone' => $count > 0 ? 'warning' : 'default',
        ];
    }

    /**
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function mutationCard(bool $emergency): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();

        if ($context === null) {
            return null;
        }

        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(DormitoryAccess::MUTATIONS_APPROVE);

        if ($nodes === []) {
            return null;
        }

        $counts = $this->app->make(MutationDirectory::class)->counts($context->tenantId, $nodes);

        if ($emergency) {
            return [
                'key' => 'dormitory.emergency_unreviewed',
                'title' => 'Mutasi darurat belum ditinjau',
                'value' => $counts['unreviewed'],
                'description' => $counts['unreviewed'] === 0 ? 'Semua mutasi darurat sudah ditinjau.' : 'Tinjau alasan dan kategorinya, lalu tandai Sudah ditinjau.',
                'href' => '/asrama/mutasi?tab=darurat',
                'tone' => $counts['unreviewed'] > 0 ? 'danger' : 'default',
            ];
        }

        return [
            'key' => 'dormitory.mutations_pending',
            'title' => 'Pengajuan mutasi menunggu',
            'value' => $counts['pending'],
            'description' => $counts['pending'] === 0 ? 'Tidak ada pengajuan mutasi kamar yang menunggu.' : 'Setujui atau tolak pengajuan mutasi kamar.',
            'href' => '/asrama/mutasi',
            'tone' => $counts['pending'] > 0 ? 'warning' : 'default',
        ];
    }

    private function hasMyRooms(): bool
    {
        $context = $this->app->make(TenantContext::class)->get();

        return $context !== null
            && $this->app->make(SupervisorDirectory::class)->roomIdsOf($context->tenantId, $context->membershipId) !== [];
    }
}
