<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Attendance\AttendanceModeSetting;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ClassDirectory;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;

/**
 * Menu "pilih kelas" (PRD-000 §16 UX-10, §18 UX-12): Presensi kelas, Rekap presensi, Kartu RFID siswa (grup
 * Master data), Leger nilai, Rapor, Proses akhir tahun. Tiap menu menampilkan daftar kelas (saring lembaga &
 * tahun ajaran) lalu membuka halaman per kelas yang sudah ada. Sejak UX-12 tombolnya tidak ada lagi di detail
 * kelas; tautan "kembali" di halaman per kelas mengarah ke menu ini (`backLink`).
 *
 * Hak akses sama dengan tombol di detail kelas: Presensi kelas & Kartu siswa untuk pengelola kelas
 * (`academic.classes.manage`), sisanya cukup `academic.students.view`. Halaman tujuan tetap memeriksa
 * haknya sendiri.
 */
final class ClassHubController
{
    /**
     * @var array<string, array{title: string, description: string, permission: string, manage_only: bool}>
     */
    public const FEATURES = [
        'presensi' => [
            'title' => 'Presensi kelas',
            'description' => 'Pilih kelas untuk mengisi presensi siswa hari ini atau tanggal lain.',
            'permission' => AcademicAccess::CLASSES_MANAGE,
            'manage_only' => true,
        ],
        'rekap' => [
            'title' => 'Rekap presensi',
            'description' => 'Pilih kelas untuk melihat rekap kehadiran siswa per bulan atau semester.',
            'permission' => AcademicAccess::STUDENTS_VIEW,
            'manage_only' => false,
        ],
        'kartu' => [
            'title' => 'Kartu RFID siswa',
            'description' => 'Pilih kelas untuk mendaftarkan atau mencabut kartu RFID/e-KTP presensi siswa.',
            'permission' => AcademicAccess::CLASSES_MANAGE,
            'manage_only' => true,
        ],
        'leger' => [
            'title' => 'Leger nilai',
            'description' => 'Pilih kelas untuk melihat dan mengunduh leger nilai semua mata pelajaran.',
            'permission' => AcademicAccess::STUDENTS_VIEW,
            'manage_only' => false,
        ],
        'rapor' => [
            'title' => 'Rapor',
            'description' => 'Pilih kelas untuk menyiapkan, memeriksa, dan mencetak rapor siswa.',
            'permission' => AcademicAccess::STUDENTS_VIEW,
            'manage_only' => false,
        ],
        'akhir-tahun' => [
            'title' => 'Proses akhir tahun',
            'description' => 'Pilih kelas untuk menaikkan, meninggalkan, atau meluluskan siswanya sekaligus.',
            'permission' => AcademicAccess::CLASSES_MANAGE,
            'manage_only' => true,
        ],
    ];

    /** Alamat menu per fitur (sama dengan routes.php). */
    private const PATHS = [
        'presensi' => '/akademik/presensi-kelas',
        'rekap' => '/akademik/rekap-presensi',
        'kartu' => '/akademik/kartu-siswa',
        'leger' => '/akademik/leger',
        'rapor' => '/akademik/rapor',
        'akhir-tahun' => '/akademik/akhir-tahun',
    ];

