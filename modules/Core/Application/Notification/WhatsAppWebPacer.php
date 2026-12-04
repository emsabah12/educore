<?php

namespace Modules\Core\Application\Notification;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;

/**
 * Pengaman nomor WA Web per yayasan (PRD-010 DM-17, OD-DA-43, OD-DA-44).
 *
 * - Batas harian: pesan saluran WAWEB hari ini (zona waktu yayasan) yang terkirim atau sedang dikirim. Bawaan 150,
 *   diatur Admin Yayasan (1–5.000). Sesudah tercapai, pesan hari itu lewat Kapso.
 * - Jeda acak 5–15 detik: tiap pesan memesan slot kirim berikutnya (`web_next_slot_at`) di bawah kunci per yayasan,
 *   sehingga beberapa worker pun tidak mengirim berdempetan.
 */
final class WhatsAppWebPacer
{
    public const DAILY_DEFAULT = 150;

    public const DAILY_MAX = 5000;

    public const GAP_MIN = 5;

    public const GAP_MAX = 15;

    /** Status yang dihitung ke batas harian (sedang dikirim atau sudah terkirim). */
    private const COUNTED = ['ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function dailyLimit(string $tenantId): int
    {
        $value = DB::table('whatsapp_settings')->where('tenant_id', $tenantId)->value('web_daily_limit');

        return $value === null ? self::DAILY_DEFAULT : (int) $value;
    }

    public function setDailyLimit(string $tenantId, int $limit, string $actorId): void
    {
        $old = $this->dailyLimit($tenantId);
        DB::table('whatsapp_settings')->upsert(
            [['tenant_id' => $tenantId, 'web_daily_limit' => $limit, 'updated_by' => $actorId, 'updated_at' => now()]],
            ['tenant_id'],
            ['web_daily_limit', 'updated_by', 'updated_at'],
        );
        $this->audit->record(AuditAction::WHATSAPP_DAILY_LIMIT_CHANGED, 'whatsapp_settings', $tenantId, ['batas_lama' => $old, 'batas_baru' => $limit], tenantId: $tenantId);
    }

    public function usedToday(string $tenantId): int
    {
        $start = CarbonImmutable::now(BusinessClock::timezone())->startOfDay()->utc();

        return DB::table('whatsapp_messages')->where('tenant_id', $tenantId)->where('channel', 'WAWEB')->whereIn('status', self::COUNTED)
            ->whereRaw('coalesce(sent_at, updated_at) >= ?', [$start])->count();
    }

    /**
     * Pesan slot kirim WA Web untuk satu pesan: tandai pesan sebagai saluran WAWEB lalu kembalikan berapa detik
     * harus menunggu. Null bila batas harian sudah tercapai (pesan tidak ditandai).
     */
    public function reserve(string $tenantId, string $messageId): ?int
    {
        return DB::transaction(function () use ($tenantId, $messageId): ?int {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['whatsapp-web:'.$tenantId]);

            if ($this->usedToday($tenantId) >= $this->dailyLimit($tenantId)) {
                return null;
            }

            $now = CarbonImmutable::now();
            $next = DB::table('whatsapp_settings')->where('tenant_id', $tenantId)->value('web_next_slot_at');
            $slot = $next === null ? $now : CarbonImmutable::parse((string) $next, 'UTC');
            $slot = $slot->lt($now) ? $now : $slot;

            DB::table('whatsapp_settings')->upsert(
                [['tenant_id' => $tenantId, 'web_next_slot_at' => $slot->addSeconds(random_int(self::GAP_MIN, self::GAP_MAX)), 'updated_at' => now()]],
                ['tenant_id'],
                ['web_next_slot_at'],
            );
            DB::table('whatsapp_messages')->where('id', $messageId)->update(['channel' => 'WAWEB', 'updated_at' => now()]);

            return max(0, (int) ceil($now->diffInSeconds($slot, false)));
        });
    }
}
