<?php

namespace Modules\Core\Application\IdCard;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Core\Support\BusinessClock;

/**
 * Kode QR cek keaslian kartu identitas (PRD-012 KT-2 §4.5). Satu kode berlaku per orang × lembaga × jenis kartu:
 * cetak ulang memakai kode yang sama (memperbarui masa berlaku); "kode baru" membatalkan kartu lama yang hilang,
 * lalu cetak berikutnya membuat kode baru. Pemanggil (modul) wajib memeriksa izin.
 */
final class IdCards
{
    public const VERIFY_PATH = 'cek-kartu';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly IdCardHolders $holders,
    ) {}

    /**
     * Kartu berlaku (sudah pernah dicetak) per keanggotaan.
     *
     * @param  array<string>  $membershipIds
     * @return array<string, array{printed_at: string, valid_until: string}>
     */
    public function current(string $tenantId, string $organizationId, string $kind, array $membershipIds): array
    {
        $result = [];

        foreach (array_chunk($membershipIds, 1000) as $chunk) {
            $rows = DB::table('id_cards')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organizationId)
                ->where('kind', $kind)
                ->whereNull('replaced_at')
                ->whereIn('membership_id', $chunk)
                ->get(['membership_id', 'printed_at', 'valid_until']);

            foreach ($rows as $row) {
                $result[(string) $row->membership_id] = [
                    'printed_at' => (string) $row->printed_at,
                    'valid_until' => substr((string) $row->valid_until, 0, 10),
                ];
            }
        }

        return $result;
    }

    /**
     * Catat cetak kartu untuk banyak orang sekaligus; kembalikan kode QR per keanggotaan.
     *
     * @param  array<string>  $membershipIds
     * @return array<string, string> keanggotaan → kode
     */
    public function issue(string $tenantId, string $organizationId, string $kind, array $membershipIds, string $validUntil, ?string $issuerMembershipId): array
    {
        return DB::transaction(function () use ($tenantId, $organizationId, $kind, $membershipIds, $validUntil, $issuerMembershipId): array {
            $tokens = [];

            foreach ($membershipIds as $membershipId) {
                $existing = DB::table('id_cards')
                    ->where('tenant_id', $tenantId)
                    ->where('membership_id', $membershipId)
                    ->where('organization_id', $organizationId)
                    ->where('kind', $kind)
                    ->whereNull('replaced_at')
                    ->lockForUpdate()
                    ->first(['id', 'verify_token']);

                if ($existing !== null) {
                    DB::table('id_cards')->where('id', $existing->id)->update([
                        'valid_until' => $validUntil,
                        'printed_at' => now(),
                        'issued_by_membership_id' => $issuerMembershipId,
                        'updated_at' => now(),
                    ]);
                    $tokens[$membershipId] = (string) $existing->verify_token;

                    continue;
                }

                $id = (string) Str::uuid7();
                DB::table('id_cards')->insert([
                    'id' => $id,
                    'tenant_id' => $tenantId,
                    'membership_id' => $membershipId,
                    'organization_id' => $organizationId,
                    'kind' => $kind,
                    'valid_until' => $validUntil,
                    'issued_by_membership_id' => $issuerMembershipId,
                    'printed_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $tokens[$membershipId] = (string) DB::table('id_cards')->where('id', $id)->value('verify_token');
            }

            $this->audit->record(
                AuditAction::ID_CARD_PRINTED,
                AuditLogger::SUBJECT_ORGANIZATION,
                $organizationId,
                ['jenis' => $kind, 'jumlah' => count($membershipIds), 'berlaku_sampai' => $validUntil],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return $tokens;
        });
    }

    /**
     * Batalkan kartu yang berlaku (mis. hilang): QR lama menjadi "tidak berlaku"; cetak berikutnya membuat kode baru.
     *
     * @return bool false bila memang belum ada kartu berlaku
     */
    public function replace(string $tenantId, string $organizationId, string $kind, string $membershipId): bool
    {
        return DB::transaction(function () use ($tenantId, $organizationId, $kind, $membershipId): bool {
            $updated = DB::table('id_cards')
                ->where('tenant_id', $tenantId)
                ->where('membership_id', $membershipId)
                ->where('organization_id', $organizationId)
                ->where('kind', $kind)
                ->whereNull('replaced_at')
                ->update(['replaced_at' => now(), 'updated_at' => now()]);

            if ($updated > 0) {
                $this->audit->record(
                    AuditAction::ID_CARD_REPLACED,
                    AuditAction::SUBJECT_MEMBERSHIP,
                    $membershipId,
                    ['jenis' => $kind],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
            }

            return $updated > 0;
        });
    }

    public static function verifyUrl(string $token): string
    {
        return VerificationLinks::url(self::VERIFY_PATH.'/'.$token);
    }

    /**
     * Halaman cek publik: isi minimal (nama disamarkan, lembaga, jenis, kelas/jabatan, masa berlaku, status).
     *
     * @return array{valid: bool, reason: string|null, kind: string, tenant: string, organization: string, holder: string, detail_label: string|null, detail: string|null, valid_until: string}|null
     */
    public function verify(string $token): ?array
    {
        if (! VerificationLinks::isToken($token)) {
            return null;
        }

        $row = DB::table('id_cards as c')
            ->join('memberships as m', 'm.id', '=', 'c.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->join('tenants as t', 't.id', '=', 'c.tenant_id')
            ->where('c.verify_token', $token)
            ->first(['c.tenant_id', 'c.membership_id', 'c.organization_id', 'c.kind', 'c.valid_until', 'c.replaced_at', 'p.name', 'o.name as organization', 't.name as tenant']);

        if ($row === null) {
            return null;
        }

        $kind = (string) $row->kind;
        $validUntil = substr((string) $row->valid_until, 0, 10);
        $holder = $this->holders->resolve($kind, (string) $row->tenant_id, (string) $row->membership_id, (string) $row->organization_id);

        $reason = match (true) {
            $row->replaced_at !== null => 'Kartu ini sudah diganti dengan kartu baru.',
            $validUntil < BusinessClock::todayString() => 'Masa berlaku kartu sudah habis.',
            $holder === null || ! $holder['active'] => 'Pemegang kartu tidak lagi terdaftar aktif di lembaga ini.',
            default => null,
        };

        return [
            'valid' => $reason === null,
            'reason' => $reason,
            'kind' => $kind === IdCardKind::STUDENT ? 'Kartu siswa/santri' : 'Kartu pegawai',
            'tenant' => (string) $row->tenant,
            'organization' => (string) $row->organization,
            'holder' => VerificationLinks::maskName((string) $row->name),
            'detail_label' => $holder['detail_label'] ?? null,
            'detail' => $holder['detail'] ?? null,
            'valid_until' => $validUntil,
        ];
    }
}
