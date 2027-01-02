<?php

namespace Modules\Academic\Application\Guardian;

use BackedEnum;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Student\ManageGuardians;
use Modules\Academic\Application\Student\StudentInput;
use Modules\Academic\Application\Student\StudentManageAccess;
use Modules\Academic\Application\Student\StudentVisibility;
use Modules\Academic\Domain\Student\GuardianEducation;
use Modules\Academic\Domain\Student\GuardianIncome;
use Modules\Academic\Domain\Student\GuardianLifeStatus;
use Modules\Academic\Domain\Student\GuardianOccupation;
use Modules\Academic\Domain\Student\GuardianRelation;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Person\PersonNik;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\MembershipStatus;
use Modules\Core\Domain\Tenancy\TenantContext;
use stdClass;

/**
 * Master data orang tua/wali (PRD-002 §29.2, AC-16a-2): daftar & detail.
 *
 * Siapa terlihat: orang yang tertaut ke minimal satu siswa yang data pribadinya boleh dilihat pengguna. Anak di luar
 * cakupan hanya dihitung jumlahnya, tanpa nama. Penghasilan hanya bagi pemilik view_economic.
 *
 * @phpstan-type Child array{link_id: string, student_id: string, name: string, relation: string, primary: bool, organization: string|null, class_name: string|null}
 * @phpstan-type RegisterRow array{id: string, name: string, phone: string|null, occupation: string|null, life_status: string|null, alive: bool, children: list<Child>, other_children: int, missing: list<string>}
 */
final class GuardianRegister
{
    public const PER_PAGE = 25;

    public const INCOMPLETE = 'belum';

    private const COLUMNS = [
        'm.id', 'm.person_id', 'p.name', 'p.gender', 'p.phone', 'p.contact_email', 'p.birth_place', 'p.birth_date',
        'd.life_status', 'd.last_education', 'd.occupation', 'd.income_range',
    ];

