<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\MyClasses;
use Modules\Academic\Application\Student\StudentAttendanceCards;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Attendance\AttendanceCards;
use Modules\Core\Domain\Attendance\AttendanceCardException;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Kartu presensi siswa/santri (PRD-009 KR-1).
 *
 * - Per kelas: `/kelas/{kelas}/kartu` (pengelola kelas) dan `/kelas-saya/{kelas}/kartu` (wali kelas) — anggota kelas
 *   saat ini + kartu aktifnya, untuk mendaftarkan satu kelas berurutan.
 * - Daftarkan / cabut: `/siswa/{siswa}/kartu-presensi` (lihat StudentAttendanceCards::canManage). Nomor chip dikirim
 *   sebagai `card_uid` dan tidak disimpan ke sesi (`dontFlash`).
 */
final class StudentCardController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly StudentAttendanceCards $cards,
        private readonly StudentVisibility $visibility,
    ) {}

    public function classIndex(string $class): Response
    {
        $target = $this->findClass($class);
        Gate::authorize(AcademicAccess::CLASSES_MANAGE, $target);

        [$backUrl, $backLabel] = ClassHubController::backLink('kartu', $target);

        return $this->page($target, $backUrl, $backLabel);
    }

    public function mineIndex(string $class, MyClasses $myClasses): Response
    {
        $target = $this->findClass($class);
        $context = $this->tenantContext->require();
        $employeeId = $myClasses->employeeId($context->tenantId, $context->membershipId);

        if ($employeeId === null || $target->homeroom_employee_id !== $employeeId) {
            abort(404);
        }

        return $this->page($target, "/kelas-saya/{$target->id}", 'Kelas saya');
    }

    public function store(Request $request, string $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        $request->validate([
            'card_uid' => ['required', 'string', 'max:64'],
            'kind' => ['required', 'string', 'max:10'],
        ], [
            'card_uid.required' => 'Klik kotak isian lalu tempelkan kartu ke pembaca.',
            'card_uid.max' => 'Nomor kartu tidak terbaca. Coba tempelkan kartu sekali lagi.',
            'kind.required' => 'Pilih jenis kartu.',
        ]);

        $context = $this->tenantContext->require();
        $this->attempt(fn () => $this->cards->register($context->tenantId, $student, $request->string('card_uid')->value(), $request->string('kind')->value(), $context->membershipId));

        $card = collect($this->cards->forStudent($student))->firstWhere('status', 'AKTIF');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kartu didaftarkan'.(is_array($card) ? " ({$card['kind_label']} ••••{$card['hint']})." : '.')]);

        return back();
    }

    public function revoke(string $student, string $card): RedirectResponse
    {
        $this->authorizeStudent($student);
        $context = $this->tenantContext->require();
        $this->attempt(fn () => $this->cards->revoke($context->tenantId, $student, $card, $context->membershipId));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kartu dicabut. Kartu itu tidak bisa dipakai absen lagi.']);

        return back();
    }

    /**
     * Data kartu untuk detail siswa, hanya bagi yang boleh mengelola kartu siswa itu.
     *
     * @return array{cards: list<array<string, mixed>>, kinds: list<array{value: string, label: string}>, max: int, active: bool}|null
     */
    public function forProfile(string $student): ?array
    {
        $context = $this->tenantContext->require();

        if (! $this->cards->canManage($context->tenantId, $context->membershipId, $student)) {
            return null;
        }

        return [
            'cards' => $this->cards->forStudent($student),
            'kinds' => self::kindOptions(),
            'max' => AttendanceCards::MAX_ACTIVE,
            'active' => DB::table('ac_enrollments')->where('student_id', $student)->whereNull('end_date')->exists(),
        ];
    }

    private function page(SchoolClass $class, string $backUrl, string $backLabel): Response
    {
        $students = DB::table('ac_class_members as cm')
            ->join('ac_enrollments as e', 'e.id', '=', 'cm.enrollment_id')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('cm.class_id', $class->id)
            ->whereNull('cm.end_date')
            ->orderBy('p.name')
            ->orderBy('s.id')
            ->get(['s.id', 'p.name', 'e.student_number', 's.nisn']);

        $studentIds = [];

        foreach ($students as $student) {
            $studentIds[] = (string) $student->id;
        }

        $active = $this->cards->activeFor($studentIds);
        $rows = [];
        $withCard = 0;

        foreach ($students as $student) {
            $studentCards = $active[(string) $student->id] ?? [];
            $withCard += $studentCards === [] ? 0 : 1;
            $rows[] = [
                'student_id' => (string) $student->id,
                'name' => (string) $student->name,
                'student_number' => $student->student_number === null ? null : (string) $student->student_number,
                'nisn' => $student->nisn === null ? null : (string) $student->nisn,
                'cards' => $studentCards,
            ];
        }

        return Inertia::render('academic/classes/cards', [
            'schoolClass' => ['id' => $class->id, 'name' => $class->name],
            'rows' => $rows,
            'counts' => ['total' => count($rows), 'with' => $withCard, 'without' => count($rows) - $withCard],
            'kinds' => self::kindOptions(),
            'max' => AttendanceCards::MAX_ACTIVE,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ]);
    }

    private function findClass(string $class): SchoolClass
    {
        $target = Str::isUuid($class) ? SchoolClass::query()->find($class) : null;

        if (! $target instanceof SchoolClass) {
            abort(404);
        }

        return $target;
    }

    private function authorizeStudent(string $student): void
    {
        $context = $this->tenantContext->require();

        if (Str::isUuid($student) && $this->cards->canManage($context->tenantId, $context->membershipId, $student)) {
            return;
        }

        abort(Str::isUuid($student) && $this->visibility->canSee($student, AcademicAccess::STUDENTS_VIEW) ? 403 : 404);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function kindOptions(): array
    {
        return [
            ['value' => 'LAINNYA', 'label' => 'Kartu pelajar/santri (NFC)'],
            ['value' => 'EKTP', 'label' => 'e-KTP'],
        ];
    }

    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (AttendanceCardException $exception) {
            throw ValidationException::withMessages([$exception->field === 'uid' ? 'card_uid' : $exception->field => $exception->getMessage()]);
        }
    }
}
