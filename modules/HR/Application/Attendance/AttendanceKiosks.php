<?php

namespace Modules\HR\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Audit\HrAuditAction;
use Modules\HR\Domain\Attendance\Exceptions\AttendanceException;
use stdClass;

/**
 * Kios presensi tap kartu (PRD-001 §22.2, HR-11b; OD-HR-31 s.d. OD-HR-33).
 *
 * - Perangkat didaftarkan per lembaga oleh pengelola presensi; aplikasi memberi **kode aktivasi** 8 karakter
 *   (berlaku 24 jam, sekali pakai, hanya hash yang disimpan). Kode dimasukkan di PC kios → perangkat menerima **token**
 *   acak 64 heks dalam cookie (httpOnly, SameSite=Strict); database hanya menyimpan hash-nya.
 * - "Buat kode baru" memutus perangkat lama (token dihapus) sampai diaktifkan ulang. "Cabut" mematikan perangkat.
 * - Tap: kartu → pegawai aktif (AttendanceCards) → harus punya penempatan berjalan di lembaga kios atau lembaga di
 *   bawahnya [ASUMSI] → ManageAttendance::kioskTap.
 *
 * @phpstan-type Kiosk array{id: string, tenant_id: string, organization_id: string, organization: string, name: string}
 * @phpstan-type KioskRow array{id: string, name: string, status: string, state: string, activated_at: string|null, last_seen_at: string|null, code_expires_at: string|null}
 * @phpstan-type TapResult array{result: 'MASUK'|'PULANG'|'DIABAIKAN'|'TIDAK_DIKENAL'|'DITOLAK', name: string|null, time: string|null, late: int, early: int, message: string|null}
 */
final class AttendanceKiosks
{
    public const NAME_MAX = 60;

