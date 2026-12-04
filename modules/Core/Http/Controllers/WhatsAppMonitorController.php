<?php

namespace Modules\Core\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\SendWhatsAppMessage;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppPhone;
use Modules\Core\Application\Notification\WhatsAppUsage;
use Modules\Core\Application\Notification\WhatsAppWebGateway;
use Modules\Core\Application\Notification\WhatsAppWebPacer;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;

/**
 * Pengaturan → Pemantauan WhatsApp (PRD-010 DM-16b, DM-17): pemakaian vs batas bulanan (semua saluran), perkiraan
 * biaya (hanya Kapso), status sesi & batas harian WA Web, jumlah per status, saluran, dan jenis, daftar pesan
 * gagal/terkena batas dengan Kirim ulang. Hanya Admin Yayasan (`core.settings.manage` di tingkat Yayasan). Isi
 * parameter pesan tidak ditampilkan.
 */
final class WhatsAppMonitorController
{
    private const STATUSES = ['ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA', 'GAGAL', 'BATAS', 'NONAKTIF'];

    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly WhatsAppUsage $usage,
        private readonly WhatsAppWebPacer $pacer,
    ) {}

    public function index(Request $request, EmailNotificationKinds $kinds, WhatsAppGateway $gateway, WhatsAppWebGateway $web): Response
    {
        $tenantId = $this->authorize();
        $months = $this->months();
        $month = $request->string('bulan')->value();
        $month = in_array($month, array_column($months, 'value'), true) ? $month : WhatsAppUsage::currentMonth();
        [$from, $to] = WhatsAppUsage::range($month);
        $base = fn () => DB::table('whatsapp_messages')->where('tenant_id', $tenantId)->where('created_at', '>=', $from)->where('created_at', '<', $to);

        $statuses = array_fill_keys(self::STATUSES, 0);

        foreach ($base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') as $status => $total) {
            $statuses[(string) $status] = (int) $total;
        }

        $byKind = [];

        foreach ($base()->whereIn('status', WhatsAppUsage::BILLED)->selectRaw('kind, count(*) as total')->groupBy('kind')->orderByDesc('total')->pluck('total', 'kind') as $kind => $total) {
            $byKind[] = ['label' => $kinds->label((string) $kind), 'total' => (int) $total];
        }

        $channels = ['WAWEB' => 0, 'KAPSO' => 0];

        foreach ($base()->whereIn('status', WhatsAppUsage::BILLED)->whereNotNull('channel')->selectRaw('channel, count(*) as total')->groupBy('channel')->pluck('total', 'channel') as $channel => $total) {
            $channels[(string) $channel] = (int) $total;
        }

        $isCurrent = $month === WhatsAppUsage::currentMonth();
        $problems = [];

        foreach (DB::table('whatsapp_messages as w')
            ->where('w.tenant_id', $tenantId)->where('w.created_at', '>=', $from)->where('w.created_at', '<', $to)
            ->whereIn('w.status', ['GAGAL', 'BATAS'])
            ->leftJoin('memberships as m', 'm.id', '=', 'w.membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->orderByDesc('w.created_at')->limit(100)
            ->get(['w.id', 'w.created_at', 'w.kind', 'w.phone', 'w.status', 'w.error', 'w.fallback_reason', 'p.name']) as $row) {
            $problems[] = [
                'id' => (string) $row->id,
                'at' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
                'name' => $row->name === null ? null : (string) $row->name,
                'phone' => WhatsAppPhone::mask((string) $row->phone),
                'kind' => $kinds->label((string) $row->kind),
                'status' => (string) $row->status,
                'error' => $row->error === null ? null : (string) $row->error,
                'fallback_reason' => $row->fallback_reason === null ? null : (string) $row->fallback_reason,
                'can_resend' => $isCurrent,
            ];
        }

        // Biaya hanya pesan yang terkirim lewat Kapso (OD-DA-42); WA Web tidak ditagih Meta.
        $billed = $channels['KAPSO'];
        $price = (float) config('services.kapso.price_per_message', 357);

        return Inertia::render('core/whatsapp-monitor', [
            'month' => $month,
            'months' => $months,
            'isCurrent' => $isCurrent,
            'configured' => $gateway->isConfigured(),
            'web' => $web->isConfigured() ? [
                'session' => $web->sessionStatus(fresh: true),
                'dailyLimit' => $this->pacer->dailyLimit($tenantId),
                'dailyUsed' => $this->pacer->usedToday($tenantId),
            ] : null,
            'dailyDefault' => WhatsAppWebPacer::DAILY_DEFAULT,
            'dailyMax' => WhatsAppWebPacer::DAILY_MAX,
            'channels' => $channels,
            'diverted' => $base()->whereNotNull('fallback_reason')->count(),
            'limit' => $this->usage->limit($tenantId),
            'limitMax' => WhatsAppUsage::LIMIT_MAX,
            'used' => $this->usage->used($tenantId, $month),
            'billed' => $billed,
            'price' => $price,
            'cost' => (int) round($billed * $price),
            'statuses' => $statuses,
            'byKind' => $byKind,
            'problems' => $problems,
        ]);
    }

    public function updateLimit(Request $request): RedirectResponse
    {
        $tenantId = $this->authorize();
        $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:'.WhatsAppUsage::LIMIT_MAX]], [
            'limit.integer' => 'Isi angka bulat, atau kosongkan untuk tanpa batas.',
            'limit.min' => 'Batas minimal 1 pesan, atau kosongkan untuk tanpa batas.',
            'limit.max' => 'Batas maksimal 1.000.000 pesan.',
        ]);
        $limit = $request->filled('limit') ? $request->integer('limit') : null;
        $this->usage->setLimit($tenantId, $limit, $this->actorId());

        Inertia::flash('toast', ['type' => 'success', 'message' => $limit === null ? 'Batas WhatsApp dihapus (tanpa batas).' : 'Batas WhatsApp disimpan: '.number_format($limit, 0, ',', '.').' pesan per bulan.']);

        return back();
    }

    public function updateDailyLimit(Request $request): RedirectResponse
    {
        $tenantId = $this->authorize();
        $request->validate(['daily_limit' => ['required', 'integer', 'min:1', 'max:'.WhatsAppWebPacer::DAILY_MAX]], [
            'daily_limit.required' => 'Isi batas harian WA Web.',
            'daily_limit.integer' => 'Isi angka bulat.',
            'daily_limit.min' => 'Batas harian minimal 1 pesan.',
            'daily_limit.max' => 'Batas harian maksimal 5.000 pesan.',
        ]);
        $limit = $request->integer('daily_limit');
        $this->pacer->setDailyLimit($tenantId, $limit, $this->actorId());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Batas harian WA Web disimpan: '.number_format($limit, 0, ',', '.').' pesan per hari.']);

        return back();
    }

    public function resend(string $message, AuditLogger $audit): RedirectResponse
    {
        $tenantId = $this->authorize();
        abort_unless(Str::isUuid($message), 404);
        [$from, $to] = WhatsAppUsage::range(WhatsAppUsage::currentMonth());

        $error = DB::transaction(function () use ($tenantId, $message, $from, $to, $audit): ?string {
            $row = DB::table('whatsapp_messages')->where('tenant_id', $tenantId)->where('id', $message)->lockForUpdate()->first(['status', 'created_at', 'kind']);

            if ($row === null) {
                abort(404);
            }

            $at = CarbonImmutable::parse((string) $row->created_at, 'UTC');

            if (! in_array($row->status, ['GAGAL', 'BATAS'], true) || $at->lt($from) || $at->gte($to)) {
                return 'Hanya pesan gagal atau terkena batas di bulan ini yang bisa dikirim ulang.';
            }

            if (! $this->usage->lockAndCheck($tenantId)) {
                return 'Batas pesan WhatsApp bulan ini sudah tercapai. Naikkan batas dulu.';
            }

            // Mulai dari awal: WA Web dicoba lagi (bila diatur), lalu Kapso.
            DB::table('whatsapp_messages')->where('id', $message)->update(['status' => 'ANTRE', 'error' => null, 'channel' => null, 'fallback_reason' => null, 'updated_at' => now()]);
            SendWhatsAppMessage::dispatch($message);
            $audit->record(AuditAction::WHATSAPP_RESENT, 'whatsapp_message', $message, ['jenis' => (string) $row->kind], tenantId: $tenantId);

            return null;
        });

        if ($error !== null) {
            return back()->withErrors(['form' => $error], "whatsapp-resend-{$message}");
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pesan dimasukkan ke antrean kirim ulang.']);

        return back();
    }

    private function authorize(): string
    {
        $this->authorization->inspectTarget(CoreAccess::SETTINGS_MANAGE, null, null)->authorize();

        return app(TenantContext::class)->require()->tenantId;
    }

    private function actorId(): string
    {
        return app(TenantContext::class)->require()->membershipId;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function months(): array
    {
        $now = CarbonImmutable::now(BusinessClock::timezone())->startOfMonth();
        $result = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $now->subMonths($i);
            $result[] = ['value' => $month->format('Y-m'), 'label' => self::MONTHS[$month->month - 1].' '.$month->year];
        }

        return $result;
    }
}