    /**
     * Tautan "kembali" dari halaman per kelas ke menu pilih kelasnya, lembaga & tahun ajaran kelas itu terpilih.
     *
     * @return array{0: string, 1: string} [alamat, label]
     */
    public static function backLink(string $feature, SchoolClass $class): array
    {
        $query = http_build_query(['lembaga' => $class->organization_id, 'tahun' => $class->academic_year_id]);

        return [self::PATHS[$feature].'?'.$query, self::FEATURES[$feature]['title']];
    }

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
    ) {}

    public function show(Request $request, ClassDirectory $directory, AttendanceModeSetting $modes, string $feature): Response
    {
        $config = self::FEATURES[$feature] ?? abort(404);
        $permission = $config['permission'];

        if (! $this->authorization->allows($permission)) {
            abort(403);
        }

        $tenantId = $this->tenantContext->require()->tenantId;
        $organizations = $this->organizationOptions($permission);
        $organizationId = $this->pick($request->query('lembaga'), array_column($organizations, 'value'));
        $years = $organizationId === null ? [] : $directory->yearOptions($tenantId, $organizationId);
        $yearId = $this->pick($request->query('tahun'), array_column($years, 'value'), $this->currentYear($years));
        $year = null;

        foreach ($years as $option) {
            if ($option['value'] === $yearId) {
                $year = $option;
            }
        }

        $rows = [];

        if ($organizationId !== null && $yearId !== null) {
            $classes = array_values(array_filter(
                $directory->list($tenantId, $organizationId, $yearId),
                fn (array $class): bool => $class['is_active'],
            ));
            $lessonMode = $feature === 'presensi' && $modes->isLesson($tenantId, $organizationId);
            $rows = $this->rows($feature, $classes, $lessonMode, $year !== null && $year['past']);
        }

        return Inertia::render('academic/class-hub', [
            'feature' => ['key' => $feature, 'title' => $config['title'], 'description' => $config['description']],
            'filters' => ['lembaga' => $organizationId, 'tahun' => $yearId],
            'options' => ['organizations' => $organizations, 'years' => $years],
            'year' => $year,
            'classes' => $rows,
            'today' => BusinessClock::todayString(),
        ]);
    }

    /**
     * Baris kelas beserta tujuan & keterangan singkat sesuai menu.
     *
     * @param  list<array{id: string, name: string, grade: int, is_active: bool, homeroom: array{id: string, name: string, active: bool}|null, members: array{total: int, male: int, female: int}, has_history: bool}>  $classes
     * @return list<array{id: string, name: string, grade: int, homeroom: string|null, members: int, subjects: int, href: string|null, status: string|null, tone: string, note: string|null}>
     */
    private function rows(string $feature, array $classes, bool $lessonMode, bool $pastYear): array
    {
        $ids = array_column($classes, 'id');

        if ($ids === []) {
            return [];
        }

        /** @var array<string, int> $subjects */
        $subjects = DB::table('ac_class_subjects')
            ->whereIn('class_id', $ids)
            ->groupBy('class_id')
            ->selectRaw('class_id, count(*) as total')
            ->pluck('total', 'class_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        // Presensi harian hari ini: kelas => true (sudah disimpan wali kelas/operator) | false (baru dari tap kios).
        $today = [];

        if ($feature === 'presensi' && ! $lessonMode) {
            foreach (DB::table('ac_attendance_sessions')
                ->whereIn('class_id', $ids)
                ->where('date', BusinessClock::todayString())
                ->whereNull('schedule_entry_id')
                ->get(['class_id', 'recorded_by_membership_id']) as $session) {
                $today[(string) $session->class_id] = $session->recorded_by_membership_id !== null;
            }
        }

        $rows = [];

        foreach ($classes as $class) {
            $members = $class['members']['total'];
            $subjectCount = $subjects[$class['id']] ?? 0;
            [$href, $status, $tone, $note] = match ($feature) {
                'presensi' => $lessonMode
                    ? ["/kelas/{$class['id']}?tab=jadwal", 'Per pertemuan', 'muted', 'Lembaga ini memakai presensi per pertemuan: isi dari jadwal kelas.']
                    : ($pastYear
                        ? ["/kelas/{$class['id']}/presensi", null, 'muted', null]
                        : ["/kelas/{$class['id']}/presensi", ...match ($today[$class['id']] ?? null) {
                            true => ['Hari ini sudah diisi', 'success'],
                            false => ['Hari ini dari kios, belum diperiksa', 'warning'],
                            null => ['Hari ini belum diisi', 'warning'],
                        }, null]),
                'rekap' => ["/kelas/{$class['id']}/rekap-presensi", null, 'muted', null],
                'kartu' => ["/kelas/{$class['id']}/kartu", null, 'muted', null],
                'akhir-tahun' => $members > 0
                    ? ["/kelas/{$class['id']}/akhir-tahun", null, 'muted', null]
                    : [null, null, 'muted', 'Tidak ada siswa di kelas ini (mungkin sudah diproses).'],
                'leger' => $subjectCount > 0
                    ? ["/kelas/{$class['id']}/leger", null, 'muted', null]
                    : [null, null, 'muted', 'Belum ada mata pelajaran.'],
                default => $subjectCount > 0 && $members > 0
                    ? ["/kelas/{$class['id']}/rapor", null, 'muted', null]
                    : [null, null, 'muted', $subjectCount === 0 ? 'Belum ada mata pelajaran.' : 'Belum ada siswa.'],
            };

            $rows[] = [
                'id' => $class['id'],
                'name' => $class['name'],
                'grade' => $class['grade'],
                'homeroom' => $class['homeroom']['name'] ?? null,
                'members' => $members,
                'subjects' => $subjectCount,
                'href' => $href,
                'status' => $status,
                'tone' => $tone,
                'note' => $note,
            ];
        }

        return $rows;
    }

    /**
     * Lembaga aktif yang terlihat dengan izin menu ini, urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(string $permission): array
    {
        $options = [];

        foreach (Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds($permission))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get() as $organization) {
            $options[] = ['value' => (string) $organization->id, 'label' => (string) $organization->name];
        }

        return $options;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function pick(mixed $requested, array $allowed, ?string $default = null): ?string
    {
        if (is_string($requested) && in_array($requested, $allowed, true)) {
            return $requested;
        }

        return $default ?? ($allowed[0] ?? null);
    }

    /**
     * @param  list<array{value: string, label: string, current: bool, past: bool}>  $years
     */
    private function currentYear(array $years): ?string
    {
        foreach ($years as $year) {
            if ($year['current']) {
                return $year['value'];
            }
        }

        return null;
    }
}
