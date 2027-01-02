<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Attendance\AttendanceModeSetting;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ClassDirectory;
use Modules\Academic\Application\Classroom\LessonSlots;
use Modules\Academic\Application\Classroom\SchedulePeriodQuery;
use Modules\Academic\Application\Classroom\ScheduleRecap;
use Modules\Academic\Application\Classroom\ScheduleRecapExport;
use Modules\Academic\Application\Classroom\TeacherSchedule;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Menu Jadwal pelajaran (PRD-002 §28): tabel jadwal mingguan satu kelas (AC-15a) atau satu guru (AC-15b), reguler atau
 * periode jadwal khusus, beserta rekap jam & cetaknya (AC-15c). Halaman ini hanya membaca; tambah/ubah/hapus memakai ScheduleController (aturan yang sama dengan
 * detail kelas).
 *
 * Melihat: `academic.students.view` di lembaga kelas. Mengubah: `academic.classes.manage`. Periode yang masih draf
 * hanya terlihat oleh pengelola. Pilihan yang tidak dikenal atau di luar cakupan kembali ke bawaan.
 */
final class ScheduleBoardController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
        private readonly ClassDirectory $directory,
        private readonly SchedulePeriodQuery $periods,
        private readonly LessonSlots $slots,
        private readonly AttendanceModeSetting $attendanceMode,
    ) {}

    /**
     * Per kelas (AC-15a).
     */
    public function show(Request $request): Response
    {
        $scope = $this->scope($request, $this->requestedClass($request->query('kelas')));
        ['tenantId' => $tenantId, 'organizationId' => $organizationId, 'yearId' => $yearId, 'period' => $period, 'state' => $state] = $scope;
        $classes = $organizationId === null || $yearId === null ? [] : ClassDirectory::activeOptions($tenantId, $organizationId, $yearId);
        $classId = self::pick($request->query('kelas'), array_column($classes, 'value'));
        $class = $classId === null ? null : SchoolClass::query()->findOrFail($classId);

        return Inertia::render('academic/schedule-board', $scope['props'] + [
            'classes' => $classes,
            'selected' => $classId,
            'schedule' => $class === null ? [] : $this->directory->schedule($class, $period?->id),
            'subjects' => $class === null ? [] : $this->directory->subjects($class),
            'joinOptions' => $class !== null && $scope['canEdit'] ? $this->directory->scheduleJoinOptions($class) : (object) [],
            'warnings' => $class !== null && $period !== null && $state === 'draf' ? $this->periods->warnings($period, $class->name) : [],
        ]);
    }

    /**
     * Per guru (AC-15b): jadwal satu guru di lembaga ini, jamnya di lembaga lain ditandai sibuk.
     */
    public function teacher(Request $request, TeacherSchedule $teachers): Response
    {
        $scope = $this->scope($request);
        ['tenantId' => $tenantId, 'organizationId' => $organizationId, 'yearId' => $yearId, 'period' => $period] = $scope;
        $options = $organizationId === null || $yearId === null ? [] : $teachers->teachers($tenantId, $organizationId, $yearId);
        $teacherId = self::pick($request->query('guru'), array_column($options, 'value'));
        $year = $yearId === null ? null : AcademicYear::query()->findOrFail($yearId);
        $data = ['schedule' => [], 'assignments' => [], 'busy' => []];
        $joinOptions = [];

        if ($organizationId !== null && $year !== null && $teacherId !== null) {
            $data = [
                'schedule' => $teachers->entries($organizationId, $year->id, $teacherId, $period?->id),
                'assignments' => $teachers->assignments($organizationId, $year->id, $teacherId),
                'busy' => $teachers->busy($tenantId, $organizationId, $year, $teacherId, $period),
            ];

            if ($scope['canEdit']) {
                foreach (SchoolClass::query()->findMany(array_unique(array_column($data['assignments'], 'class_id'))) as $class) {
                    $joinOptions += $this->directory->scheduleJoinOptions($class);
                }
            }
        }

        return Inertia::render('academic/schedule-board-teacher', $scope['props'] + $data + [
            'teachers' => $options,
            'selected' => $teacherId,
            'joinOptions' => (object) $joinOptions,
        ]);
    }

    /**
     * Rekap jam per guru (AC-15c).
     */
    public function recap(Request $request, ScheduleRecap $recap): Response
    {
        $scope = $this->scope($request);

        return Inertia::render('academic/schedule-board-recap', $scope['props'] + [
            'recap' => $scope['organizationId'] === null || $scope['yearId'] === null
                ? null
                : $recap->build($scope['tenantId'], $scope['organizationId'], AcademicYear::query()->findOrFail($scope['yearId']), $scope['period']),
        ]);
    }

    public function export(Request $request, ScheduleRecap $recap, ScheduleRecapExport $export): BinaryFileResponse
    {
        $scope = $this->scope($request);

        if ($scope['organizationId'] === null || $scope['yearId'] === null) {
            abort(404);
        }

        $year = AcademicYear::query()->findOrFail($scope['yearId']);
        $organization = Organization::query()->findOrFail($scope['organizationId']);
        $path = tempnam(sys_get_temp_dir(), 'educore-rekap-jam-');

        if ($path === false) {
            abort(500, 'Rekap tidak bisa dibuat.');
        }

        $export->write(
            $recap->build($scope['tenantId'], $organization->id, $year, $scope['period']),
            $organization->name,
            'Tahun ajaran '.$year->name.', '.self::scheduleLabel($scope['period']),
            $path,
        );

        return response()
            ->download($path, ScheduleRecapExport::fileName($organization->code, $year->name), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    /**
     * Cetak jadwal satu kelas (?kelas=) atau satu guru (?guru=), A4 mendatar (AC-15c).
     */
    public function print(Request $request, TeacherSchedule $teachers): Response
    {
        $class = $this->requestedClass($request->query('kelas'));
        $scope = $this->scope($request, $class);
        ['tenantId' => $tenantId, 'organizationId' => $organizationId, 'yearId' => $yearId, 'period' => $period] = $scope;

        if ($organizationId === null || $yearId === null) {
            abort(404);
        }

        $year = AcademicYear::query()->findOrFail($yearId);
        $busy = [];

        if ($class !== null) {
            if (! in_array($class->id, array_column(ClassDirectory::activeOptions($tenantId, $organizationId, $yearId), 'value'), true)) {
                abort(404);
            }

            $title = 'Kelas '.$class->name;
            $schedule = $this->directory->schedule($class, $period?->id);
            $back = ['academic.schedule-board', 'kelas', $class->id];
        } else {
            $options = array_column($teachers->teachers($tenantId, $organizationId, $yearId), 'label', 'value');
            $teacherId = $request->query('guru');

            if (! is_string($teacherId) || ! isset($options[$teacherId])) {
                abort(404);
            }

            $title = $options[$teacherId];
            $schedule = $teachers->entries($organizationId, $yearId, $teacherId, $period?->id);
            $busy = $teachers->busy($tenantId, $organizationId, $year, $teacherId, $period);
            $back = ['academic.schedule-board.teacher', 'guru', $teacherId];
        }

        return Inertia::render('print/schedule', [
            'tenantName' => (string) Tenant::query()->whereKey($tenantId)->value('name'),
            'organization' => (string) Organization::query()->whereKey($organizationId)->value('name'),
            'title' => $title,
            'subtitle' => 'Tahun ajaran '.$year->name.', '.self::scheduleLabel($period),
            'schedule' => $schedule,
            'busy' => $busy,
            'lessonSlots' => $scope['props']['lessonSlots'],
            'printedOn' => BusinessClock::todayString(),
            'backUrl' => route($back[0], array_filter(['lembaga' => $organizationId, 'tahun' => $yearId, 'jadwal' => $period?->id, $back[1] => $back[2]]), false),
        ]);
    }

    private static function scheduleLabel(?SchedulePeriod $period): string
    {
        return $period === null
            ? 'jadwal reguler'
            : 'jadwal '.$period->name.' ('.$period->start_date->format('d/m/Y').'–'.$period->end_date->format('d/m/Y').')'.($period->status === SchedulePeriod::DRAFT ? ' — DRAF' : '');
    }

    /**
     * Pilihan lembaga, tahun ajaran, dan jadwal (reguler/periode) yang sama di semua tampilan.
     *
     * @param  SchoolClass|null  $class  tautan dari detail kelas cukup membawa ?kelas=: lembaga & tahunnya ikut kelas itu
     * @return array{tenantId: string, organizationId: string|null, yearId: string|null, period: SchedulePeriod|null, state: string|null, canEdit: bool, props: array<string, mixed>}
     */
    private function scope(Request $request, ?SchoolClass $class = null): array
    {
        if (! $this->authorization->allows(AcademicAccess::STUDENTS_VIEW)) {
            abort(403);
        }

        $tenantId = $this->tenantContext->require()->tenantId;
        $organizations = $this->organizationOptions();
        $allowed = array_column($organizations, 'value');
        $class = $class !== null && in_array($class->organization_id, $allowed, true) ? $class : null;

        $organizationId = self::pick($class->organization_id ?? $request->query('lembaga'), $allowed);
        $years = $organizationId === null ? [] : $this->directory->yearOptions($tenantId, $organizationId);
        $current = array_values(array_filter($years, fn (array $year): bool => $year['current']))[0]['value'] ?? null;
        $yearId = self::pick($class->academic_year_id ?? $request->query('tahun'), array_column($years, 'value'), $current);
        $year = array_values(array_filter($years, fn (array $year): bool => $year['value'] === $yearId))[0] ?? null;
        $canManage = $organizationId !== null && $year !== null && ! $year['past']
            && $this->authorization->allows(AcademicAccess::CLASSES_MANAGE, $organizationId);

        $options = $organizationId === null || $yearId === null ? [] : $this->periods->options($organizationId, $yearId, $canManage);
        $requested = $request->query('jadwal');
        $period = is_string($requested) && in_array($requested, array_column($options, 'value'), true)
            ? SchedulePeriod::query()->find($requested)
            : null;
        $state = $period === null ? null : SchedulePeriodQuery::state($period->status, $period->start_date->toDateString(), $period->end_date->toDateString())[0];
        $canEdit = $canManage && $state !== 'selesai';

        return [
            'tenantId' => $tenantId,
            'organizationId' => $organizationId,
            'yearId' => $yearId,
            'period' => $period,
            'state' => $state,
            'canEdit' => $canEdit,
            'props' => [
                'filters' => ['lembaga' => $organizationId, 'tahun' => $yearId, 'jadwal' => $period?->id],
                'options' => ['organizations' => $organizations, 'years' => $years, 'periods' => $options],
                'period' => $period === null ? null : ['id' => $period->id, 'draft' => $state === 'draf'],
                'lessonSlots' => $organizationId === null ? null : $this->slots->forForm($tenantId, $organizationId, $period),
                'canManage' => $canEdit,
                // Sama dengan detail kelas: tautan presensi hanya pada jadwal yang sedang dipakai.
                'lessonAttendance' => $organizationId !== null && $canEdit && ($period === null || $state === 'berjalan')
                    && $this->attendanceMode->isLesson($tenantId, $organizationId),
            ],
        ];
    }

    private function requestedClass(mixed $id): ?SchoolClass
    {
        return is_string($id) && Str::isUuid($id) ? SchoolClass::query()->find($id) : null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $options = [];

        foreach (Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(AcademicAccess::STUDENTS_VIEW))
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
    private static function pick(mixed $requested, array $allowed, ?string $default = null): ?string
    {
        return is_string($requested) && in_array($requested, $allowed, true) ? $requested : ($default ?? ($allowed[0] ?? null));
    }
}
