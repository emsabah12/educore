<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ClassDirectory;
use Modules\Academic\Application\Grading\ReportFormats;
use Modules\Academic\Application\Student\StudentManageAccess;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\IdCard\IdCardDesigns;
use Modules\Core\Application\IdCard\IdCardKind;
use Modules\Core\Application\IdCard\IdCards;
use Modules\Core\Domain\IdCard\IdCardException;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak kartu siswa/santri (PRD-012 KT-2): Master data → Cetak kartu → Siswa. Pilih lembaga & kelas (tahun ajaran
 * berjalan), centang siswa, cetak; desain kartu per lembaga; kode baru untuk kartu hilang.
 *
 * Siapa [ASUMSI]: pengelola data siswa (`academic.students.manage`) di lembaga itu — sama dengan pengubah foto.
 * Masa berlaku = tanggal akhir tahun ajaran kelas.
 */
final class StudentIdCardController
{
    private const KIND = IdCardKind::STUDENT;

    /** Judul kartu bawaan menurut sebutan peserta didik di format rapor (AC-8c). */
    private const TITLES = ['SISWA' => 'KARTU PELAJAR', 'SANTRI' => 'KARTU SANTRI', 'MURID' => 'KARTU MURID'];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
        private readonly StudentManageAccess $access,
        private readonly ClassDirectory $classDirectory,
        private readonly IdCardDesigns $designs,
        private readonly IdCards $cards,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeAny();

        $organizations = $this->organizationOptions();
        $organizationId = $this->pick($request->query('lembaga'), array_column($organizations, 'value'));
        $classes = [];
        $classId = null;
        $students = [];
        $year = null;

