<?php

namespace Modules\Dormitory\Application\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Permit\ManagePermits;
use Modules\Dormitory\Application\Permit\PermitDirectory;
use Modules\Dormitory\Domain\Attendance\AttendanceException;
use Modules\Dormitory\Domain\Attendance\AttendanceKind;
use Modules\Dormitory\Domain\Attendance\AttendanceStatus;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Placement\PlacementStatus;

/**
 * Penangan tap kartu di kios mode ASRAMA (PRD-009 KR-3).
 *
 * - Bukan urusan Asrama (null) bila: kios bukan mode asrama, atau orang itu tidak punya penempatan Aktif di asrama kios
 *   hari ini — pesan umum kios ("tidak tercatat sebagai penghuni …").
 * - Yang diabsen = santri dan pengawas [OWNER 2026-12-01]; pengawas memakai kartu pegawainya.
 * - Jenis absen = jenis aktif asrama itu yang jam bukanya memuat jam sekarang (jam mulai ≤ sekarang ≤ jam selesai).
 *   Di luar semua jam buka → ditolak dengan jam buka berikutnya (OD-KR-3).
 * - Kembali otomatis (PRD-010 DM-9b): santri yang sedang Keluar (izin) di asrama ini → izinnya ditutup Kembali
 *   (pencatat kosong) lebih dulu, kapan pun ia menempel — juga di luar jam absen (hasil tetap MASUK dengan pesan
 *   "kembali dari izin"). Lalu tap absen berjalan biasa; status Izin hari itu boleh berganti Hadir.
 *
 * @phpstan-import-type Kiosk from AttendanceKiosks
 * @phpstan-import-type TapResult from AttendanceKiosks
 */
final class DormitoryKioskTap
{
    public function __construct(
        private readonly ManageDormitoryAttendance $attendance,
        private readonly ManagePermits $permits,
        private readonly PermitDirectory $permitDirectory,
    ) {}

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult|null
     */
    public function __invoke(array $kiosk, string $membershipId, string $name): ?array
    {
        if ($kiosk['mode'] !== AttendanceKiosks::MODE_DORMITORY || $kiosk['dormitory_id'] === null) {
            return null;
        }

        $now = CarbonImmutable::now();
        $today = BusinessClock::todayString();
        $placement = DB::table('dm_placements')
            ->where('tenant_id', $kiosk['tenant_id'])
            ->where('dormitory_id', $kiosk['dormitory_id'])
            ->where('membership_id', $membershipId)
            ->where('status', PlacementStatus::Active->value)
            ->where('check_in_on', '<=', $today)
            ->first(['id', 'room_id']);

        if ($placement === null) {
            return null;
        }

        $backLabel = $this->permits->returnFromKiosk($kiosk['tenant_id'], $kiosk['dormitory_id'], $membershipId, $now);
        $welcome = $backLabel === null ? '' : 'Selamat datang kembali, '.mb_strtolower($backLabel).' selesai. ';
        $backFromLeave = $backLabel !== null || $this->permitDirectory->returnedOn($kiosk['tenant_id'], $membershipId, $today);
        // Tanpa absen yang bisa dicatat: kepulangan tetap berhasil dicatat, jadi bukan penolakan.
        $notice = fn (string $message): array => $welcome === ''
            ? AttendanceKiosks::result('DITOLAK', $name, $message)
            : ['result' => 'MASUK', 'name' => $name, 'time' => ManageDormitoryAttendance::clock($now), 'late' => 0, 'early' => 0, 'message' => $welcome.$message];

        $clock = $now->setTimezone(BusinessClock::timezone())->format('H:i');
        $kinds = AttendanceKind::query()->withoutGlobalScope('tenant')
            ->where('dormitory_id', $kiosk['dormitory_id'])
            ->where('is_active', true)
            ->whereNotNull('open_from')
            ->orderBy('open_from')
            ->get();

        if ($kinds->isEmpty()) {
            return $notice('Belum ada jam absen untuk kios di asrama ini. Hubungi pengurus asrama.');
        }

        $open = $kinds->first(fn (AttendanceKind $kind): bool => substr((string) $kind->open_from, 0, 5) <= $clock && $clock <= substr((string) $kind->open_until, 0, 5));

        if (! $open instanceof AttendanceKind) {
            $next = $kinds->first(fn (AttendanceKind $kind): bool => substr((string) $kind->open_from, 0, 5) > $clock);

            return $notice('Di luar jam absen. '.($next instanceof AttendanceKind
                ? 'Absen berikutnya: '.self::describe($next).'.'
                : 'Absen berikutnya besok: '.self::describe($kinds->firstOrFail()).'.'));
        }

        $room = Room::query()->withoutGlobalScope('tenant')->whereKey($placement->room_id)->firstOrFail();

        try {
            $tap = $this->attendance->kioskTap($room, $open, (string) $placement->id, $kiosk['id'], $now, $backFromLeave);
        } catch (AttendanceException $exception) {
            return $notice($exception->getMessage());
        }

        $label = "absen {$open->name}";

        return match ($tap['outcome']) {
            'HADIR' => [
                'result' => 'MASUK',
                'name' => $name,
                'time' => ManageDormitoryAttendance::clock($now),
                'late' => 0,
                'early' => 0,
                'message' => $welcome."Hadir {$label} · kamar {$room->code}.",
            ],
            'SUDAH_HADIR' => AttendanceKiosks::result('DIABAIKAN', $name, $welcome."Sudah tercatat hadir {$label} pukul ".ManageDormitoryAttendance::clock($tap['tapped_at']).'.'),
            'STATUS_PETUGAS' => AttendanceKiosks::result('DIABAIKAN', $name, $welcome."Untuk {$label} Anda sudah dicatat ".mb_strtolower(AttendanceStatus::from($tap['status'])->label()).' oleh wali kamar/pengurus. Lapor bila keliru.'),
        };
    }

    private static function describe(AttendanceKind $kind): string
    {
        return $kind->name.' '.ManageAttendanceKinds::hoursLabel(substr((string) $kind->open_from, 0, 5), substr((string) $kind->open_until, 0, 5));
    }
}
