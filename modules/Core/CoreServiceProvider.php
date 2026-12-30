<?php

namespace Modules\Core;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Application\Attendance\KioskTapHandlers;
use Modules\Core\Application\Audit\AuthAuditSubscriber;
use Modules\Core\Application\Audit\UserAuditObserver;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\AccessScope;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Application\Dashboard\DashboardCards;
use Modules\Core\Application\IdCard\IdCardHolders;
use Modules\Core\Application\Membership\MembershipUses;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\KapsoWhatsAppGateway;
use Modules\Core\Application\Notification\PushDeviceSubscriber;
use Modules\Core\Application\Notification\PushGateway;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Application\Notification\WahaWhatsAppWebGateway;
use Modules\Core\Application\Notification\WebPushGateway;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppTemplates;
use Modules\Core\Application\Notification\WhatsAppUsage;
use Modules\Core\Application\Notification\WhatsAppWebGateway;
use Modules\Core\Application\Portal\GuardianPortalLinks;
use Modules\Core\Application\Profile\ProfileSections;
use Modules\Core\Application\Settings\SettingRegistry;
use Modules\Core\Console\CreateAdminCommand;
use Modules\Core\Console\CreateSuperadminCommand;
use Modules\Core\Console\CreateTenantCommand;
use Modules\Core\Console\PruneAuditCommand;
use Modules\Core\Console\PruneUserNotificationsCommand;
use Modules\Core\Console\PruneWhatsAppMessagesCommand;
use Modules\Core\Console\PurgeTenantCommand;
use Modules\Core\Console\PushKeysCommand;
use Modules\Core\Console\SyncAccessCommand;
use Modules\Core\Console\WhatsAppTemplatesCommand;
use Modules\Core\Console\WhatsAppTestCommand;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Http\Middleware\EnsureWorkContext;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\ModuleServiceProvider;
use RuntimeException;
use Throwable;

/**
 * Modul Core: Tenancy, pohon lembaga, Person, User, Membership,
 * Authorization, scoped settings, dan Audit (PRD-000).
 *
 * Aturan dependency: Core tidak boleh bergantung pada modul bisnis apa pun.
 */
class CoreServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        // `scoped`: satu instance per request, otomatis direset di antara request.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(AccessScope::class);
        $this->app->scoped(AuthorizationService::class);

        // Katalog yang diisi modul saat boot; berlaku selama aplikasi hidup.
        $this->app->singleton(AccessCatalog::class);
        $this->app->singleton(SettingRegistry::class);
        $this->app->singleton(DashboardCards::class);
        $this->app->singleton(GuardianPortalLinks::class);
        $this->app->singleton(MembershipUses::class);
        // Penangan tap kartu kios dari modul (PRD-009).
        $this->app->singleton(KioskTapHandlers::class);
        $this->app->singleton(IdCardHolders::class);
        $this->app->singleton(ProfileSections::class);
        $this->app->singleton(EmailNotificationKinds::class);
        $this->app->singleton(WhatsAppTemplates::class);
        // Push ke HP/browser (PRD-016 NT-1); di test diganti pengirim tiruan.
        $this->app->bind(PushGateway::class, WebPushGateway::class);
        // Penyedia WhatsApp (PRD-010 DM-16): Kapso; di test diganti penyedia tiruan.
        $this->app->bind(WhatsAppGateway::class, KapsoWhatsAppGateway::class);
        // Jalur utama WA Web lewat WAHA (PRD-010 DM-17); Kapso jadi cadangan.
        $this->app->bind(WhatsAppWebGateway::class, WahaWhatsAppWebGateway::class);
    }

    public function boot(): void
    {
        parent::boot();

        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('work.context', EnsureWorkContext::class);

        $this->app->make(DashboardCards::class)->register('core.whatsapp_quota', fn (): ?array => $this->whatsappQuotaCard());
        $this->app->make(DashboardCards::class)->register('core.whatsapp_web_session', fn (): ?array => $this->whatsappWebSessionCard());

        CoreAccess::register($this->app->make(AccessCatalog::class));

        $this->registerGate();
        $this->registerAudit();
        $this->registerHealthCheck();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncAccessCommand::class,
                PruneAuditCommand::class,
                CreateSuperadminCommand::class,
                CreateAdminCommand::class,
                PurgeTenantCommand::class,
                CreateTenantCommand::class,
                PruneWhatsAppMessagesCommand::class,
                WhatsAppTestCommand::class,
                PruneUserNotificationsCommand::class,
                PushKeysCommand::class,
                WhatsAppTemplatesCommand::class,
            ]);
        }
    }

    /**
     * Jejak audit (OD-15): login/keluar lewat event auth, keamanan akun lewat observer User,
     * aksi lain langsung dari service. Log lama dihapus harian sesuai masa simpan (OD-16).
     */
    private function registerAudit(): void
    {
        Event::subscribe(AuthAuditSubscriber::class);
        Event::subscribe(PushDeviceSubscriber::class);
        User::observe(UserAuditObserver::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('educore:prune-audit')->dailyAt('02:00')->withoutOverlapping();
            // Notifikasi email (PRD-010 DM-15): antrean database diproses tiap menit, tanpa queue worker terpisah.
            // Bila server menjalankan worker sendiri (README §7.5), perintah ini hanya menemukan antrean kosong.
            $schedule->command('queue:work --queue=default,'.SendEmailNotification::BULK_QUEUE.' --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();
            $schedule->command('notifications:prune-whatsapp')->dailyAt('02:15')->withoutOverlapping();
            $schedule->command('notifications:prune-inbox')->dailyAt('02:20')->withoutOverlapping();
        });
    }

    /**
     * Kartu Beranda kuota WhatsApp (PRD-010 DM-16b): Admin Yayasan, saat pemakaian bulan ini >= 80% batas.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function whatsappQuotaCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();

        if ($context === null || ! $this->app->make(AuthorizationService::class)->inspectTarget(CoreAccess::SETTINGS_MANAGE, null, null)->allowed()) {
            return null;
        }

        $usage = $this->app->make(WhatsAppUsage::class);
        $percent = $usage->percent($context->tenantId);

        if ($percent === null || $percent < 80) {
            return null;
        }

        return [
            'key' => 'core.whatsapp_quota',
            'title' => $percent >= 100 ? 'Batas WhatsApp bulan ini tercapai' : 'Kuota WhatsApp hampir habis',
            'value' => $percent,
            'description' => $percent >= 100
                ? 'Pesan WhatsApp baru tidak dikirim (email tetap). Naikkan batas di Pemantauan WhatsApp.'
                : 'Persen dari batas pesan bulan ini sudah terpakai.',
            'href' => '/pemantauan-whatsapp',
            'tone' => $percent >= 100 ? 'danger' : 'warning',
        ];
    }

    /**
     * Kartu Beranda sesi WA Web (PRD-010 DM-17): Admin Yayasan, bila WAHA diatur tetapi sesinya tidak WORKING.
     * Nilai = pesan hari ini yang dialihkan ke Kapso.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function whatsappWebSessionCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $web = $this->app->make(WhatsAppWebGateway::class);

        if ($context === null || ! $web->isConfigured() || ! $this->app->make(AuthorizationService::class)->inspectTarget(CoreAccess::SETTINGS_MANAGE, null, null)->allowed()) {
            return null;
        }

        $status = $web->sessionStatus();

        if ($status === WhatsAppWebGateway::SESSION_WORKING) {
            return null;
        }

        $start = CarbonImmutable::now(BusinessClock::timezone())->startOfDay()->utc();
        $diverted = DB::table('whatsapp_messages')->where('tenant_id', $context->tenantId)->whereNotNull('fallback_reason')->where('created_at', '>=', $start)->count();

        return [
            'key' => 'core.whatsapp_web_session',
            'title' => 'Sesi WA Web terputus',
            'value' => $diverted,
            'description' => 'Pesan hari ini dialihkan ke Kapso. Status sesi: '.self::webSessionLabel($status).'. Periksa dashboard WAHA.',
            'href' => '/pemantauan-whatsapp',
            'tone' => 'danger',
        ];
    }

    private static function webSessionLabel(string $status): string
    {
        return match ($status) {
            WhatsAppWebGateway::SESSION_WORKING => 'tersambung',
            'SCAN_QR_CODE' => 'perlu scan QR ulang',
            'STARTING' => 'sedang menyala',
            'STOPPED' => 'berhenti',
            'FAILED' => 'gagal',
            WhatsAppWebGateway::SESSION_UNREACHABLE => 'server WAHA tidak terjangkau',
            default => strtolower($status),
        };
    }

    /**
     * `/up` ikut memeriksa koneksi database. Bila gagal, pesan yang tampil sengaja umum,
     * tanpa nama host, database, atau pesan SQL (PRD-000 §9, [LAMA] HR-016 §3).
     */
    private function registerHealthCheck(): void
    {
        Event::listen(DiagnosingHealth::class, function (): void {
            try {
                DB::select('select 1');
            } catch (Throwable) {
                throw new RuntimeException('Layanan sedang bermasalah.');
            }
        });
    }

    /**
     * Semua ability yang terdaftar di AccessCatalog dijawab oleh AuthorizationService
     * (PRD-000 §7.1, ADR-001). Ability lain (bukan permission katalog) diteruskan ke
     * gate/policy Laravel biasa. Superadmin tidak mendapat jalan pintas (OD-12).
     */
    private function registerGate(): void
    {
        Gate::before(/** @param array<int, mixed> $arguments */ function (mixed $user, string $ability, array $arguments): ?Response {
            if (! $this->app->make(AccessCatalog::class)->hasPermission($ability)) {
                return null;
            }

            if (! $user instanceof User) {
                return Response::deny('Anda tidak memiliki izin untuk tindakan ini.');
            }

            return $this->app->make(AuthorizationService::class)->inspect($user, $ability, $arguments[0] ?? null);
        });
    }
}
