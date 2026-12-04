<?php

namespace Modules\Core\Application\Notification;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;

/**
 * Pemakaian & batas WhatsApp per yayasan per bulan (PRD-010 DM-16b, OD-DA-36, OD-DA-37).
 *
 * - Terpakai = pesan ANTRE + TERKIRIM + DITERIMA + DIBACA bulan itu (GAGAL, NONAKTIF, BATAS tidak dihitung).
 * - Ditagih (perkiraan biaya) = TERKIRIM + DITERIMA + DIBACA.
 * - Bulan menurut zona waktu yayasan; batas kosong = tanpa batas.
 */
final class WhatsAppUsage
{
    public const COUNTED = ['ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA'];

    public const BILLED = ['TERKIRIM', 'DITERIMA', 'DIBACA'];

    public const LIMIT_MAX = 1000000;

    public function __construct(private readonly AuditLogger $audit) {}

    public function limit(string $tenantId): ?int
    {
        $value = DB::table('whatsapp_settings')->where('tenant_id', $tenantId)->value('monthly_limit');

        return $value === null ? null : (int) $value;
    }

    public function setLimit(string $tenantId, ?int $limit, string $actorId): void
    {
        $old = $this->limit($tenantId);
        DB::table('whatsapp_settings')->upsert(
            [['tenant_id' => $tenantId, 'monthly_limit' => $limit, 'updated_by' => $actorId, 'updated_at' => now()]],
            ['tenant_id'],
            ['monthly_limit', 'updated_by', 'updated_at'],
        );
        $this->audit->record(AuditAction::WHATSAPP_LIMIT_CHANGED, 'whatsapp_settings', $tenantId, ['batas_lama' => $old, 'batas_baru' => $limit], tenantId: $tenantId);
    }

    /**
     * Batas waktu bulan (UTC) untuk 'Y-m' di zona waktu yayasan.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', BusinessClock::timezone());

        if (! $start instanceof CarbonImmutable) {
            $start = CarbonImmutable::now(BusinessClock::timezone())->startOfMonth();
        }

        return [$start->utc(), $start->addMonth()->utc()];
    }

    public static function currentMonth(): string
    {
        return CarbonImmutable::now(BusinessClock::timezone())->format('Y-m');
    }

    public function used(string $tenantId, ?string $month = null): int
    {
        [$from, $to] = self::range($month ?? self::currentMonth());

        return DB::table('whatsapp_messages')->where('tenant_id', $tenantId)->whereIn('status', self::COUNTED)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
    }

    /**
     * Kunci per yayasan (di dalam transaksi pemanggil) lalu jawab: masih boleh mengantrekan $count pesan lagi?
     */
    public function lockAndCheck(string $tenantId, int $count = 1): bool
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['whatsapp-quota:'.$tenantId]);
        $limit = $this->limit($tenantId);

        return $limit === null || $this->used($tenantId) + $count <= $limit;
    }

    /**
     * Persentase pemakaian bulan berjalan terhadap batas (null bila tanpa batas).
     */
    public function percent(string $tenantId): ?int
    {
        $limit = $this->limit($tenantId);

        return $limit === null ? null : (int) floor($this->used($tenantId) * 100 / $limit);
    }
}
