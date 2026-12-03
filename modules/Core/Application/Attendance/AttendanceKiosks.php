<?php

namespace Modules\Core\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use stdClass;

/**
 * Kios presensi tap kartu (PRD-009 KR-1; asal PRD-001 §22.2 HR-11b, OD-HR-31). Milik Core agar satu perangkat
 * melayani pegawai, siswa, dan santri.
 *
 * - Perangkat didaftarkan per lembaga oleh pengelola presensi; aplikasi memberi **kode aktivasi** 8 karakter
 *   (berlaku 24 jam, sekali pakai, hanya hash yang disimpan). Kode dimasukkan di PC kios → perangkat menerima **token**
 *   acak 64 heks dalam cookie (httpOnly, SameSite=Strict); database hanya menyimpan hash-nya.
 * - "Buat kode baru" memutus perangkat lama (token dihapus) sampai diaktifkan ulang. "Cabut" mematikan perangkat.
 * - **Mode**: SEKOLAH (pegawai & siswa lembaga kios) atau ASRAMA (santri satu asrama, `dormitory_id`).
 * - Tap: kartu → keanggotaan (AttendanceCards) → penangan modul (KioskTapHandlers). Tidak ada penangan yang
 *   menerima → "tidak terdaftar di lembaga ini".
 *
 * @phpstan-type Kiosk array{id: string, tenant_id: string, organization_id: string, organization: string, name: string, mode: string, dormitory_id: string|null}
 * @phpstan-type KioskRow array{id: string, name: string, mode: string, dormitory_id: string|null, status: string, state: string, activated_at: string|null, last_seen_at: string|null, code_expires_at: string|null}
 * @phpstan-type TapResult array{result: 'MASUK'|'PULANG'|'DIABAIKAN'|'TIDAK_DIKENAL'|'DITOLAK', name: string|null, time: string|null, late: int, early: int, message: string|null}
 */
final class AttendanceKiosks
{
    public const NAME_MAX = 60;

    public const CODE_HOURS = 24;

    public const MODE_SCHOOL = 'SEKOLAH';

