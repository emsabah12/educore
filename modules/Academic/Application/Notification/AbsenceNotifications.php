<?php

namespace Modules\Academic\Application\Notification;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Academic\Domain\Attendance\AttendanceStatus;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Support\BusinessClock;

/**
 * Kabar "anak tidak hadir" ke orang tua/wali (PRD-016 §6, NT-3).
 *
 * - Hanya dari presensi yang DISIMPAN guru atau operator. Alpa bawaan kios (tap pertama menandai sekelas Alpa,
 *   PRD-009 OD-KR-1) belum diperiksa siapa pun, jadi tidak dikabarkan.
 * - Ditunda DELAY_MINUTES lalu statusnya dibaca ulang: salah pencet yang segera dikoreksi, atau siswa yang tap
 *   sesudahnya, tidak sampai ke orang tua.
 * - Paling banyak satu kabar per anak per hari per lembaga; presensi per pertemuan tidak mengirim satu per pelajaran.
 * - Hanya untuk tanggal MAX_AGE_DAYS hari terakhir, supaya pengisian presensi lama tidak mengirim kabar basi.
 *
 * Keterangan guru tidak ikut (bisa memuat hal pribadi); portal orang tua juga tidak menampilkannya.
 */
final class AbsenceNotifications
{
    public const KIND = 'academic.child_absent';

    public const DELAY_MINUTES = 15;

    public const MAX_AGE_DAYS = 7;

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly GuardianChildren $guardians,
    ) {}

    public static function register(EmailNotificationKinds $kinds): void
    {
        $kinds->register(self::KIND, 'Anak tidak hadir', 'Saat anak dicatat sakit, izin, atau alpa di sekolah. Paling banyak satu kabar per hari untuk tiap lembaga.', EmailNotificationKinds::GROUP_GUARDIAN,
            fn (string $tenantId, string $membershipId): bool => app(GuardianChildren::class)->isGuardian($tenantId, $membershipId));
    }

    /**
     * @param  list<string>  $enrollmentIds  siswa yang baru dicatat tidak hadir atau berganti keterangan
     */
    public function recorded(string $sessionId, string $date, array $enrollmentIds, string $actorId): void
    {
        if ($enrollmentIds !== [] && $date > BusinessClock::today()->subDays(self::MAX_AGE_DAYS)->toDateString()) {
            SendAbsenceNotices::dispatch($sessionId, $enrollmentIds, $actorId)->delay(now()->addMinutes(self::DELAY_MINUTES));
        }
    }

    /**
     * Dipanggil SendAbsenceNotices sesudah masa tunda.
     *
     * @param  list<string>  $enrollmentIds
     */
    public function send(string $sessionId, array $enrollmentIds, string $actorId): void
    {
        $session = DB::table('ac_attendance_sessions as a')->join('organizations as o', 'o.id', '=', 'a.organization_id')
            ->leftJoin('ac_class_subjects as cs', 'cs.id', '=', 'a.class_subject_id')->leftJoin('ac_subjects as s', 's.id', '=', 'cs.subject_id')
            ->where('a.id', $sessionId)->first(['a.tenant_id', 'a.class_id', 'a.date', 'a.start_time', 'a.end_time', 'o.name as organization', 's.name as subject']);

        if ($session === null) {
            return;
        }

        $statuses = DB::table('ac_attendance_records')->where('session_id', $sessionId)->whereIn('enrollment_id', $enrollmentIds)
            ->where('status', '!=', AttendanceStatus::Present->value)->pluck('status', 'enrollment_id')->all();

        if ($statuses === []) {
            return;
        }

        $tenantId = (string) $session->tenant_id;
        // Dua job untuk hari yang sama tidak berjalan bersamaan, supaya kabarnya tidak ganda.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["academic-absence:{$tenantId}:{$session->date}"]);
        $day = CarbonImmutable::parse((string) $session->date)->settings(['locale' => 'id'])->translatedFormat('l, j F Y');
        $lesson = $session->subject === null ? '' : " pada pelajaran {$session->subject} (".str_replace(':', '.', substr((string) $session->start_time, 0, 5)).'–'.str_replace(':', '.', substr((string) $session->end_time, 0, 5)).')';

        foreach ($this->guardians->guardiansOfEnrollments($tenantId, array_map(strval(...), array_keys($statuses))) as $enrollmentId => $family) {
            // Judul = penanda "sudah dikabarkan" untuk anak, lembaga, dan hari itu.
            $title = Str::limit("{$family['name']} tidak hadir di {$session->organization}, {$day}", 180);
            $told = DB::table('user_notifications')->whereIn('membership_id', $family['guardian_membership_ids'])->where('kind', self::KIND)->where('title', $title)->pluck('membership_id')->all();

            $this->sender->send($tenantId, self::KIND, array_values(array_diff($family['guardian_membership_ids'], $told)), new EmailMessage(
                $title,
                ["{$family['name']} tercatat ".mb_strtolower(AttendanceStatus::from((string) $statuses[$enrollmentId])->label())."{$lesson} di {$session->organization}, {$day}.", 'Bila ini keliru, hubungi wali kelas.'],
                'Lihat presensi',
                "/anak-saya/{$family['student_id']}/presensi?kelas={$session->class_id}",
            ), $actorId);
        }
    }
}
