<?php

namespace Modules\Core\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\Core\Support\BusinessClock;
use stdClass;

/**
 * Kartu presensi (PRD-009 KR-1; asal PRD-001 §22.1 HR-11a): e-KTP atau kartu NFC 13,56 MHz lain (mis. kartu
 * pelajar/santri), dibaca pembaca USB "keyboard emulation" yang mengetik nomor chip (UID) lalu Enter.
 * Pemilik kartu = keanggotaan (orang × yayasan); modul pemakai (HR pegawai, Akademik siswa) memeriksa kelayakan
 * orangnya sebelum memanggil register().
 *
 * - Nomor chip dirapikan (spasi, ":" dan "-" dibuang, huruf besar) lalu disimpan sebagai HMAC-SHA256 dengan kunci
 *   aplikasi (`fingerprint`) + 4 karakter terakhir (`hint`). Nomor mentah tidak disimpan, tidak dicatat di audit/log.
 *   Akibatnya: semua kios harus memakai jenis/pengaturan pembaca yang sama dengan saat mendaftar (desimal vs heksa).
 * - Satu kartu aktif = satu orang per yayasan; maks. {@see self::MAX_ACTIVE} kartu aktif per orang. Kartu dicabut,
 *   tidak dihapus. Awalan HMAC "HR_CARD:" dipertahankan agar sidik kartu HR-11 yang dipindahkan tetap cocok.
 *
 * @phpstan-type CardRow array{id: string, kind: string, kind_label: string, hint: string, status: string, registered_on: string, registered_by: string|null, revoked_on: string|null}
 */
final class AttendanceCards
{
    public const MAX_ACTIVE = 2;

    public const KINDS = ['EKTP' => 'e-KTP', 'LAINNYA' => 'Kartu lain (kartu pelajar/santri/NFC)'];

    public function __construct(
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
     * Keanggotaan pemilik kartu AKTIF ini di yayasan itu (untuk kios), atau null.
     */
    public function ownerOf(string $tenantId, string $uid): ?string
    {
        $normalized = self::normalize($uid);

        if ($normalized === null) {
            return null;
        }

        $membershipId = DB::table('attendance_cards')
            ->where('tenant_id', $tenantId)
            ->where('fingerprint', self::fingerprint($normalized))
            ->where('status', 'AKTIF')
            ->value('membership_id');

        return $membershipId === null ? null : (string) $membershipId;
    }

    public function register(string $tenantId, string $ownerMembershipId, string $uid, string $kind, ?string $membershipId): string
    {
        if (! array_key_exists($kind, self::KINDS)) {
            throw AttendanceCardException::make('kind', 'Pilih jenis kartu: e-KTP atau kartu lain.');
        }

        $normalized = self::normalize($uid);

        if ($normalized === null) {
            throw AttendanceCardException::make('uid', 'Nomor kartu tidak terbaca. Klik kotak isian lalu tempelkan kartu ke pembaca sekali lagi.');
        }

        $fingerprint = self::fingerprint($normalized);
        $hint = substr($normalized, -4);

        return DB::transaction(function () use ($tenantId, $ownerMembershipId, $kind, $fingerprint, $hint, $membershipId): string {
            $this->lockMembership($tenantId, $ownerMembershipId);

            $taken = DB::table('attendance_cards as c')
                ->join('memberships as m', 'm.id', '=', 'c.membership_id')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->where('c.tenant_id', $tenantId)
                ->where('c.fingerprint', $fingerprint)
                ->where('c.status', 'AKTIF')
                ->first(['c.membership_id', 'p.name']);

            if ($taken !== null) {
                throw AttendanceCardException::make('uid', (string) $taken->membership_id === $ownerMembershipId
                    ? 'Kartu ini sudah terdaftar untuk orang ini.'
                    : "Kartu ini sudah terdaftar atas nama {$taken->name}. Cabut dulu di sana bila memang salah daftar.");
            }

            $active = DB::table('attendance_cards')->where('membership_id', $ownerMembershipId)->where('status', 'AKTIF')->count();

            if ($active >= self::MAX_ACTIVE) {
                throw AttendanceCardException::make('uid', 'Orang ini sudah punya '.self::MAX_ACTIVE.' kartu aktif. Cabut salah satu dulu.');
            }

            $id = (string) Str::uuid7();
            DB::table('attendance_cards')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'membership_id' => $ownerMembershipId,
                'kind' => $kind,
                'fingerprint' => $fingerprint,
                'hint' => $hint,
                'status' => 'AKTIF',
                'registered_by_membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                AuditAction::CARD_REGISTERED,
                AuditAction::SUBJECT_MEMBERSHIP,
                $ownerMembershipId,
                ['jenis' => self::KINDS[$kind], 'akhiran' => $hint],
                tenantId: $tenantId,
            );

            return $id;
        });
    }

