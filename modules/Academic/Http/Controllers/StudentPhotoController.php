<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Student\StudentManageAccess;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Person\PersonPhotos;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Person\Exceptions\PersonPhotoException;
use Modules\Core\Domain\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Foto siswa/santri (PRD-012 KT-1): lihat, unggah/ganti, hapus, dan halaman unggah foto massal.
 *
 * - Lihat: yang boleh melihat data pribadi siswa itu; selain itu 404 (keberadaan foto tidak bocor).
 * - Ubah: yang boleh mengubah data diri siswa (AC-1c-b1); terlihat tapi tidak berhak → 403, tidak terlihat → 404.
 * - Unggah massal: halaman memilih banyak file, mencocokkan nama file dengan nomor induk/NISN di peramban,
 *   lalu mengirim satu per satu ke `store` (JSON) — tidak ada permintaan panjang yang bisa kena batas waktu.
 */
final class StudentPhotoController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
        private readonly StudentVisibility $visibility,
        private readonly StudentManageAccess $access,
        private readonly PersonPhotos $photos,
    ) {}

    /**
     * Alamat foto siswa untuk halaman lain (detail siswa): null bila tidak boleh melihat atau belum ada foto.
     */
    public static function url(string $studentId, ?string $version): ?string
    {
        return $version === null ? null : "/siswa/{$studentId}/foto?v={$version}";
    }

    public function show(string $student): Response
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        if (! $this->visibility->canSee($student, AcademicAccess::STUDENTS_VIEW_PERSONAL)) {
            abort(404);
        }

        $response = $this->photos->response($this->tenantId(), $this->membershipId($student));

        if ($response === null) {
            abort(404);
        }

        return $response;
    }

    public function store(Request $request, string $student): RedirectResponse|JsonResponse
    {
        $membershipId = $this->authorizeEdit($student);

        $request->validate(['photo' => ['required', 'file', 'max:'.PersonPhotos::MAX_KILOBYTES]], [
            'photo.required' => 'Pilih foto dulu.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        try {
            $file = $request->file('photo');
            assert($file instanceof UploadedFile);
            $this->photos->store($this->tenantId(), $membershipId, $file);
        } catch (PersonPhotoException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['photo' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['url' => self::url($student, $this->photos->version($this->tenantId(), $membershipId))]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto disimpan.']);

        return back();
    }

    public function destroy(string $student): RedirectResponse
    {
        $membershipId = $this->authorizeEdit($student);
        $this->photos->remove($this->tenantId(), $membershipId);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto dihapus.']);

        return back();
    }

    /**
     * Halaman unggah foto massal (KT-1 §3.2): lembaga terpilih → daftar siswa terdaftar di sana yang boleh diubah.
     */
    public function bulk(Request $request): InertiaResponse
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        if (! $this->access->managesAnywhere()) {
            abort(403);
        }

        $organizations = $this->organizationOptions();
        $selected = is_string($request->query('lembaga')) ? $request->query('lembaga') : null;
        $organizationIds = array_column($organizations, 'value');

        if ($selected === null || ! in_array($selected, $organizationIds, true)) {
            $selected = $organizationIds[0] ?? null;
        }

        $people = [];

        if ($selected !== null) {
            $rows = DB::table('ac_enrollments as e')
                ->join('ac_students as s', 's.id', '=', 'e.student_id')
                ->join('memberships as m', 'm.id', '=', 's.membership_id')
                ->join('persons as p', 'p.id', '=', 'm.person_id')
                ->where('e.tenant_id', $this->tenantId())
                ->where('e.organization_id', $selected)
                ->whereNull('e.end_date')
                ->orderBy('p.name')
                ->get(['s.id', 's.membership_id', 'p.name', 'e.student_number', 's.nisn', 'p.photo_path']);

            foreach ($rows as $row) {
                $keys = array_values(array_filter([
                    is_string($row->student_number) ? $row->student_number : null,
                    is_string($row->nisn) ? $row->nisn : null,
                ]));
                $people[] = [
                    'id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'number' => is_string($row->student_number) ? $row->student_number : null,
                    'keys' => $keys,
                    'hasPhoto' => is_string($row->photo_path),
                ];
            }
        }

        return Inertia::render('core/photo-bulk', [
            'kind' => 'siswa',
            'title' => 'Unggah foto siswa massal',
            'keyLabel' => 'nomor induk atau NISN',
            'backUrl' => '/siswa',
            'backLabel' => 'Data siswa',
            'organizations' => $organizations,
            'organizationId' => $selected,
            'people' => $people,
            'uploadUrl' => '/siswa/{id}/foto',
            'maxFiles' => 1000,
        ]);
    }

    /**
     * @return string keanggotaan siswa
     */
    private function authorizeEdit(string $student): string
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW);

        if (! $this->visibility->canSee($student, AcademicAccess::STUDENTS_VIEW)) {
            abort(404);
        }

        if (! $this->access->canEditProfile($student)) {
            abort(403);
        }

        return $this->membershipId($student);
    }

    private function membershipId(string $student): string
    {
        $membershipId = DB::table('ac_students')->where('tenant_id', $this->tenantId())->where('id', $student)->value('membership_id');

        if (! is_string($membershipId)) {
            abort(404);
        }

        return $membershipId;
    }

    /**
     * Lembaga aktif tempat pengguna boleh mengelola data siswa.
     *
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

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
    }
}
