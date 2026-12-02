<?php

namespace Modules\Dormitory\Application\Permit;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Dormitory\Domain\Permit\PermitKind;
use Modules\Dormitory\Domain\Permit\PermitStatus;

/**
 * Surat izin santri ber-QR dan halaman cek keasliannya (PRD-010 §5.5, DM-9b).
 *
 * - Surat hanya untuk izin yang sudah disetujui (Disetujui, Keluar, Kembali). Isi lengkap untuk kertas yang dibawa
 *   santri: keperluan, tujuan, penjemput, penyetuju.
 * - Halaman cek (tanpa login, dipindai petugas gerbang) sengaja minimal: keadaan surat, jenis, yayasan, lembaga, asrama,
 *   nama santri disamarkan, rencana keluar & kembali. Tanpa keperluan, tujuan, penjemput, kamar, atau catatan.
 *
 * @phpstan-type PermitLetter array{id: string, organization_id: string, room_id: string, tenant: string, organization: string, dormitory: string, room: string, name: string, kind: string, kind_label: string, purpose: string, destination: string|null, planned_out_at: string, planned_return_at: string, pickup_name: string|null, pickup_relation: string|null, status: string, status_label: string, requested_by_name: string|null, decided_by_name: string|null, decided_at: string|null, decision_note: string|null, out_at: string|null, returned_at: string|null, verify_url: string, verify_qr: string}
 * @phpstan-type VerifiedPermit array{state: 'BERLAKU'|'TERLAMBAT'|'SELESAI'|'KEDALUWARSA'|'BELUM_DISETUJUI'|'TIDAK_BERLAKU', kind_label: string, tenant: string, organization: string, dormitory: string, student: string, planned_out_at: string, planned_return_at: string}
 */
final class PermitLetters
{
    /** Status izin yang suratnya boleh dicetak. */
    public const PRINTABLE = [PermitStatus::Approved, PermitStatus::Out, PermitStatus::Returned];

    public static function url(string $token): string
    {
        return VerificationLinks::url('cek/izin/'.$token);
    }

    /**
     * Data surat izin satu izin di yayasan ini. Null bila tidak ada atau belum/tidak disetujui.
     *
     * @return PermitLetter|null
     */
    public function find(string $tenantId, string $permitId): ?array
    {
        if (! Str::isUuid($permitId)) {
            return null;
        }

        $row = DB::table('dm_permits as pm')
            ->join('tenants as t', 't.id', '=', 'pm.tenant_id')
            ->join('organizations as o', 'o.id', '=', 'pm.organization_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pm.dormitory_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pm.room_id')
            ->join('memberships as m', 'm.id', '=', 'pm.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->leftJoin('memberships as rm', 'rm.id', '=', 'pm.requested_by')
            ->leftJoin('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as dmm', 'dmm.id', '=', 'pm.decided_by')
            ->leftJoin('persons as dp', 'dp.id', '=', 'dmm.person_id')
            ->where('pm.tenant_id', $tenantId)
            ->where('pm.id', $permitId)
            ->whereIn('pm.status', array_map(fn (PermitStatus $status): string => $status->value, self::PRINTABLE))
            ->first([
                'pm.*', 't.name as tenant', 'o.name as organization', 'd.name as dormitory', 'r.code as room', 'p.name',
                'rp.name as requested_by_name', 'dp.name as decided_by_name',
            ]);

        if ($row === null) {
            return null;
        }

        $status = PermitStatus::from((string) $row->status);
        $url = self::url((string) $row->verify_token);

        return [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'room_id' => (string) $row->room_id,
            'tenant' => (string) $row->tenant,
            'organization' => (string) $row->organization,
            'dormitory' => (string) $row->dormitory,
            'room' => (string) $row->room,
            'name' => (string) $row->name,
            'kind' => (string) $row->kind,
            'kind_label' => PermitKind::from((string) $row->kind)->label(),
            'purpose' => (string) $row->purpose,
            'destination' => self::nullable($row->destination),
            'planned_out_at' => self::iso($row->planned_out_at),
            'planned_return_at' => self::iso($row->planned_return_at),
            'pickup_name' => self::nullable($row->pickup_name),
            'pickup_relation' => self::nullable($row->pickup_relation),
            'status' => $status->value,
            'status_label' => $status->label(),
            'requested_by_name' => self::nullable($row->requested_by_name),
            'decided_by_name' => self::nullable($row->decided_by_name),
            'decided_at' => $row->decided_at === null ? null : self::iso($row->decided_at),
            'decision_note' => self::nullable($row->decision_note),
            'out_at' => $row->out_at === null ? null : self::iso($row->out_at),
            'returned_at' => $row->returned_at === null ? null : self::iso($row->returned_at),
            'verify_url' => $url,
            'verify_qr' => VerificationLinks::qrDataUri($url),
        ];
    }

    /**
     * Data cek keaslian dari kode QR, lintas yayasan (pemindai tidak login). Null bila kode tidak dikenal.
     *
     * @return VerifiedPermit|null
     */
    public function verify(string $token): ?array
    {
        if (! VerificationLinks::isToken($token)) {
            return null;
        }

        $row = DB::table('dm_permits as pm')
            ->join('tenants as t', 't.id', '=', 'pm.tenant_id')
            ->join('organizations as o', 'o.id', '=', 'pm.organization_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pm.dormitory_id')
            ->join('memberships as m', 'm.id', '=', 'pm.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('pm.verify_token', $token)
            ->first(['pm.kind', 'pm.status', 'pm.planned_out_at', 'pm.planned_return_at', 't.name as tenant', 'o.name as organization', 'd.name as dormitory', 'p.name']);

        if ($row === null) {
            return null;
        }

        $plannedReturn = CarbonImmutable::parse((string) $row->planned_return_at);
        $passed = $plannedReturn->lt(CarbonImmutable::now());
        $state = match (PermitStatus::from((string) $row->status)) {
            PermitStatus::Pending => 'BELUM_DISETUJUI',
            // Disetujui tetapi tidak pernah berangkat sampai rencana kembali lewat → surat tidak dipakai lagi [ASUMSI].
            PermitStatus::Approved => $passed ? 'KEDALUWARSA' : 'BERLAKU',
            PermitStatus::Out => $passed ? 'TERLAMBAT' : 'BERLAKU',
            PermitStatus::Returned => 'SELESAI',
            PermitStatus::Rejected, PermitStatus::Cancelled => 'TIDAK_BERLAKU',
        };

        return [
            'state' => $state,
            'kind_label' => PermitKind::from((string) $row->kind)->label(),
            'tenant' => (string) $row->tenant,
            'organization' => (string) $row->organization,
            'dormitory' => (string) $row->dormitory,
            'student' => VerificationLinks::maskName((string) $row->name),
            'planned_out_at' => self::iso($row->planned_out_at),
            'planned_return_at' => $plannedReturn->toIso8601String(),
        ];
    }

    private static function iso(mixed $value): string
    {
        return CarbonImmutable::parse((string) $value)->toIso8601String();
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
