<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Guardian\GuardianRegister;
use Modules\Academic\Application\Guardian\SaveGuardian;
use Modules\Academic\Application\Student\GuardianData;
use Modules\Academic\Application\Student\ManageGuardians;
use Modules\Academic\Application\Student\StudentInput;
use Modules\Academic\Application\Student\StudentManageAccess;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Academic\Domain\Student\Exceptions\StudentException;
use Modules\Academic\Domain\Student\GuardianEducation;
use Modules\Academic\Domain\Student\GuardianIncome;
use Modules\Academic\Domain\Student\GuardianLifeStatus;
use Modules\Academic\Domain\Student\GuardianOccupation;
use Modules\Academic\Domain\Student\GuardianRelation;
use Modules\Core\Application\Person\PersonNik;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use stdClass;

/**
 * Master data → Orang tua/wali (PRD-002 §29.2, AC-16a-2).
 *
 * Lihat: `academic.students.view_personal`, hanya orang tua/wali dari siswa yang terlihat (lainnya 404). Tambah:
 * pengelola siswa; siswa yang ditautkan dicek satu per satu. Ubah: pengelola minimal satu anaknya (OD-AC-09).
 * Kontak utama, lepas tautan, akun, dan WhatsApp tetap di halaman siswa.
 */
final class GuardianController
{
    /** Siswa per sekali simpan (kakak-adik). */
    private const MAX_CHILDREN = 10;

