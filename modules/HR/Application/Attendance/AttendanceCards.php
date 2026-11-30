<?php

namespace Modules\HR\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Audit\HrAuditAction;
use Modules\HR\Application\Employee\EmployeeGuard;
use Modules\HR\Domain\Attendance\Exceptions\AttendanceException;

/**
 * Kartu presensi pegawai (PRD-001 §22.1, HR-11a): e-KTP atau kartu NFC 13,56 MHz lain, dibaca pembaca USB
 * "keyboard emulation" yang mengetik nomor chip (UID) lalu Enter.
 *
 * - Nomor chip dirapikan (spasi, ":" dan "-" dibuang, huruf besar) lalu disimpan sebagai HMAC-SHA256 dengan kunci
 *   aplikasi (`fingerprint`) + 4 karakter terakhir (`hint`). Nomor mentah tidak disimpan, tidak dicatat di audit/log.
 *   Akibatnya: semua kios harus memakai jenis/pengaturan pembaca yang sama dengan saat mendaftar (desimal vs heksa).
 * - Satu kartu aktif = satu pegawai per yayasan; maks. {@see self::MAX_ACTIVE} kartu aktif per pegawai; hanya
 *   pegawai aktif. Kartu dicabut, tidak dihapus.
 *
 * @phpstan-type CardRow array{id: string, kind: string, kind_label: string, hint: string, status: string, registered_on: string, registered_by: string|null, revoked_on: string|null}
 */
final class AttendanceCards
{
    public const MAX_ACTIVE = 2;

    public const KINDS = ['EKTP' => 'e-KTP', 'LAINNYA' => 'Kartu lain'];

    public function __construct(
        private readonly EmployeeGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Nomor chip yang dirapikan, atau null bila bukan nomor chip yang masuk akal (4–32 angka/huruf A–F).
     */
    public static function normalize(string $uid): ?string
    {
        $clean = strtoupper((string) preg_replace('/[\s:\-]+/', '', $uid));

        return preg_match('/^[0-9A-F]{4,32}$/', $clean) === 1 ? $clean : null;
    }

    public static function fingerprint(string $normalizedUid): string
    {
        return hash_hmac('sha256', 'HR_CARD:'.$normalizedUid, self::key());
    }

    /**
     * Pegawai aktif pemilik kartu ini di yayasan itu (untuk kios HR-11b), atau null.
     */
    public function ownerOf(string $tenantId, string $uid): ?string
    {
        $normalized = self::normalize($uid);

        if ($normalized === null) {
            return null;
        }

        $employeeId = DB::table('hr_attendance_cards')
            ->where('tenant_id', $tenantId)
            ->where('fingerprint', self::fingerprint($normalized))
            ->where('status', 'AKTIF')
            ->value('employee_id');

        return $employeeId === null ? null : (string) $employeeId;
    }

    public function register(string $tenantId, string $employeeId, string $uid, string $kind, ?string $membershipId): string
    {
        if (! array_key_exists($kind, self::KINDS)) {
            throw AttendanceException::make('kind', 'Pilih jenis kartu: e-KTP atau kartu lain.');
        }

        $normalized = self::normalize($uid);

        if ($normalized === null) {
            throw AttendanceException::make('uid', 'Nomor kartu tidak terbaca. Klik kotak isian lalu tempelkan kartu ke pembaca sekali lagi.');
        }

        $fingerprint = self::fingerprint($normalized);
        $hint = substr($normalized, -4);

        return DB::transaction(function () use ($tenantId, $employeeId, $kind, $fingerprint, $hint, $membershipId): string {
            $employee = $this->guard->lockEmployee($tenantId, $employeeId);
            $this->guard->assertActive($employee);

            $taken = DB::table('hr_attendance_cards as c')
                ->join('hr_employees as e', 'e.id', '=', 'c.employee_id')
                ->join('memberships as m', 'm.id', '=', 'e.membership_id')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->where('c.tenant_id', $tenantId)
                ->where('c.fingerprint', $fingerprint)
                ->where('c.status', 'AKTIF')
                ->first(['c.employee_id', 'p.name']);

            if ($taken !== null) {
                throw AttendanceException::make('uid', (string) $taken->employee_id === $employee->id
                    ? 'Kartu ini sudah terdaftar untuk pegawai ini.'
                    : "Kartu ini sudah terdaftar atas nama {$taken->name}. Cabut dulu di sana bila memang salah daftar.");
            }

            $active = DB::table('hr_attendance_cards')->where('employee_id', $employee->id)->where('status', 'AKTIF')->count();

            if ($active >= self::MAX_ACTIVE) {
                throw AttendanceException::make('uid', 'Pegawai ini sudah punya '.self::MAX_ACTIVE.' kartu aktif. Cabut salah satu dulu.');
            }

            $id = (string) Str::uuid7();
            DB::table('hr_attendance_cards')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'employee_id' => $employee->id,
                'kind' => $kind,
                'fingerprint' => $fingerprint,
                'hint' => $hint,
                'status' => 'AKTIF',
                'registered_by_membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                HrAuditAction::ATTENDANCE_CARD_REGISTERED,
                HrAuditAction::SUBJECT_EMPLOYEE,
                $employee->id,
                ['jenis' => self::KINDS[$kind], 'akhiran' => $hint],
                tenantId: $tenantId,
            );

            return $id;
        });
    }