    public function __construct(
        private readonly StudentVisibility $visibility,
        private readonly StudentManageAccess $access,
        private readonly ManageGuardians $guardians,
        private readonly GuardianAccounts $accounts,
        private readonly AuthorizationService $authorization,
        private readonly PersonNik $personNik,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  array{q: string, lembaga: string, data: string}  $filters
     * @return LengthAwarePaginator<int, stdClass>
     */
    public function search(array $filters): LengthAwarePaginator
    {
        $query = $this->base()->whereExists(function (Builder $links) use ($filters): void {
            $this->visibleLinks($links, $filters['lembaga']);
        });

        if ($filters['q'] !== '') {
            $pattern = '%'.addcslashes($filters['q'], '%_\\').'%';
            $digits = ltrim((string) StudentInput::phone($filters['q']), '+');

            $query->where(function (Builder $search) use ($pattern, $digits, $filters): void {
                $search->where('p.name', 'ilike', $pattern)
                    ->orWhereExists(function (Builder $links) use ($pattern, $filters): void {
                        $this->visibleLinks($links, $filters['lembaga'])->where('sp.name', 'ilike', $pattern);
                    });

                if (preg_match('/^\d{4,}$/', $digits) === 1) {
                    $search->orWhere('p.phone', 'like', '%'.$digits.'%');
                }
            });
        }

        if ($filters['data'] === self::INCOMPLETE) {
            // Sama dengan missing(): hanya yang masih hidup atau belum diisi keadaannya.
            $query->where(fn (Builder $alive) => $alive->whereNull('d.life_status')->orWhere('d.life_status', GuardianLifeStatus::Alive->value))
                ->where(function (Builder $empty): void {
                    foreach (['p.birth_place', 'p.birth_date', 'd.life_status', 'd.last_education', 'd.occupation', ...($this->seesIncome() ? ['d.income_range'] : [])] as $column) {
                        $empty->orWhereNull($column);
                    }

                    $empty->orWhereNotExists(fn (Builder $nik) => $nik->select(DB::raw(1))->from('person_identifiers as pi')->whereColumn('pi.person_id', 'p.id')->where('pi.type', PersonNik::TYPE));
                });
        }

        /** @var LengthAwarePaginator<int, stdClass> $page */
        $page = $query->orderByRaw('lower(p.name)')->orderBy('m.id')->select(self::COLUMNS)->paginate(self::PER_PAGE);

        return $page->withQueryString();
    }

    /**
     * @param  list<stdClass>  $rows
     * @return list<RegisterRow>
     */
    public function present(array $rows): array
    {
        $ids = array_map(fn (stdClass $row): string => (string) $row->id, $rows);
        $children = $this->children($ids);
        $totals = $this->totals($ids);
        $withIncome = $this->seesIncome();

        return array_map(function (stdClass $row) use ($children, $totals, $withIncome): array {
            $id = (string) $row->id;
            $own = $children[$id] ?? [];
            $life = GuardianLifeStatus::tryFrom((string) $row->life_status);

            return [
                'id' => $id,
                'name' => (string) $row->name,
                'phone' => $row->phone === null ? null : (string) $row->phone,
                'occupation' => GuardianOccupation::tryFrom((string) $row->occupation)?->label(),
                'life_status' => $life?->label(),
                'alive' => $life?->contactable() ?? true,
                'children' => $own,
                'other_children' => max(0, ($totals[$id] ?? 0) - count($own)),
                'missing' => $this->missing($row, $withIncome),
            ];
        }, $rows);
    }

    /**
     * Detail satu orang tua/wali; null = tidak ada atau di luar cakupan (404).
     *
     * @return array<string, mixed>|null
     */
    public function find(string $membershipId): ?array
    {
        $row = Str::isUuid($membershipId)
            ? $this->base()->where('m.id', $membershipId)->whereExists(function (Builder $links): void {
                $this->visibleLinks($links, '');
            })->first(self::COLUMNS)
            : null;

        if ($row === null) {
            return null;
        }

        [$summary] = $this->present([$row]);
        $withIncome = $this->seesIncomeOf($summary['children']);
        $nik = $this->personNik->valueOf((string) $row->person_id);
        $tenantId = $this->tenantContext->require()->tenantId;
        $account = $this->accounts->forMemberships($tenantId, [$membershipId])[$membershipId];
        $life = GuardianLifeStatus::tryFrom((string) $row->life_status);
        $manageable = $this->canManage($summary['children']);
        $locked = $this->guardians->lockedMembershipIds($tenantId, [$membershipId]) !== [];

        return [
            'missing' => $this->missing($row, $withIncome),
            'gender' => Gender::tryFrom((string) $row->gender)?->label(),
            'nik' => $nik === null ? null : PersonNik::mask($nik),
            'email' => $row->contact_email,
            'birth_place' => $row->birth_place,
            'birth_date' => $row->birth_date === null ? null : substr((string) $row->birth_date, 0, 10),
            'last_education' => GuardianEducation::tryFrom((string) $row->last_education)?->label(),
            'sees_income' => $withIncome,
            'income' => $withIncome ? GuardianIncome::tryFrom((string) $row->income_range)?->label() : null,
            'account' => ['status' => $account['status'], 'login' => $account['login']],
            // Isi awal form; hanya bagi yang boleh mengubah. NIK lengkap tidak dikirim (kosong = tidak diubah).
            'edit' => $manageable ? [
                'locked' => $locked,
                'values' => [
                    'name' => (string) $row->name,
                    'gender' => (string) $row->gender,
                    'phone' => (string) $row->phone,
                    'contact_email' => (string) $row->contact_email,
                    'birth_place' => (string) $row->birth_place,
                    'birth_date' => $row->birth_date === null ? '' : substr((string) $row->birth_date, 0, 10),
                    'life_status' => (string) $life?->value,
                    'last_education' => (string) $row->last_education,
                    'occupation' => (string) $row->occupation,
                    'income_range' => $withIncome ? (string) $row->income_range : '',
                ],
            ] : null,
        ] + $summary;
    }

    /**
     * Siswa yang boleh ditautkan pengguna (kelola orang tua/wali), untuk pemilih siswa.
     *
     * @return list<array{id: string, name: string, place: string|null, guardians: int, full: bool, linked: bool}>
     */
    public function students(string $search, ?string $membershipId): array
    {
        $pattern = '%'.addcslashes($search, '%_\\').'%';
        $query = DB::table('ac_students as s')
            ->join('memberships as sm', 'sm.id', '=', 's.membership_id')
            ->join('persons as sp', 'sp.id', '=', 'sm.person_id')
            ->where(fn (Builder $match) => $match->where('sp.name', 'ilike', $pattern)
                ->orWhere('s.nisn', 'like', $pattern)
                ->orWhereExists(fn (Builder $numbers) => $numbers->select(DB::raw(1))->from('ac_enrollments as sn')->whereColumn('sn.student_id', 's.id')->where('sn.student_number', 'ilike', $pattern)));
        $this->visibility->apply($query, AcademicAccess::STUDENTS_MANAGE);

        $rows = $query->orderBy('sp.name')->orderBy('s.id')->limit(10)->get(['s.id', 'sp.name', ...self::placeColumns()]);
        $guardians = DB::table('ac_student_guardians')->whereIn('student_id', $rows->pluck('id')->all())->get(['student_id', 'guardian_membership_id'])->groupBy('student_id');
        $result = [];

        foreach ($rows as $row) {
            if (! $this->access->canManageGuardians((string) $row->id)) {
                continue;
            }

            $own = $guardians->get((string) $row->id) ?? new Collection;
            $result[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'place' => self::place($row),
                'guardians' => $own->count(),
                'full' => $own->count() >= StudentInput::MAX_GUARDIANS,
                'linked' => $membershipId !== null && $own->contains('guardian_membership_id', $membershipId),
            ];
        }

        return $result;
    }

    /**
     * @param  list<Child>  $children
     */
    public function canManage(array $children): bool
    {
        return array_any($children, fn (array $child): bool => $this->access->canManageGuardians($child['student_id']));
    }

    /**
     * @param  list<Child>  $children
     */
    public function seesIncomeOf(array $children): bool
    {
        return array_any($children, fn (array $child): bool => $this->visibility->canSee($child['student_id'], AcademicAccess::STUDENTS_VIEW_ECONOMIC));
    }

    public function seesIncome(): bool
    {
        return $this->authorization->allows(AcademicAccess::STUDENTS_VIEW_ECONOMIC);
    }

    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function options(): array
    {
        $options = fn (array $cases): array => array_values(array_map(fn (BackedEnum $case): array => [
            'value' => (string) $case->value,
            'label' => method_exists($case, 'label') ? (string) $case->label() : (string) $case->value,
        ], $cases));

        return [
            'genders' => $options(Gender::cases()),
            'relations' => $options(GuardianRelation::cases()),
            'lifeStatuses' => $options(GuardianLifeStatus::cases()),
            'educations' => $options(GuardianEducation::cases()),
            'occupations' => $options(GuardianOccupation::cases()),
            'incomes' => $options(GuardianIncome::cases()),
        ];
    }

    private function base(): Builder
    {
        return DB::table('memberships as m')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->leftJoin('ac_guardian_details as d', 'd.membership_id', '=', 'm.id')
            ->where('m.tenant_id', $this->tenantContext->require()->tenantId)
            ->where('m.status', MembershipStatus::Active->value);
    }

    /** Tautan `m.id` ke siswa yang data pribadinya boleh dilihat pengguna. */
    private function visibleLinks(Builder $links, string $organizationId): Builder
    {
        $links->select(DB::raw(1))
            ->from('ac_student_guardians as g')
            ->join('ac_students as s', 's.id', '=', 'g.student_id')
            ->join('memberships as sm', 'sm.id', '=', 's.membership_id')
            ->join('persons as sp', 'sp.id', '=', 'sm.person_id')
            ->whereColumn('g.guardian_membership_id', 'm.id');
        $this->visibility->apply($links, AcademicAccess::STUDENTS_VIEW_PERSONAL);

        if ($organizationId !== '') {
            $scope = $this->visibility->nodeIds(AcademicAccess::STUDENTS_VIEW_PERSONAL);
            $links->whereExists(fn (Builder $enrollments) => $enrollments->select(DB::raw(1))
                ->from('ac_enrollments as fe')
                ->join('organization_closure as oc', 'oc.descendant_id', '=', 'fe.organization_id')
                ->whereColumn('fe.student_id', 's.id')
                ->whereNull('fe.end_date')
                ->where('oc.ancestor_id', $organizationId)
                ->when($scope !== null, fn (Builder $query) => $query->whereIn('fe.organization_id', $scope ?? [])));
        }

        return $links;
    }

    /**
     * @param  list<string>  $membershipIds
     * @return array<string, list<Child>> hanya anak yang terlihat
     */
    private function children(array $membershipIds): array
    {
        $query = DB::table('ac_student_guardians as g')
            ->join('ac_students as s', 's.id', '=', 'g.student_id')
            ->join('memberships as sm', 'sm.id', '=', 's.membership_id')
            ->join('persons as sp', 'sp.id', '=', 'sm.person_id')
            ->whereIn('g.guardian_membership_id', $membershipIds);
        $this->visibility->apply($query, AcademicAccess::STUDENTS_VIEW_PERSONAL);
        $children = [];

        foreach ($query->orderBy('sp.name')->orderBy('s.id')->get(['g.id as link_id', 'g.guardian_membership_id', 'g.relation', 'g.relation_note', 'g.is_primary_contact', 's.id', 'sp.name', ...self::placeColumns()]) as $row) {
            $children[(string) $row->guardian_membership_id][] = [
                'link_id' => (string) $row->link_id,
                'student_id' => (string) $row->id,
                'name' => (string) $row->name,
                'relation' => GuardianRelation::tryFrom((string) $row->relation)?->describe($row->relation_note) ?? (string) $row->relation,
                'primary' => (bool) $row->is_primary_contact,
                'organization' => $row->organization === null ? null : (string) $row->organization,
                'class_name' => $row->class_name === null ? null : (string) $row->class_name,
            ];
        }

        return $children;
    }

    /**
     * @param  list<string>  $membershipIds
     * @return array<string, int>
     */
    private function totals(array $membershipIds): array
    {
        $totals = [];

        foreach (DB::table('ac_student_guardians')->whereIn('guardian_membership_id', $membershipIds)->groupBy('guardian_membership_id')->get(['guardian_membership_id', DB::raw('count(*) as total')]) as $row) {
            $totals[(string) $row->guardian_membership_id] = (int) $row->total;
        }

        return $totals;
    }

    /**
     * Lembaga & kelas aktif pertama siswa `s` (urut nama lembaga), untuk mengenali siswanya.
     *
     * @return list<Expression>
     */
    private static function placeColumns(): array
    {
        $first = 'FROM ac_enrollments e JOIN organizations o ON o.id = e.organization_id';
        $last = 'WHERE e.student_id = s.id AND e.end_date IS NULL ORDER BY o.name, e.id LIMIT 1';

        return [
            DB::raw("(SELECT o.name {$first} {$last}) AS organization"),
            DB::raw("(SELECT (SELECT c.name FROM ac_class_members cm JOIN ac_classes c ON c.id = cm.class_id WHERE cm.enrollment_id = e.id AND cm.end_date IS NULL ORDER BY cm.start_date DESC LIMIT 1) {$first} {$last}) AS class_name"),
        ];
    }

    private static function place(stdClass $row): ?string
    {
        $parts = array_filter([(string) $row->class_name, (string) $row->organization], fn (string $part): bool => $part !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Isian yang dibutuhkan pelaporan tetapi kosong. Yang meninggal/tidak diketahui cukup namanya [ASUMSI].
     *
     * @return list<string>
     */
    private function missing(stdClass $row, bool $withIncome): array
    {
        $life = GuardianLifeStatus::tryFrom((string) $row->life_status);

        if ($life !== null && ! $life->contactable()) {
            return [];
        }

        $filled = [
            'NIK' => $this->personNik->valueOf((string) $row->person_id),
            'Tempat lahir' => $row->birth_place,
            'Tanggal lahir' => $row->birth_date,
            'Keadaan' => $row->life_status,
            'Pendidikan' => $row->last_education,
            'Pekerjaan' => $row->occupation,
        ] + ($withIncome ? ['Penghasilan' => $row->income_range] : []);

        return array_keys(array_filter($filled, is_null(...)));
    }
}