    public function __construct(
        private readonly GuardianRegister $register,
        private readonly StudentManageAccess $access,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, StudentVisibility $visibility): Response
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW_PERSONAL);

        $organization = $request->query('lembaga');
        $filters = [
            'q' => mb_substr((string) StudentInput::text($request->query('q')), 0, 100),
            'lembaga' => is_string($organization) && Str::isUuid($organization) ? $organization : '',
            'data' => $request->query('data') === GuardianRegister::INCOMPLETE ? GuardianRegister::INCOMPLETE : '',
        ];
        $page = $this->register->search($filters);
        /** @var list<stdClass> $rows */
        $rows = array_values($page->items());

        return Inertia::render('academic/guardians/index', [
            'guardians' => [
                'data' => $this->register->present($rows),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev_page_url' => $page->previousPageUrl(),
                'next_page_url' => $page->nextPageUrl(),
            ],
            'filters' => $filters,
            'organizations' => $this->organizations($visibility),
            'create' => $this->access->managesAnywhere() ? $this->formData($this->register->seesIncome()) : null,
        ]);
    }

    public function show(string $guardian): Response
    {
        $data = $this->find($guardian);

        return Inertia::render('academic/guardians/show', [
            'guardian' => $data,
            'form' => $data['edit'] === null ? null : $this->formData($data['sees_income'] === true),
        ]);
    }

    public function store(Request $request, SaveGuardian $save): RedirectResponse
    {
        abort_unless($this->access->managesAnywhere(), 403);

        $this->validateForm($request, true);
        $request->validate([
            'students' => ['required', 'array', 'min:1', 'max:'.self::MAX_CHILDREN],
            'students.*.id' => ['required', 'uuid', 'distinct'],
            'students.*.relation' => ['required', Rule::enum(GuardianRelation::class)],
            'students.*.relation_note' => ['nullable', 'string', 'max:50'],
            'students.*.primary' => ['nullable', 'boolean'],
        ], [
            'students.required' => 'Pilih minimal satu siswa.',
            'students.max' => 'Paling banyak '.self::MAX_CHILDREN.' siswa sekali simpan.',
            'students.*.relation.required' => 'Pilih hubungan untuk tiap siswa.',
        ]);

        $children = [];

        foreach ((array) $request->input('students') as $child) {
            if (! $this->access->canManageGuardians((string) $child['id'])) {
                throw ValidationException::withMessages(['students' => 'Salah satu siswa tidak ditemukan atau tidak boleh Anda kelola. Pilih ulang siswanya.']);
            }

            $children[] = [
                'student_id' => strtolower((string) $child['id']),
                'relation' => GuardianRelation::from((string) $child['relation']),
                'note' => StudentInput::name($child['relation_note'] ?? null),
                'primary' => filter_var($child['primary'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        }

        if ($children === []) {
            throw ValidationException::withMessages(['students' => 'Pilih minimal satu siswa.']);
        }

        [$membershipId, $reused] = $this->attempt(fn (): array => $save->create($this->tenantId(), new GuardianData(
            relation: $children[0]['relation'],
            name: (string) StudentInput::name($request->input('name')),
            gender: $request->enum('gender', Gender::class),
            phone: StudentInput::text($request->input('phone')),
            nik: StudentInput::text($request->input('nik')),
        ), $this->details($request), $children, $this->register->seesIncome()));

        $this->toast($reused
            ? 'Orang ini sudah tercatat (NIK atau nama & HP sama), jadi hanya ditautkan. Data lamanya tidak diubah.'
            : 'Orang tua/wali ditambahkan.');

        return redirect()->route('academic.guardians.show', ['guardian' => $membershipId]);
    }

    public function update(Request $request, string $guardian, SaveGuardian $save): RedirectResponse
    {
        $data = $this->find($guardian);
        abort_if($data['edit'] === null, 403);
        $this->validateForm($request, ! $data['edit']['locked']);

        $changed = $this->attempt(fn (): array => $save->update(
            $this->tenantId(),
            $guardian,
            (string) StudentInput::name($request->input('name')),
            $request->enum('gender', Gender::class),
            StudentInput::text($request->input('phone')),
            StudentInput::text($request->input('nik')),
            $this->details($request),
            $data['sees_income'] === true,
        ));

        $this->toast($changed === [] ? 'Tidak ada data yang berubah.' : 'Data orang tua/wali disimpan.');

        return back();
    }

    /** Tautkan ke siswa lain (kakak/adik). */
    public function attach(Request $request, string $guardian, ManageGuardians $guardians): RedirectResponse
    {
        abort_if($this->find($guardian)['edit'] === null, 403);

        $request->validate([
            'student_id' => ['required', 'uuid'],
            'relation' => ['required', Rule::enum(GuardianRelation::class)],
            'relation_note' => ['nullable', 'string', 'max:50'],
            'make_primary' => ['nullable', 'boolean'],
        ], ['student_id.required' => 'Cari lalu pilih siswanya.', 'relation.required' => 'Pilih hubungan.']);

        $student = $request->string('student_id')->value();

        if (! $this->access->canManageGuardians($student)) {
            throw ValidationException::withMessages(['student_id' => 'Siswa tidak ditemukan atau tidak boleh Anda kelola.']);
        }

        /** @var GuardianRelation $relation */
        $relation = $request->enum('relation', GuardianRelation::class);
        $this->attempt(fn () => $guardians->addExisting($this->tenantId(), $student, $guardian, $relation, $request->boolean('make_primary'), StudentInput::name($request->input('relation_note'))));
        $this->toast('Siswa ditautkan ke orang tua/wali ini.');

        return back();
    }

    /** Cari siswa untuk ditautkan (JSON). Dibatasi throttle di route. */
    public function students(Request $request): JsonResponse
    {
        abort_unless($this->access->managesAnywhere(), 403);

        $search = (string) StudentInput::name($request->query('q'));
        $guardian = $request->query('wali');

        if (mb_strlen($search) < 3) {
            return response()->json(['message' => 'Ketik minimal 3 huruf nama, NISN, atau nomor induk.', 'results' => []], 422);
        }

        return response()->json(['results' => $this->register->students(mb_substr($search, 0, 100), is_string($guardian) && Str::isUuid($guardian) ? $guardian : null)]);
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function find(string $guardian): array
    {
        Gate::authorize(AcademicAccess::STUDENTS_VIEW_PERSONAL);

        return $this->register->find($guardian) ?? abort(404);
    }

    /**
     * @return array{today: string, withIncome: bool, options: array<string, list<array{value: string, label: string}>>}
     */
    private function formData(bool $withIncome): array
    {
        return ['today' => BusinessClock::todayString(), 'withIncome' => $withIncome, 'options' => GuardianRegister::options()];
    }

    private function validateForm(Request $request, bool $nameRequired): void
    {
        $request->merge(['phone' => StudentInput::phone($request->input('phone')), 'nik' => PersonNik::normalize($request->input('nik'))]);

        $request->validate([
            'name' => [$nameRequired ? 'required' : 'nullable', 'string', 'max:'.StudentInput::NAME_MAX_LENGTH],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'phone' => ['nullable', 'string', 'regex:'.StudentInput::PHONE_PATTERN],
            'nik' => ['nullable', 'string', 'regex:'.PersonNik::PATTERN],
            'contact_email' => ['nullable', 'string', 'email', 'max:150'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:'.BusinessClock::todayString()],
            'life_status' => ['nullable', Rule::enum(GuardianLifeStatus::class)],
            'last_education' => ['nullable', Rule::enum(GuardianEducation::class)],
            'occupation' => ['nullable', Rule::enum(GuardianOccupation::class)],
            'income_range' => ['nullable', Rule::enum(GuardianIncome::class)],
        ], [
            'name.required' => 'Nama orang tua/wali wajib diisi.',
            'phone.regex' => 'Nomor HP hanya angka (boleh diawali +), 8–19 digit.',
            'nik.regex' => 'NIK harus 16 angka.',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
            'birth_date.after' => 'Periksa tahun lahirnya.',
        ], [
            'name' => 'nama',
            'gender' => 'jenis kelamin',
            'contact_email' => 'email',
            'birth_place' => 'tempat lahir',
            'birth_date' => 'tanggal lahir',
            'life_status' => 'keadaan',
            'last_education' => 'pendidikan terakhir',
            'occupation' => 'pekerjaan',
            'income_range' => 'penghasilan',
        ]);
    }

    /**
     * @return array{contact_email: string|null, birth_place: string|null, birth_date: string|null, life_status: GuardianLifeStatus|null, last_education: GuardianEducation|null, occupation: GuardianOccupation|null, income_range: GuardianIncome|null}
     */
    private function details(Request $request): array
    {
        return [
            'contact_email' => StudentInput::text($request->input('contact_email')),
            'birth_place' => StudentInput::name($request->input('birth_place')),
            'birth_date' => StudentInput::text($request->input('birth_date')),
            'life_status' => $request->enum('life_status', GuardianLifeStatus::class),
            'last_education' => $request->enum('last_education', GuardianEducation::class),
            'occupation' => $request->enum('occupation', GuardianOccupation::class),
            'income_range' => $request->enum('income_range', GuardianIncome::class),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizations(StudentVisibility $visibility): array
    {
        $nodeIds = $visibility->nodeIds(AcademicAccess::STUDENTS_VIEW_PERSONAL);
        $options = [];

        foreach (Organization::query()
            ->whereIn('type', [OrganizationType::Lembaga->value, OrganizationType::Unit->value])
            ->when($nodeIds !== null, fn ($query) => $query->whereIn('id', $nodeIds ?? []))
            ->orderBy('name')
            ->get() as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (StudentException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
