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
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Menu Jadwal pelajaran (PRD-002 §28, AC-15a): tabel jadwal mingguan satu kelas, reguler atau periode jadwal
 * khusus. Halaman ini hanya membaca; tambah/ubah/hapus memakai ScheduleController (aturan yang sama dengan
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
    ) {}

    public function show(Request $request, ClassDirectory $directory, SchedulePeriodQuery $periods, LessonSlots $slots, AttendanceModeSetting $attendanceMode): Response
    {
        if (! $this->authorization->allows(AcademicAccess::STUDENTS_VIEW)) {
            abort(403);
        }

        $tenantId = $this->tenantContext->require()->tenantId;
        $organizations = $this->organizationOptions();
        $allowed = array_column($organizations, 'value');
        $class = $this->requestedClass($request->query('kelas'), $allowed);

        // Tautan dari detail kelas cukup membawa ?kelas=: lembaga & tahun ajarannya ikut kelas itu.
        $organizationId = self::pick($class->organization_id ?? $request->query('lembaga'), $allowed);
        $years = $organizationId === null ? [] : $directory->yearOptions($tenantId, $organizationId);
        $current = array_values(array_filter($years, fn (array $year): bool => $year['current']))[0]['value'] ?? null;
        $yearId = self::pick($class->academic_year_id ?? $request->query('tahun'), array_column($years, 'value'), $current);
        $year = array_values(array_filter($years, fn (array $year): bool => $year['value'] === $yearId))[0] ?? null;

        $canManage = $organizationId !== null && $year !== null && ! $year['past']
            && $this->authorization->allows(AcademicAccess::CLASSES_MANAGE, $organizationId);
        $classes = $organizationId === null || $yearId === null ? [] : ClassDirectory::activeOptions($tenantId, $organizationId, $yearId);
        $classId = self::pick($class?->id, array_column($classes, 'value'));
        $class = $classId === null ? null : SchoolClass::query()->findOrFail($classId);

        $periodOptions = $organizationId === null || $yearId === null ? [] : $periods->options($organizationId, $yearId, $canManage);
        $requestedPeriod = $request->query('jadwal');
        $period = is_string($requestedPeriod) && in_array($requestedPeriod, array_column($periodOptions, 'value'), true)
            ? SchedulePeriod::query()->find($requestedPeriod)
            : null;
        $state = $period === null ? null : SchedulePeriodQuery::state($period->status, $period->start_date->toDateString(), $period->end_date->toDateString())[0];
        $canEdit = $canManage && $state !== 'selesai';

        return Inertia::render('academic/schedule-board', [
            'filters' => ['lembaga' => $organizationId, 'tahun' => $yearId, 'kelas' => $classId, 'jadwal' => $period?->id],
            'options' => ['organizations' => $organizations, 'years' => $years, 'classes' => $classes, 'periods' => $periodOptions],
            'period' => $period === null ? null : ['id' => $period->id, 'draft' => $state === 'draf'],
            'schedule' => $class === null ? [] : $directory->schedule($class, $period?->id),
            'subjects' => $class === null ? [] : $directory->subjects($class),
            'joinOptions' => $class !== null && $canEdit ? $directory->scheduleJoinOptions($class) : (object) [],
            'lessonSlots' => $class === null ? null : $slots->forForm($class->tenant_id, $class->organization_id, $period),
            'warnings' => $class !== null && $period !== null && $state === 'draf' ? $periods->warnings($period, $class->name) : [],
            'canManage' => $canEdit,
            // Sama dengan detail kelas: tautan presensi hanya pada jadwal yang sedang dipakai.
            'lessonAttendance' => $class !== null && $canEdit && ($period === null || $state === 'berjalan')
                && $attendanceMode->isLesson($class->tenant_id, $class->organization_id),
        ]);
    }

    /**
     * @param  list<string>  $organizationIds  lembaga yang boleh dilihat
     */
    private function requestedClass(mixed $id, array $organizationIds): ?SchoolClass
    {
        return is_string($id) && Str::isUuid($id)
            ? SchoolClass::query()->whereIn('organization_id', $organizationIds)->find($id)
            : null;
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