    public function revoke(string $tenantId, string $ownerMembershipId, string $cardId, ?string $membershipId): void
    {
        DB::transaction(function () use ($tenantId, $ownerMembershipId, $cardId, $membershipId): void {
            $this->lockMembership($tenantId, $ownerMembershipId);
            $card = Str::isUuid($cardId)
                ? DB::table('attendance_cards')->where('id', $cardId)->where('membership_id', $ownerMembershipId)->first(['kind', 'hint', 'status'])
                : null;

            if ($card === null) {
                throw AttendanceCardException::make('form', 'Kartu tidak ditemukan.');
            }

            if ($card->status !== 'AKTIF') {
                throw AttendanceCardException::make('form', 'Kartu ini sudah dicabut.');
            }

            DB::table('attendance_cards')->where('id', $cardId)->update([
                'status' => 'DICABUT',
                'revoked_at' => now(),
                'revoked_by_membership_id' => $membershipId,
                'updated_at' => now(),
            ]);

            $this->audit->record(
                AuditAction::CARD_REVOKED,
                AuditAction::SUBJECT_MEMBERSHIP,
                $ownerMembershipId,
                ['jenis' => self::KINDS[(string) $card->kind] ?? (string) $card->kind, 'akhiran' => (string) $card->hint],
                tenantId: $tenantId,
            );
        });
    }

    /**
     * Kartu satu orang (aktif dulu, lalu yang dicabut; terbaru dulu).
     *
     * @return list<CardRow>
     */
    public function forMembership(string $ownerMembershipId): array
    {
        return $this->rows([$ownerMembershipId])[$ownerMembershipId] ?? [];
    }

    /**
     * Kartu AKTIF beberapa orang sekaligus (daftar kartu per lembaga/kelas).
     *
     * @param  list<string>  $ownerMembershipIds
     * @return array<string, list<CardRow>>
     */
    public function activeFor(array $ownerMembershipIds): array
    {
        $result = [];

        foreach ($this->rows($ownerMembershipIds) as $ownerId => $cards) {
            $result[$ownerId] = array_values(array_filter($cards, fn (array $card): bool => $card['status'] === 'AKTIF'));
        }

        return $result;
    }

    /**
     * @param  list<string>  $ownerMembershipIds
     * @return array<string, list<CardRow>>
     */
    private function rows(array $ownerMembershipIds): array
    {
        if ($ownerMembershipIds === []) {
            return [];
        }

        $rows = DB::table('attendance_cards as c')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.registered_by_membership_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('c.membership_id', $ownerMembershipIds)
            ->orderBy('c.status')
            ->orderByDesc('c.created_at')
            ->orderByDesc('c.id')
            ->get(['c.id', 'c.membership_id', 'c.kind', 'c.hint', 'c.status', 'c.created_at', 'c.revoked_at', 'p.name as registered_by']);

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->membership_id][] = [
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

    private function lockMembership(string $tenantId, string $membershipId): void
    {
        $locked = Str::isUuid($membershipId)
            ? DB::table('memberships')->where('tenant_id', $tenantId)->where('id', $membershipId)->lockForUpdate()->first(['id'])
            : null;

        if (! $locked instanceof stdClass) {
            throw AttendanceCardException::make('form', 'Orang ini tidak ditemukan di yayasan.');
        }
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
