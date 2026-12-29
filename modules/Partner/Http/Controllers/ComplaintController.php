<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Complaint\ComplaintDirectory;
use Modules\Partner\Application\Complaint\ManageComplaints;
use Modules\Partner\Contracts\PartnerCustomerRegistry;
use Modules\Partner\Domain\Complaint\Complaint;
use Modules\Partner\Domain\Complaint\ComplaintSource;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Modules\Partner\Domain\PartnerException;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Komplain mitra untuk petugas pesantren (PRD-015 §8a, §9; MT-3).
 *
 * - `partner.complaints.create`: mencatat komplain dan melihat yang dicatatnya sendiri;
 * - `partner.complaints.manage`: melihat semua di lembaganya, meneruskan, menolak, menutup.
 */
final class ComplaintController
{
    use HandlesPartnerActions;

    private const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly ComplaintDirectory $directory,
        private readonly ManageComplaints $complaints,
    ) {}

    public function index(Request $request): Response
    {
        $creatable = $this->authorization->visibleNodeIds(PartnerAccess::COMPLAINTS_CREATE);
        $managed = $this->authorization->visibleNodeIds(PartnerAccess::COMPLAINTS_MANAGE);
        abort_if($creatable === [] && $managed === [], 403);

        $partners = $this->partnerOptions($managed);
        $partnerId = $request->query('mitra');
        $partnerId = is_string($partnerId) && in_array($partnerId, array_column($partners, 'value'), true) ? $partnerId : null;
        $status = $request->query('status');
        $status = is_string($status) ? ComplaintStatus::tryFrom($status) : null;
        $page = $this->directory->forStaff($this->tenantId(), $managed, $this->actorId(), $partnerId, $status, $request->integer('halaman', 1));

        return Inertia::render('partner/complaints', [
            'complaints' => [...$page, 'rows' => array_map(fn (array $row): array => [
                ...array_diff_key($row, ['reporter_id' => true]),
                'is_own' => $row['reporter_id'] === $this->actorId(),
                'can_manage' => in_array($row['organization_id'], $managed, true),
            ], $page['rows'])],
            'filters' => ['partner' => $partnerId, 'status' => $status?->value],
            'options' => [
                'partners' => $partners,
                'statuses' => array_map(fn (ComplaintStatus $case): array => ['value' => $case->value, 'label' => $case->label()], ComplaintStatus::cases()),
                'units' => $this->unitOptions($creatable),
            ],
            'summary' => $managed === [] ? null : $this->directory->summary($this->tenantId(), $managed),
            'bodyMax' => ManageComplaints::BODY_MAX,
        ]);
    }

    /** Cari santri yang dilayani mitra pilihan (JSON). */
    public function searchStudents(Request $request, PartnerCustomerRegistry $customers): JsonResponse
    {
        $unit = $this->creatableUnit($request->string('lembaga')->value());
        $query = trim($request->string('q')->value());

        if (mb_strlen($query) < 2) {
            return response()->json(['message' => 'Ketik minimal 2 huruf nama, atau awal nomor induk.', 'results' => []], 422);
        }

        $rows = $customers->find($unit->kind->value)?->search($unit->tenant_id, $unit->organization_id, $unit->partner_id, mb_substr($query, 0, 100), self::SEARCH_LIMIT) ?? [];

        // Bentuk hasilnya mengikuti komponen pencarian siswa yang sudah ada; `enrollment_id` di sini = keanggotaan santri.
        return response()->json(['results' => array_map(fn (array $row): array => ['enrollment_id' => $row['membership_id'], 'name' => $row['name'], 'nisn' => null, 'student_number' => $row['student_number'], 'class' => $row['class']], $rows)]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if($this->authorization->visibleNodeIds(PartnerAccess::COMPLAINTS_CREATE) === [], 403);
        $this->attempt(function () use ($request): Complaint {
            $unitId = $this->text($request, 'unit');
            $unit = Str::isUuid($unitId) ? $this->creatableUnit($unitId) : throw PartnerException::make('unit', 'Pilih mitra.');
            $source = $request->boolean('on_behalf') ? ComplaintSource::Student : ComplaintSource::Staff;
            $student = $this->text($request, 'student');

            if ($student !== '' && ! Str::isUuid($student)) {
                throw PartnerException::make('student', 'Pilih santri dari hasil pencarian.');
            }

            return $this->complaints->submit($unit, $source, $this->actorId(), $student === '' ? null : $student, $this->text($request, 'body'));
        }, 'create');

        return $this->done('Komplain dicatat.');
    }

    public function forward(string $complaint): RedirectResponse
    {
        $row = $this->managed($complaint);
        $this->attempt(fn () => $this->complaints->forward($row, $this->actorId()), "forward-{$row->id}");

        return $this->done('Komplain diteruskan ke mitra.');
    }

    public function reject(Request $request, string $complaint): RedirectResponse
    {
        $row = $this->managed($complaint);
        $this->attempt(fn () => $this->complaints->reject($row, $this->text($request, 'reason'), $this->actorId()), "reject-{$row->id}");

        return $this->done('Komplain ditolak.');
    }

    public function close(string $complaint): RedirectResponse
    {
        $row = $this->managed($complaint);
        $this->attempt(fn () => $this->complaints->close($row, $this->actorId()), "close-{$row->id}");

        return $this->done('Komplain ditutup.');
    }

    /** Di luar lembaga yang ditangani: 404, kecuali komplain itu ia laporkan sendiri (terlihat tetapi tanpa izin → 403). */
    private function managed(string $id): Complaint
    {
        $row = $this->directory->find($this->tenantId(), $id) ?? abort(404);

        if (! $this->authorization->allows(PartnerAccess::COMPLAINTS_MANAGE, $row->organization_id)) {
            abort($row->reporter_id === $this->actorId() ? 403 : 404);
        }

        return $row;
    }

    private function creatableUnit(string $id): PartnerUnit
    {
        $unit = (Str::isUuid($id) ? PartnerUnit::query()->whereKey($id)->first() : null) ?? abort(404);
        abort_unless($this->authorization->allows(PartnerAccess::COMPLAINTS_CREATE, $unit->organization_id), 404);

        return $unit;
    }

    /**
     * @param  list<string>  $organizationIds
     * @return list<array{value: string, label: string}>
     */
    private function partnerOptions(array $organizationIds): array
    {
        $options = [];

        foreach (DB::table('pt_partners as p')->where('p.tenant_id', $this->tenantId())
            ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('pt_partner_units as u')->whereColumn('u.partner_id', 'p.id')->whereIn('u.organization_id', $organizationIds))
            ->orderBy('p.name')->get(['p.id', 'p.name']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $options;
    }

    /**
     * Mitra × usaha × lembaga aktif yang bisa dikomplain.
     *
     * @param  list<string>  $organizationIds
     * @return list<array{value: string, label: string}>
     */
    private function unitOptions(array $organizationIds): array
    {
        $options = [];

        foreach (DB::table('pt_partner_units as u')->join('pt_partners as p', 'p.id', '=', 'u.partner_id')->join('organizations as o', 'o.id', '=', 'u.organization_id')
            ->where('u.tenant_id', $this->tenantId())->whereIn('u.organization_id', $organizationIds)->where('u.is_active', true)->where('p.is_active', true)
            ->orderBy('p.name')->orderBy('o.name')->get(['u.id', 'u.kind', 'p.name', 'o.name as organization']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => "{$row->name} — ".BusinessKind::from((string) $row->kind)->label().", {$row->organization}"];
        }

        return $options;
    }
}
