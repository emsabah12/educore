<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\IdCard\IdCardDesigns;
use Modules\Core\Application\IdCard\IdCardKind;
use Modules\Core\Application\IdCard\IdCards;
use Modules\Core\Domain\IdCard\IdCardException;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Authorization\HrAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak kartu pegawai (PRD-012 KT-2): Master data → Cetak kartu → Pegawai. Pilih lembaga, centang pegawai aktif
 * berpenempatan aktif di sana, isi masa berlaku (OD-KT-4), cetak; desain kartu per lembaga; kode baru untuk kartu
 * hilang. Siapa: `hr.employees.manage` (Admin SDM / Admin Yayasan) — sama dengan pengubah foto pegawai.
 */
final class EmployeeIdCardController
{
    private const KIND = IdCardKind::EMPLOYEE;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
        private readonly IdCardDesigns $designs,
        private readonly IdCards $cards,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeManage();

        $organizations = $this->organizationOptions();
        $organizationId = is_string($request->query('lembaga')) && in_array($request->query('lembaga'), array_column($organizations, 'value'), true)
            ? $request->query('lembaga')
            : ($organizations[0]['value'] ?? null);
        $employees = $organizationId === null ? [] : $this->employees($organizationId);
        $design = $organizationId === null ? null : $this->designs->find($this->tenantId(), $organizationId, self::KIND);