    public const CODE_HOURS = 24;

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceCards $cards,
        private readonly ManageAttendance $attendance,
    ) {}

    /**
     * @return array{id: string, code: string, expires_at: string}
     */
    public function create(string $tenantId, string $organizationId, string $name, ?string $membershipId): array
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw AttendanceException::make('name', 'Nama perangkat wajib diisi, maksimal '.self::NAME_MAX.' karakter (mis. "Ruang guru SMP").');
        }

        return DB::transaction(function () use ($tenantId, $organizationId, $name, $membershipId): array {
            [$code, $hash, $expires] = $this->newCode();
            $id = (string) Str::uuid7();

            DB::table('hr_attendance_kiosks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'name' => $name,
                'activation_code_hash' => $hash,
                'activation_expires_at' => $expires,
                'status' => 'AKTIF',
                'created_by_membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(HrAuditAction::KIOSK_CREATED, HrAuditAction::SUBJECT_KIOSK, $id, ['nama' => $name, 'lembaga' => $organizationId], organizationId: $organizationId, tenantId: $tenantId);

            return ['id' => $id, 'code' => $code, 'expires_at' => $expires->toIso8601String()];
        });
    }

    /**
     * Kode aktivasi baru; perangkat yang sedang aktif terputus sampai diaktifkan ulang.
     *
     * @return array{id: string, code: string, expires_at: string}
     */
    public function reissue(string $tenantId, string $kioskId, ?string $membershipId): array
    {
        return DB::transaction(function () use ($tenantId, $kioskId): array {
            $kiosk = $this->lockActive($tenantId, $kioskId);
            [$code, $hash, $expires] = $this->newCode();

            DB::table('hr_attendance_kiosks')->where('id', $kiosk->id)->update([
                'activation_code_hash' => $hash,
                'activation_expires_at' => $expires,
                'token_hash' => null,
                'activated_at' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(HrAuditAction::KIOSK_CODE_ISSUED, HrAuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: $tenantId);

            return ['id' => (string) $kiosk->id, 'code' => $code, 'expires_at' => $expires->toIso8601String()];
        });
    }

    public function revoke(string $tenantId, string $kioskId): void
    {
        DB::transaction(function () use ($tenantId, $kioskId): void {
            $kiosk = $this->lockActive($tenantId, $kioskId);

            DB::table('hr_attendance_kiosks')->where('id', $kiosk->id)->update([
                'status' => 'DICABUT',
                'revoked_at' => now(),
                'activation_code_hash' => null,
                'activation_expires_at' => null,
                'token_hash' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(HrAuditAction::KIOSK_REVOKED, HrAuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: $tenantId);
        });
    }

    /**
     * Tukar kode aktivasi dengan token perangkat (dipanggil dari PC kios, tanpa login).
     *
     * @return string token mentah untuk cookie
     */
    public function activate(string $code): string
    {
        $normalized = strtoupper((string) preg_replace('/[\s\-]+/', '', $code));

        if (preg_match('/^['.self::CODE_ALPHABET.']{8}$/', $normalized) !== 1) {
            throw AttendanceException::make('code', 'Kode aktivasi terdiri dari 8 huruf/angka, mis. K7P2-9XQM.');
        }

        return DB::transaction(function () use ($normalized): string {
            $kiosk = DB::table('hr_attendance_kiosks')
                ->where('activation_code_hash', hash('sha256', $normalized))
                ->where('status', 'AKTIF')
                ->lockForUpdate()
                ->first();

            if (! $kiosk instanceof stdClass || CarbonImmutable::parse((string) $kiosk->activation_expires_at)->isPast()) {
                throw AttendanceException::make('code', 'Kode aktivasi salah atau sudah kedaluwarsa. Minta kode baru ke petugas presensi.');
            }

            $token = bin2hex(random_bytes(32));
            DB::table('hr_attendance_kiosks')->where('id', $kiosk->id)->update([
                'token_hash' => hash('sha256', $token),
                'activated_at' => now(),
                'last_seen_at' => now(),
                'activation_code_hash' => null,
                'activation_expires_at' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(HrAuditAction::KIOSK_ACTIVATED, HrAuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: (string) $kiosk->tenant_id);

            return $token;
        });
    }

    /**
     * Perangkat aktif pemilik token cookie, atau null.
     *
     * @return Kiosk|null
     */
    public function fromToken(?string $token): ?array
    {
        if ($token === null || preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        $row = DB::table('hr_attendance_kiosks as k')
            ->join('organizations as o', 'o.id', '=', 'k.organization_id')
            ->where('k.token_hash', hash('sha256', $token))
            ->where('k.status', 'AKTIF')
            ->first(['k.id', 'k.tenant_id', 'k.organization_id', 'k.name', 'k.last_seen_at', 'o.name as organization']);

        if (! $row instanceof stdClass) {
            return null;
        }

        // Tanda "terakhir terlihat" untuk halaman pengelola; cukup diperbarui tiap 5 menit.
        if ($row->last_seen_at === null || CarbonImmutable::parse((string) $row->last_seen_at)->lt(CarbonImmutable::now()->subMinutes(5))) {
            DB::table('hr_attendance_kiosks')->where('id', $row->id)->update(['last_seen_at' => now()]);
        }

        return [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'organization' => (string) $row->organization,
            'name' => (string) $row->name,
        ];
    }

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult
     */
    public function tap(array $kiosk, string $uid): array
    {
        $employeeId = $this->cards->ownerOf($kiosk['tenant_id'], $uid);

        if ($employeeId === null) {
            return self::result('TIDAK_DIKENAL', null, 'Kartu belum terdaftar. Hubungi petugas presensi.');
        }

        $name = (string) DB::table('hr_employees as e')
            ->join('memberships as m', 'm.id', '=', 'e.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('e.id', $employeeId)
            ->value('p.name');

        if (! $this->worksUnder($employeeId, $kiosk['organization_id'])) {
            return self::result('DITOLAK', $name, "Anda tidak terdaftar sebagai pegawai {$kiosk['organization']}. Absen di kios lembaga Anda.");
        }

        try {
            $tap = $this->attendance->kioskTap($kiosk['tenant_id'], $employeeId, $kiosk['organization_id'], $kiosk['name']);
        } catch (AttendanceException $exception) {
            return self::result('DITOLAK', $name, $exception->getMessage());
        }

        return [
            'result' => $tap['result'],
            'name' => $name,
            'time' => ManageAttendance::display($tap['time']),
            'late' => $tap['late'],
            'early' => $tap['early'],
            'message' => $tap['message'],
        ];
    }

    /**
     * @return list<KioskRow>
     */
    public function forOrganization(string $tenantId, string $organizationId): array
    {
        $rows = DB::table('hr_attendance_kiosks')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->orderBy('status')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $state = match (true) {
                $row->status !== 'AKTIF' => 'DICABUT',
                $row->token_hash !== null => 'TERHUBUNG',
                $row->activation_expires_at !== null && CarbonImmutable::parse((string) $row->activation_expires_at)->isFuture() => 'MENUNGGU_AKTIVASI',
                default => 'KODE_KEDALUWARSA',
            };

            $result[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'status' => (string) $row->status,
                'state' => $state,
                'activated_at' => self::iso($row->activated_at),
                'last_seen_at' => self::iso($row->last_seen_at),
                'code_expires_at' => $state === 'MENUNGGU_AKTIVASI' ? self::iso($row->activation_expires_at) : null,
            ];
        }

        return $result;
    }

    public function organizationOf(string $tenantId, string $kioskId): ?string
    {
        if (! Str::isUuid($kioskId)) {
            return null;
        }

        $organizationId = DB::table('hr_attendance_kiosks')->where('tenant_id', $tenantId)->where('id', $kioskId)->value('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }

    /**
     * Pegawai punya penempatan berjalan di lembaga kios atau lembaga di bawahnya.
     */
    private function worksUnder(string $employeeId, string $organizationId): bool
    {
        $today = BusinessClock::todayString();

        return DB::table('hr_placements as pl')
            ->join('organization_closure as c', 'c.descendant_id', '=', 'pl.organization_id')
            ->where('pl.employee_id', $employeeId)
            ->where('c.ancestor_id', $organizationId)
            ->where('pl.start_date', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('pl.end_date')->orWhere('pl.end_date', '>=', $today))
            ->exists();
    }

    private function lockActive(string $tenantId, string $kioskId): stdClass
    {
        $kiosk = Str::isUuid($kioskId)
            ? DB::table('hr_attendance_kiosks')->where('tenant_id', $tenantId)->where('id', $kioskId)->lockForUpdate()->first()
            : null;

        if (! $kiosk instanceof stdClass) {
            throw AttendanceException::make('form', 'Perangkat tidak ditemukan.');
        }

        if ($kiosk->status !== 'AKTIF') {
            throw AttendanceException::make('form', 'Perangkat ini sudah dicabut.');
        }

        return $kiosk;
    }

    /**
     * @return array{0: string, 1: string, 2: CarbonImmutable} kode tampil "XXXX-XXXX", hash, kedaluwarsa
     */
    private function newCode(): array
    {
        $raw = '';

        for ($i = 0; $i < 8; $i++) {
            $raw .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return [substr($raw, 0, 4).'-'.substr($raw, 4), hash('sha256', $raw), CarbonImmutable::now()->addHours(self::CODE_HOURS)];
    }

    /**
     * @param  'TIDAK_DIKENAL'|'DITOLAK'  $result
     * @return TapResult
     */
    private static function result(string $result, ?string $name, string $message): array
    {
        return ['result' => $result, 'name' => $name, 'time' => null, 'late' => 0, 'early' => 0, 'message' => $message];
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->toIso8601String();
    }
}