    public const MODE_DORMITORY = 'ASRAMA';

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceCards $cards,
        private readonly KioskTapHandlers $handlers,
    ) {}

    /**
     * @return array{id: string, code: string, expires_at: string}
     */
    public function create(string $tenantId, string $organizationId, string $name, ?string $membershipId, string $mode = self::MODE_SCHOOL, ?string $dormitoryId = null): array
    {
        if (($mode === self::MODE_SCHOOL) !== ($dormitoryId === null) || ! in_array($mode, [self::MODE_SCHOOL, self::MODE_DORMITORY], true)) {
            throw AttendanceCardException::make('form', 'Jenis kios tidak dikenal.');
        }

        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw AttendanceCardException::make('name', 'Nama perangkat wajib diisi, maksimal '.self::NAME_MAX.' karakter (mis. "Ruang guru SMP").');
        }

        return DB::transaction(function () use ($tenantId, $organizationId, $name, $membershipId, $mode, $dormitoryId): array {
            [$code, $hash, $expires] = $this->newCode();
            $id = (string) Str::uuid7();

            DB::table('attendance_kiosks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'mode' => $mode,
                'dormitory_id' => $dormitoryId,
                'name' => $name,
                'activation_code_hash' => $hash,
                'activation_expires_at' => $expires,
                'status' => 'AKTIF',
                'created_by_membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(AuditAction::KIOSK_CREATED, AuditAction::SUBJECT_KIOSK, $id, ['nama' => $name, 'lembaga' => $organizationId], organizationId: $organizationId, tenantId: $tenantId);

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

            DB::table('attendance_kiosks')->where('id', $kiosk->id)->update([
                'activation_code_hash' => $hash,
                'activation_expires_at' => $expires,
                'token_hash' => null,
                'activated_at' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(AuditAction::KIOSK_CODE_ISSUED, AuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: $tenantId);

            return ['id' => (string) $kiosk->id, 'code' => $code, 'expires_at' => $expires->toIso8601String()];
        });
    }

    public function revoke(string $tenantId, string $kioskId): void
    {
        DB::transaction(function () use ($tenantId, $kioskId): void {
            $kiosk = $this->lockActive($tenantId, $kioskId);

            DB::table('attendance_kiosks')->where('id', $kiosk->id)->update([
                'status' => 'DICABUT',
                'revoked_at' => now(),
                'activation_code_hash' => null,
                'activation_expires_at' => null,
                'token_hash' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(AuditAction::KIOSK_REVOKED, AuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: $tenantId);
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
            throw AttendanceCardException::make('code', 'Kode aktivasi terdiri dari 8 huruf/angka, mis. K7P2-9XQM.');
        }

        return DB::transaction(function () use ($normalized): string {
            $kiosk = DB::table('attendance_kiosks')
                ->where('activation_code_hash', hash('sha256', $normalized))
                ->where('status', 'AKTIF')
                ->lockForUpdate()
                ->first();

            if (! $kiosk instanceof stdClass || CarbonImmutable::parse((string) $kiosk->activation_expires_at)->isPast()) {
                throw AttendanceCardException::make('code', 'Kode aktivasi salah atau sudah kedaluwarsa. Minta kode baru ke petugas presensi.');
            }

            $token = bin2hex(random_bytes(32));
            DB::table('attendance_kiosks')->where('id', $kiosk->id)->update([
                'token_hash' => hash('sha256', $token),
                'activated_at' => now(),
                'last_seen_at' => now(),
                'activation_code_hash' => null,
                'activation_expires_at' => null,
                'updated_at' => now(),
            ]);

            $this->audit->record(AuditAction::KIOSK_ACTIVATED, AuditAction::SUBJECT_KIOSK, (string) $kiosk->id, ['nama' => (string) $kiosk->name], organizationId: (string) $kiosk->organization_id, tenantId: (string) $kiosk->tenant_id);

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

        $row = DB::table('attendance_kiosks as k')
            ->join('organizations as o', 'o.id', '=', 'k.organization_id')
            ->where('k.token_hash', hash('sha256', $token))
            ->where('k.status', 'AKTIF')
            ->first(['k.id', 'k.tenant_id', 'k.organization_id', 'k.name', 'k.mode', 'k.dormitory_id', 'k.last_seen_at', 'o.name as organization']);

        if (! $row instanceof stdClass) {
            return null;
        }

        // Tanda "terakhir terlihat" untuk halaman pengelola; cukup diperbarui tiap 5 menit.
        if ($row->last_seen_at === null || CarbonImmutable::parse((string) $row->last_seen_at)->lt(CarbonImmutable::now()->subMinutes(5))) {
            DB::table('attendance_kiosks')->where('id', $row->id)->update(['last_seen_at' => now()]);
        }

        return [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'organization' => (string) $row->organization,
            'name' => (string) $row->name,
            'mode' => (string) $row->mode,
            'dormitory_id' => $row->dormitory_id === null ? null : (string) $row->dormitory_id,
        ];
    }

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult
     */
    public function tap(array $kiosk, string $uid): array
    {
        $membershipId = $this->cards->ownerOf($kiosk['tenant_id'], $uid);

        if ($membershipId === null) {
            return self::result('TIDAK_DIKENAL', null, 'Kartu belum terdaftar. Hubungi petugas presensi.');
        }

        $name = (string) DB::table('memberships as m')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('m.id', $membershipId)
            ->value('p.name');

        return $this->handlers->handle($kiosk, $membershipId, $name)
            ?? self::result('DITOLAK', $name, $kiosk['mode'] === self::MODE_DORMITORY
                ? "Anda tidak tercatat sebagai penghuni yang diabsen di kios ini ({$kiosk['name']})."
                : "Kartu ini tidak bisa dipakai absen di kios {$kiosk['organization']}. Absen di kios lembaga Anda atau hubungi petugas presensi.");
    }

    /**
     * Hasil tap yang ditolak / tidak dikenal (dipakai juga penangan modul).
     *
     * @param  'TIDAK_DIKENAL'|'DITOLAK'|'DIABAIKAN'  $result
     * @return TapResult
     */
    public static function result(string $result, ?string $name, string $message): array
    {
        return ['result' => $result, 'name' => $name, 'time' => null, 'late' => 0, 'early' => 0, 'message' => $message];
    }

    /**
     * @return list<KioskRow>
     */
    public function forOrganization(string $tenantId, string $organizationId, string $mode = self::MODE_SCHOOL): array
    {
        return $this->rows(DB::table('attendance_kiosks')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('mode', $mode));
    }

    /**
     * Kios mode ASRAMA milik satu asrama (PRD-009 KR-3).
     *
     * @return list<KioskRow>
     */
    public function forDormitory(string $tenantId, string $dormitoryId): array
    {
        return $this->rows(DB::table('attendance_kiosks')
            ->where('tenant_id', $tenantId)
            ->where('mode', self::MODE_DORMITORY)
            ->where('dormitory_id', $dormitoryId));
    }

    /**
     * Kios mode ASRAMA ikut pindah lembaga saat asrama berganti pemilik (PRD-010 DM-14). Dipanggil di dalam transaksi
     * pemindahan asrama; mengembalikan jumlah kios yang dipindah.
     */
    public function moveDormitoryKiosks(string $tenantId, string $dormitoryId, string $organizationId): int
    {
        return DB::table('attendance_kiosks')
            ->where('tenant_id', $tenantId)
            ->where('mode', self::MODE_DORMITORY)
            ->where('dormitory_id', $dormitoryId)
            ->update(['organization_id' => $organizationId, 'updated_at' => now()]);
    }

    /**
     * Data dasar satu kios untuk pemeriksaan hak kelola, atau null.
     *
     * @return array{id: string, organization_id: string, mode: string, dormitory_id: string|null, name: string}|null
     */
    public function describe(string $tenantId, string $kioskId): ?array
    {
        $row = Str::isUuid($kioskId)
            ? DB::table('attendance_kiosks')->where('tenant_id', $tenantId)->where('id', $kioskId)->first(['id', 'organization_id', 'mode', 'dormitory_id', 'name'])
            : null;

        return $row === null ? null : [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'mode' => (string) $row->mode,
            'dormitory_id' => $row->dormitory_id === null ? null : (string) $row->dormitory_id,
            'name' => (string) $row->name,
        ];
    }

    /**
     * @return list<KioskRow>
     */
    private function rows(Builder $query): array
    {
        $rows = $query->orderBy('status')->orderBy('name')->orderBy('id')->get();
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
                'mode' => (string) $row->mode,
                'dormitory_id' => $row->dormitory_id === null ? null : (string) $row->dormitory_id,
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

        $organizationId = DB::table('attendance_kiosks')->where('tenant_id', $tenantId)->where('id', $kioskId)->value('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }

    private function lockActive(string $tenantId, string $kioskId): stdClass
    {
        $kiosk = Str::isUuid($kioskId)
            ? DB::table('attendance_kiosks')->where('tenant_id', $tenantId)->where('id', $kioskId)->lockForUpdate()->first()
            : null;

        if (! $kiosk instanceof stdClass) {
            throw AttendanceCardException::make('form', 'Perangkat tidak ditemukan.');
        }

        if ($kiosk->status !== 'AKTIF') {
            throw AttendanceCardException::make('form', 'Perangkat ini sudah dicabut.');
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

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->toIso8601String();
    }
}