        return Inertia::render('id-cards/index', [
            'kind' => 'pegawai',
            'tabs' => [
                'siswa' => $this->authorization->allows('academic.students.manage'),
                'pegawai' => true,
            ],
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'classes' => [],
            'classId' => null,
            'validUntil' => null,
            'yearLabel' => null,
            'today' => BusinessClock::todayString(),
            'people' => array_map(fn (array $employee): array => [
                'id' => $employee['id'],
                'name' => $employee['name'],
                'number' => $employee['number'],
                'extra' => $employee['position'],
                'hasPhoto' => $employee['photo'] !== null,
                'printedAt' => $employee['card']['printed_at'] ?? null,
            ], $employees),
            'design' => $design === null ? null : $this->designProps($organizationId, $design),
            'urls' => [
                'designSave' => '/kartu/pegawai/desain',
                'print' => '/kartu/pegawai/cetak',
                'replace' => '/kartu/pegawai/{id}/kode-baru',
            ],
            'csrfToken' => csrf_token(),
        ]);
    }

    public function saveDesign(Request $request): RedirectResponse
    {
        $this->authorizeManage();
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
        $this->authorizeManage();

        if (! Str::isUuid($organization) || ! $this->authorization->allows(HrAccess::EMPLOYEES_MANAGE, $organization)) {
            abort(404);
        }

        return $this->designs->response($this->tenantId(), $organization, self::KIND, $side) ?? abort(404);
    }

    public function print(Request $request): Response
    {
        $this->authorizeManage();
        $organizationId = $this->manageableOrganization($request->input('lembaga'));

        $validator = validator($request->all(), [
            'berlaku' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.BusinessClock::todayString()],
        ], [
            'berlaku.required' => 'Isi tanggal masa berlaku kartu.',
            'berlaku.date_format' => 'Tanggal masa berlaku tidak dikenali.',
            'berlaku.after_or_equal' => 'Masa berlaku tidak boleh sebelum hari ini.',
        ]);

        if ($validator->fails()) {
            abort(422, (string) $validator->errors()->first());
        }

        $employees = $this->employees($organizationId);
        $selected = $request->input('pegawai');

        if (is_array($selected) && $selected !== []) {
            $wanted = array_flip(array_filter($selected, 'is_string'));
            $employees = array_values(array_filter($employees, fn (array $employee): bool => isset($wanted[$employee['id']])));
        }

        if ($employees === []) {
            abort(422, 'Pilih minimal satu pegawai.');
        }

        $validUntil = (string) $request->input('berlaku');
        $tokens = $this->cards->issue(
            $this->tenantId(),
            $organizationId,
            self::KIND,
            array_column($employees, 'membership_id'),
            $validUntil,
            $this->tenantContext->require()->membershipId,
        );
        $organization = (string) Organization::query()->whereKey($organizationId)->value('name');
        $design = $this->designs->find($this->tenantId(), $organizationId, self::KIND);
        $validLabel = self::longDate($validUntil);
        $withoutPhoto = count(array_filter($employees, fn (array $employee): bool => $employee['photo'] === null));

        $response = Inertia::render('print/id-cards', [
            'title' => "Kartu pegawai — {$organization}",
            'design' => $this->designProps($organizationId, $design) + [
                'organization' => $organization,
                'title' => 'KARTU PEGAWAI',
            ],
            'cards' => array_map(fn (array $employee): array => [
                'key' => $employee['id'],
                'name' => $employee['name'],
                'photo' => EmployeePhotoController::url($employee['id'], $employee['photo']),
                'rows' => array_values(array_filter([
                    $employee['number'] === null ? null : ['label' => 'No. induk', 'value' => $employee['number']],
                    $employee['position'] === null ? null : ['label' => 'Jabatan', 'value' => $employee['position']],
                ])),
                'qr' => '/kartu/qr/'.$tokens[$employee['membership_id']],
                'validUntil' => $validLabel,
            ], $employees),
            'notes' => $withoutPhoto > 0 ? ["{$withoutPhoto} pegawai belum berfoto: kartunya bertuliskan \"Foto belum ada\"."] : [],
        ])->toResponse($request);
        // Halaman cetak memuat foto (data pribadi): jangan disimpan cache peramban (PRD-012 §5).
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function replace(Request $request, string $employee): RedirectResponse
    {
        $this->authorizeManage();
        $organizationId = $this->manageableOrganization($request->input('organization_id'));

        $membershipId = DB::table('hr_employees')->where('tenant_id', $this->tenantId())->where('id', $employee)->value('membership_id');

        if (! is_string($membershipId)) {
            abort(404);
        }

        $replaced = $this->cards->replace($this->tenantId(), $organizationId, self::KIND, $membershipId);
        Inertia::flash('toast', $replaced
            ? ['type' => 'success', 'message' => 'Kartu lama tidak berlaku lagi. Cetak ulang kartunya untuk kode baru.']
            : ['type' => 'info', 'message' => 'Pegawai ini belum punya kartu tercetak.']);

        return back();
    }

    /**
     * Pemegang kartu PEGAWAI untuk halaman cek publik: pegawai aktif dengan penempatan aktif di lembaga kartu.
     *
     * @return array{active: bool, detail_label: string, detail: string|null}
     */
    public static function holder(string $tenantId, string $membershipId, string $organizationId): array
    {
        $today = BusinessClock::todayString();
        $row = DB::table('hr_employees as e')
            ->join('hr_placements as pl', 'pl.employee_id', '=', 'e.id')
            ->join('hr_positions as pos', 'pos.id', '=', 'pl.position_id')
            ->where('e.tenant_id', $tenantId)
            ->where('e.membership_id', $membershipId)
            ->where('e.status', 'AKTIF')
            ->where('pl.organization_id', $organizationId)
            ->where(fn ($open) => $open->whereNull('pl.end_date')->orWhere('pl.end_date', '>=', $today))
            ->orderByDesc('pl.is_primary')
            ->first(['pos.name']);

        return $row === null
            ? ['active' => false, 'detail_label' => 'Jabatan', 'detail' => null]
            : ['active' => true, 'detail_label' => 'Jabatan', 'detail' => (string) $row->name];
    }

    /**
     * Pegawai aktif berpenempatan aktif di lembaga ini (jabatan: penempatan utama bila ada).
     *
     * @return list<array{id: string, membership_id: string, name: string, number: string|null, position: string|null, photo: string|null, card: array{printed_at: string, valid_until: string}|null}>
     */
    private function employees(string $organizationId): array
    {
        $today = BusinessClock::todayString();
        $rows = DB::table('hr_employees as e')
            ->join('memberships as m', 'm.id', '=', 'e.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('hr_placements as pl', 'pl.employee_id', '=', 'e.id')
            ->join('hr_positions as pos', 'pos.id', '=', 'pl.position_id')
            ->where('e.tenant_id', $this->tenantId())
            ->where('e.status', 'AKTIF')
            ->where('pl.organization_id', $organizationId)
            ->where(fn ($open) => $open->whereNull('pl.end_date')->orWhere('pl.end_date', '>=', $today))
            ->orderBy('p.name')
            ->orderByDesc('pl.is_primary')
            ->get(['e.id', 'e.membership_id', 'p.name', 'e.employee_number', 'pos.name as position', 'p.photo_path', 'p.photo_updated_at']);

        $cards = $this->cards->current($this->tenantId(), $organizationId, self::KIND, $rows->pluck('membership_id')->map(fn ($id): string => (string) $id)->unique()->values()->all());
        $employees = [];

        foreach ($rows as $row) {
            $id = (string) $row->id;

            // Penempatan ganda di lembaga yang sama: satu baris saja (utama lebih dulu).
            if (isset($employees[$id])) {
                continue;
            }

            $employees[$id] = [
                'id' => $id,
                'membership_id' => (string) $row->membership_id,
                'name' => (string) $row->name,
                'number' => is_string($row->employee_number) ? $row->employee_number : null,
                'position' => is_string($row->position) ? $row->position : null,
                'photo' => is_string($row->photo_path) && $row->photo_updated_at !== null ? (string) strtotime((string) $row->photo_updated_at) : null,
                'card' => $cards[(string) $row->membership_id] ?? null,
            ];
        }

        return array_values($employees);
    }

    /**
     * @param  array{front: string|null, back: string|null, text_color: string}  $design
     * @return array{front: string|null, back: string|null, textColor: string}
     */
    private function designProps(string $organizationId, array $design): array
    {
        return [
            'front' => $design['front'] === null ? null : "/kartu/pegawai/desain/{$organizationId}/depan?v={$design['front']}",
            'back' => $design['back'] === null ? null : "/kartu/pegawai/desain/{$organizationId}/belakang?v={$design['back']}",
            'textColor' => $design['text_color'],
        ];
    }

    private function authorizeManage(): void
    {
        $this->authorization->inspectTarget(HrAccess::EMPLOYEES_MANAGE, null, null)->authorize();
    }

    private function manageableOrganization(mixed $organizationId): string
    {
        if (! is_string($organizationId) || ! Str::isUuid($organizationId) || ! $this->authorization->allows(HrAccess::EMPLOYEES_MANAGE, $organizationId)) {
            abort(404);
        }

        return $organizationId;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function organizationOptions(): array
    {
        $organizations = Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(HrAccess::EMPLOYEES_MANAGE))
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

    private static function longDate(string $date): string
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