    public function revoke(string $tenantId, string $employeeId, string $cardId, ?string $membershipId): void
    {
        DB::transaction(function () use ($tenantId, $employeeId, $cardId, $membershipId): void {
            $employee = $this->guard->lockEmployee($tenantId, $employeeId);
            $card = Str::isUuid($cardId)
                ? DB::table('hr_attendance_cards')->where('id', $cardId)->where('employee_id', $employee->id)->first(['kind', 'hint', 'status'])
                : null;

            if ($card === null) {
                throw AttendanceException::make('form', 'Kartu tidak ditemukan.');
            }

            if ($card->status !== 'AKTIF') {
                throw AttendanceException::make('form', 'Kartu ini sudah dicabut.');
            }

            DB::table('hr_attendance_cards')->where('id', $cardId)->update([
                'status' => 'DICABUT',
                'revoked_at' => now(),
                'revoked_by_membership_id' => $membershipId,
                'updated_at' => now(),
            ]);

            $this->audit->record(
                HrAuditAction::ATTENDANCE_CARD_REVOKED,
                HrAuditAction::SUBJECT_EMPLOYEE,
                $employee->id,
                ['jenis' => self::KINDS[(string) $card->kind] ?? (string) $card->kind, 'akhiran' => (string) $card->hint],
                tenantId: $tenantId,
            );
        });
    }

    /**
     * Kartu pegawai (aktif dulu, lalu yang dicabut; terbaru dulu).
     *
     * @return list<CardRow>
     */
    public function forEmployee(string $employeeId): array
    {
        return $this->rows([$employeeId])[$employeeId] ?? [];
    }

    /**
     * Kartu AKTIF beberapa pegawai sekaligus (daftar Kartu presensi).
     *
     * @param  list<string>  $employeeIds
     * @return array<string, list<CardRow>>
     */
    public function activeFor(array $employeeIds): array
    {
        $result = [];

        foreach ($this->rows($employeeIds) as $employeeId => $cards) {
            $result[$employeeId] = array_values(array_filter($cards, fn (array $card): bool => $card['status'] === 'AKTIF'));
        }

        return $result;
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, list<CardRow>>
     */
    private function rows(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $rows = DB::table('hr_attendance_cards as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.registered_by_membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('c.employee_id', $employeeIds)
            ->orderBy('c.status')
            ->orderByDesc('c.created_at')
            ->orderByDesc('c.id')
            ->get(['c.id', 'c.employee_id', 'c.kind', 'c.hint', 'c.status', 'c.created_at', 'c.revoked_at', 'p.name as registered_by']);

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->employee_id][] = [
                'id' => (string) $row->id,
                'kind' => (string) $row->kind,
                'kind_label' => self::KINDS[(string) $row->kind] ?? (string) $row->kind,
                'hint' => (string) $row->hint,
                'status' => (string) $row->status,
                'registered_on' => self::localDate((string) $row->created_at),
                'registered_by' => $row->registered_by === null ? null : (string) $row->registered_by,
                'revoked_on' => $row->revoked_at === null ? null : self::localDate((string) $row->revoked_at),
            ];
        }

        return $result;
    }

    private static function localDate(string $timestamp): string
    {
        return CarbonImmutable::parse($timestamp)->setTimezone(BusinessClock::timezone())->format('Y-m-d');
    }

    private static function key(): string
    {
        $appKey = (string) config('app.key');

        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7), true);
        }

        return $appKey;
    }
}