        if ($organizationId !== null) {
            $year = $this->currentYear($organizationId);

            if ($year !== null) {
                $classes = DB::table('ac_classes')
                    ->where('tenant_id', $this->tenantId())
                    ->where('organization_id', $organizationId)
                    ->where('academic_year_id', $year['id'])
                    ->where('is_active', true)
                    ->orderBy('grade')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => (string) $row->name])
                    ->all();
                $classId = $this->pick($request->query('kelas'), array_column($classes, 'value'));
            }

            if ($classId !== null) {
                $students = $this->classStudents($organizationId, $classId);
            }
        }

        $design = $organizationId === null ? null : $this->designs->find($this->tenantId(), $organizationId, self::KIND);

        return Inertia::render('id-cards/index', [
            'kind' => 'siswa',
            'tabs' => $this->tabs(),
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'classes' => $classes,
            'classId' => $classId,
            'validUntil' => $year['end_date'] ?? null,
            'yearLabel' => $year['name'] ?? null,
            'people' => array_map(fn (array $student): array => [
                'id' => $student['id'],
                'name' => $student['name'],
                'number' => $student['number'],
                'extra' => $student['nisn'] === null ? null : 'NISN '.$student['nisn'],
                'hasPhoto' => $student['photo'] !== null,
                'printedAt' => $student['card']['printed_at'] ?? null,
            ], $students),
            'design' => $design === null ? null : $this->designProps($organizationId, $design),
            'urls' => [
                'designSave' => '/kartu/siswa/desain',
                'print' => '/kartu/siswa/cetak',
                'replace' => '/kartu/siswa/{id}/kode-baru',
            ],
            'csrfToken' => csrf_token(),
        ]);
    }

    public function saveDesign(Request $request): RedirectResponse
    {
        $this->authorizeAny();
        $organizationId = $this->manageableOrganization($request->input('organization_id'));

        $request->validate([
            'front' => ['nullable', 'file', 'max:'.IdCardDesigns::MAX_KILOBYTES],
            'back' => ['nullable', 'file', 'max:'.IdCardDesigns::MAX_KILOBYTES],
            'text_color' => ['required', 'string'],
        ], [
            'front.max' => 'Ukuran gambar desain maksimal 2 MB.',
            'back.max' => 'Ukuran gambar desain maksimal 2 MB.',
        ]);

        $front = $request->file('front');
        $back = $request->file('back');

        try {
            $this->designs->save(
                $this->tenantId(),
                $organizationId,
                self::KIND,
                $front instanceof UploadedFile ? $front : null,
                $back instanceof UploadedFile ? $back : null,
                $request->boolean('remove_front'),
                $request->boolean('remove_back'),
                (string) $request->input('text_color'),
            );
        } catch (IdCardException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Desain kartu disimpan.']);

        return back();
    }

    public function designImage(string $organization, string $side): Response
    {
        $this->authorizeAny();

        if (! Str::isUuid($organization) || ! $this->authorization->allows(AcademicAccess::STUDENTS_MANAGE, $organization)) {
            abort(404);
        }

        return $this->designs->response($this->tenantId(), $organization, self::KIND, $side) ?? abort(404);
    }

    public function print(Request $request): Response
    {
        $this->authorizeAny();

        $classId = $request->input('kelas');

        if (! is_string($classId) || ! Str::isUuid($classId)) {
            abort(404);
        }

        $class = DB::table('ac_classes as c')
            ->join('ac_academic_years as y', 'y.id', '=', 'c.academic_year_id')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->where('c.tenant_id', $this->tenantId())
            ->where('c.id', $classId)
            ->first(['c.id', 'c.name', 'c.organization_id', 'y.end_date', 'o.name as organization']);

        if ($class === null || ! $this->authorization->allows(AcademicAccess::STUDENTS_MANAGE, (string) $class->organization_id)) {
            abort(404);
        }

        $organizationId = (string) $class->organization_id;
        $students = $this->classStudents($organizationId, $classId);
        $selected = $request->input('siswa');

        if (is_array($selected) && $selected !== []) {
            $wanted = array_flip(array_filter($selected, 'is_string'));
            $students = array_values(array_filter($students, fn (array $student): bool => isset($wanted[$student['id']])));
        }

        if ($students === []) {
            abort(422, 'Pilih minimal satu siswa.');
        }

        $validUntil = substr((string) $class->end_date, 0, 10);
        $tokens = $this->cards->issue(
            $this->tenantId(),
            $organizationId,
            self::KIND,
            array_column($students, 'membership_id'),
            $validUntil,
            $this->tenantContext->require()->membershipId,
        );
        $format = app(ReportFormats::class)->forOrganization($this->tenantId(), $organizationId);
        $design = $this->designs->find($this->tenantId(), $organizationId, self::KIND);
        $validLabel = self::longDate($validUntil);
        $withoutPhoto = count(array_filter($students, fn (array $student): bool => $student['photo'] === null));

        $response = Inertia::render('print/id-cards', [
            'title' => "Kartu {$class->name} — {$class->organization}",
            'design' => $this->designProps($organizationId, $design) + [
                'organization' => (string) $class->organization,
                'title' => self::TITLES[$format['student_term']] ?? self::TITLES['SISWA'],
            ],
            'cards' => array_map(fn (array $student): array => [
                'key' => $student['id'],
                'name' => $student['name'],
                'photo' => StudentPhotoController::url($student['id'], $student['photo']),
                'rows' => array_values(array_filter([
                    $student['number'] === null ? null : ['label' => 'No. induk', 'value' => $student['number']],
                    $student['nisn'] === null ? null : ['label' => 'NISN', 'value' => $student['nisn']],
                    ['label' => 'Kelas', 'value' => (string) $class->name],
                ])),
                'qr' => '/kartu/qr/'.$tokens[$student['membership_id']],
                'validUntil' => $validLabel,
            ], $students),
            'notes' => $withoutPhoto > 0 ? ["{$withoutPhoto} siswa belum berfoto: kartunya bertuliskan \"Foto belum ada\"."] : [],
        ])->toResponse($request);
        // Halaman cetak memuat foto (data pribadi): jangan disimpan cache peramban (PRD-012 §5).
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function replace(Request $request, string $student): RedirectResponse
    {
        $this->authorizeAny();
        $organizationId = $this->manageableOrganization($request->input('organization_id'));

        $membershipId = DB::table('ac_students')->where('tenant_id', $this->tenantId())->where('id', $student)->value('membership_id');

        if (! is_string($membershipId)) {
            abort(404);
        }

        $replaced = $this->cards->replace($this->tenantId(), $organizationId, self::KIND, $membershipId);
        Inertia::flash('toast', $replaced
            ? ['type' => 'success', 'message' => 'Kartu lama tidak berlaku lagi. Cetak ulang kartunya untuk kode baru.']
            : ['type' => 'info', 'message' => 'Siswa ini belum punya kartu tercetak.']);

        return back();
    }

    /**
     * Pemegang kartu SISWA untuk halaman cek publik: masih terdaftar di lembaga kartu + kelas tahun berjalan.
     *
     * @return array{active: bool, detail_label: string, detail: string|null}
     */
    public static function holder(string $tenantId, string $membershipId, string $organizationId): array
    {
        $enrollmentId = DB::table('ac_enrollments as e')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->where('e.tenant_id', $tenantId)
            ->where('s.membership_id', $membershipId)
            ->where('e.organization_id', $organizationId)
            ->whereNull('e.end_date')
            ->value('e.id');

        if (! is_string($enrollmentId)) {
            return ['active' => false, 'detail_label' => 'Kelas', 'detail' => null];
        }

        $class = DB::table('ac_class_members as cm')
            ->join('ac_classes as c', 'c.id', '=', 'cm.class_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'cm.academic_year_id')
            ->where('cm.enrollment_id', $enrollmentId)
            ->whereNull('cm.end_date')
            ->orderByDesc('y.start_date')
            ->value('c.name');

        return ['active' => true, 'detail_label' => 'Kelas', 'detail' => is_string($class) ? $class : null];
    }

    /**
     * Siswa yang sedang tercatat di kelas (pendaftaran berjalan di lembaga itu).
     *
     * @return list<array{id: string, membership_id: string, name: string, number: string|null, nisn: string|null, photo: string|null, card: array{printed_at: string, valid_until: string}|null}>
     */
    private function classStudents(string $organizationId, string $classId): array
    {
        $rows = DB::table('ac_class_members as cm')
            ->join('ac_enrollments as e', 'e.id', '=', 'cm.enrollment_id')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('cm.tenant_id', $this->tenantId())
            ->where('cm.class_id', $classId)
            ->whereNull('cm.end_date')
            ->whereNull('e.end_date')
            ->orderBy('p.name')
            ->get(['s.id', 's.membership_id', 'p.name', 'e.student_number', 's.nisn', 'p.photo_updated_at', 'p.photo_path']);

        $membershipIds = $rows->pluck('membership_id')->map(fn ($id): string => (string) $id)->all();
        $cards = $this->cards->current($this->tenantId(), $organizationId, self::KIND, $membershipIds);

        $students = [];

        foreach ($rows as $row) {
            $students[] = [
                'id' => (string) $row->id,
                'membership_id' => (string) $row->membership_id,
                'name' => (string) $row->name,
                'number' => is_string($row->student_number) ? $row->student_number : null,
                'nisn' => is_string($row->nisn) ? $row->nisn : null,
                'photo' => is_string($row->photo_path) && $row->photo_updated_at !== null ? (string) strtotime((string) $row->photo_updated_at) : null,
                'card' => $cards[(string) $row->membership_id] ?? null,
            ];
        }

        return $students;
    }

    /**
     * @param  array{front: string|null, back: string|null, text_color: string}  $design
     * @return array{front: string|null, back: string|null, textColor: string}
     */
    private function designProps(string $organizationId, array $design): array
    {
        return [
            'front' => $design['front'] === null ? null : "/kartu/siswa/desain/{$organizationId}/depan?v={$design['front']}",
            'back' => $design['back'] === null ? null : "/kartu/siswa/desain/{$organizationId}/belakang?v={$design['back']}",
            'textColor' => $design['text_color'],
        ];
    }

    /**
     * @return array{id: string, name: string, end_date: string}|null
     */
    private function currentYear(string $organizationId): ?array
    {
        foreach ($this->classDirectory->yearOptions($this->tenantId(), $organizationId) as $option) {
            if ($option['current']) {
                $row = DB::table('ac_academic_years')->where('id', $option['value'])->first(['id', 'name', 'end_date']);

                return $row === null ? null : ['id' => (string) $row->id, 'name' => (string) $row->name, 'end_date' => substr((string) $row->end_date, 0, 10)];
            }
        }

        return null;
    }

    /**
     * @return array{siswa: bool, pegawai: bool}
     */
    private function tabs(): array
    {
        return [
            'siswa' => true,
            'pegawai' => $this->authorization->inspectTarget('hr.employees.manage', null, null)->allowed(),
        ];
    }

    private function authorizeAny(): void
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        if (! $this->access->managesAnywhere()) {
            abort(403);
        }
    }

    private function manageableOrganization(mixed $organizationId): string
    {
        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(AcademicAccess::STUDENTS_MANAGE, $organizationId)) {
            abort(404);
        }

        return $organizationId;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : ($allowed[0] ?? null);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $organizations = Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(AcademicAccess::STUDENTS_MANAGE))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get();

        $options = [];

        foreach ($organizations as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    public static function longDate(string $date): string
    {
        $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return $day.' '.$months[$month - 1].' '.$year;
    }

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
    }
}
