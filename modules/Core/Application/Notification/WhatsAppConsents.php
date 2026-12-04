<?php

namespace Modules\Core\Application\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;

/**
 * Persetujuan menerima notifikasi WhatsApp (PRD-010 DM-16, OD-DA-33). Per keanggotaan; dicatat petugas (orang tua)
 * atau oleh pemiliknya sendiri; dicabut petugas, pemilik, atau lewat balasan BERHENTI/STOP. Riwayat tidak dihapus.
 */
final class WhatsAppConsents
{
    public const SOURCE_STAFF = 'PETUGAS';

    public const SOURCE_SELF = 'MANDIRI';

    public const SOURCE_REPLY = 'BALASAN';

    public const SUBJECT = 'whatsapp_consent';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Waktu persetujuan aktif (ISO 8601) atau null.
     */
    public function activeSince(string $tenantId, string $membershipId): ?string
    {
        $at = DB::table('whatsapp_consents')->where('tenant_id', $tenantId)->where('membership_id', $membershipId)->whereNull('revoked_at')->value('consented_at');

        return $at === null ? null : (string) $at;
    }

    /**
     * @param  list<string>  $membershipIds
     * @return array<string, string> membership → waktu persetujuan
     */
    public function activeAmong(string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('whatsapp_consents')->where('tenant_id', $tenantId)->whereIn('membership_id', $membershipIds)->whereNull('revoked_at')->get(['membership_id', 'consented_at']) as $row) {
            $result[(string) $row->membership_id] = (string) $row->consented_at;
        }

        return $result;
    }

    public function grant(string $tenantId, string $membershipId, string $source, ?string $actorId): void
    {
        DB::transaction(function () use ($tenantId, $membershipId, $source, $actorId): void {
            DB::table('memberships')->where('id', $membershipId)->lockForUpdate()->value('id');

            if ($this->activeSince($tenantId, $membershipId) !== null) {
                return;
            }

            DB::table('whatsapp_consents')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'membership_id' => $membershipId,
                'source' => $source, 'consented_at' => now(), 'recorded_by' => $actorId,
            ]);
            $this->audit->record(AuditAction::WHATSAPP_CONSENT_GRANTED, self::SUBJECT, $membershipId, ['sumber' => $source], tenantId: $tenantId);
        });
    }

    public function revoke(string $tenantId, string $membershipId, string $source, ?string $actorId): void
    {
        $changed = DB::table('whatsapp_consents')->where('tenant_id', $tenantId)->where('membership_id', $membershipId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoke_source' => $source, 'revoked_by' => $actorId]);

        if ($changed > 0) {
            $this->audit->record(AuditAction::WHATSAPP_CONSENT_REVOKED, self::SUBJECT, $membershipId, ['sumber' => $source], tenantId: $tenantId);
        }
    }

    /**
     * Balasan BERHENTI/STOP dari sebuah nomor: cabut semua persetujuan aktif milik orang bernomor itu.
     *
     * @return int jumlah persetujuan yang dicabut
     */
    public function revokeByPhone(string $phone): int
    {
        $count = 0;

        foreach (DB::table('whatsapp_consents as c')
            ->join('memberships as m', 'm.id', '=', 'c.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->whereNull('c.revoked_at')->whereNotNull('p.phone')
            ->get(['c.tenant_id', 'c.membership_id', 'p.phone']) as $row) {
            if (WhatsAppPhone::normalize((string) $row->phone) === $phone) {
                $this->revoke((string) $row->tenant_id, (string) $row->membership_id, self::SOURCE_REPLY, null);
                $count++;
            }
        }

        return $count;
    }
}
