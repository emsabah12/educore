<?php

namespace Modules\Academic\Application\Student;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Domain\Organization\OrganizationCategory;
use stdClass;

/**
 * Isi kontrak EnrolledStudents (PRD-003 §7). Kelas = keanggotaan kelas yang masih terbuka pada
 * pendaftaran itu (tahun ajaran terbaru).
 */
final class AcademicEnrolledStudents implements EnrolledStudents
{
    public function search(string $tenantId, string $organizationId, string $query, int $limit, bool $includeClosed = false): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $query));

        if ($text === '' || ! Str::isUuid($organizationId)) {
            return [];
        }

        $like = addcslashes($text, '%_\\');

        $rows = $this->base($tenantId)
            ->where('e.organization_id', $organizationId)
            ->when(! $includeClosed, fn (Builder $open) => $open->whereNull('e.end_date'))
            ->where(fn (Builder $where) => $where
                ->where('p.name', 'ilike', "%{$like}%")
                ->orWhere('s.nisn', 'like', "{$like}%")
                ->orWhere('e.student_number', 'ilike', "{$like}%"))
            ->orderBy('p.name')
            ->orderByRaw('e.end_date IS NOT NULL')
            ->orderByDesc('e.start_date')
            ->orderBy('e.id')
            ->limit(max(1, min($limit, 50)))
            ->get($this->columns());

        $result = [];

        foreach ($rows as $row) {
            $result[] = $this->row($row);
        }

        return $result;
    }

    public function findByIdentifiers(string $tenantId, string $organizationId, array $identifiers): array
    {
        $values = array_values(array_unique(array_filter(array_map('trim', $identifiers), fn (string $value): bool => $value !== '')));

        if ($values === [] || ! Str::isUuid($organizationId)) {
            return [];
        }

        $lookup = array_flip($values);
        // Kunci: "nisn|nilai" atau "nis|nilai" → id siswa → baris pendaftaran terpilih.
        $found = [];

        foreach (array_chunk($values, 500) as $chunk) {
            $rows = $this->base($tenantId)
                ->where('e.organization_id', $organizationId)
                ->where(fn (Builder $where) => $where->whereIn('s.nisn', $chunk)->orWhereIn('e.student_number', $chunk))
                ->get([...$this->columns(), 'e.start_date']);

            foreach ($rows as $row) {
                foreach (['nisn' => $row->nisn, 'nis' => $row->student_number] as $kind => $raw) {
                    $value = $raw === null ? null : (string) $raw;

                    if ($value === null || ! isset($lookup[$value])) {
                        continue;
                    }

                    $key = $kind.'|'.$value;
                    $studentId = (string) $row->student_id;
                    $current = $found[$key][$studentId] ?? null;

                    if ($current === null || self::preferred($row, $current)) {
                        $found[$key][$studentId] = $row;
                    }
                }
            }
        }

        $result = [];

        foreach ($values as $value) {
            // NISN didahulukan; nomor induk hanya bila tidak ada siswa ber-NISN itu.
            $matches = $found['nisn|'.$value] ?? $found['nis|'.$value] ?? [];

            if ($matches !== []) {
                $result[$value] = array_values(array_map(fn (stdClass $row): array => $this->row($row), $matches));
            }
        }

        return $result;
    }

    public function describe(string $tenantId, array $enrollmentIds): array
    {
        $ids = array_values(array_filter($enrollmentIds, fn (string $id): bool => Str::isUuid($id)));

        if ($ids === []) {
            return [];
        }

        $result = [];

        foreach ($this->base($tenantId)->whereIn('e.id', $ids)->get($this->columns()) as $row) {
            $result[(string) $row->enrollment_id] = $this->row($row);
        }

        return $result;
    }

    public function guardiansNamed(string $tenantId, string $organizationId, array $names): array
    {
        $values = array_values(array_unique(array_filter($names, fn (string $name): bool => $name !== '' && mb_strlen($name) <= 150)));

        if ($values === [] || ! Str::isUuid($organizationId)) {
            return [];
        }

        // Nama orang tua/wali dirapikan di database dengan aturan yang sama dengan pemanggil (huruf besar, spasi tunggal).
        $normalized = "upper(regexp_replace(btrim(gp.name), '\\s+', ' ', 'g'))";
        // Dua peta terpisah (bukan satu array bertingkat yang diisi bertahap, agar tipenya tetap jelas bagi Larastan):
        // nama → id orang tua/wali → hubungan, dan nama → id orang tua/wali → id siswa → pendaftaran terpilih.
        /** @var array<string, array<string, string>> $relations */
        $relations = [];
        /** @var array<string, array<string, array<string, stdClass>>> $children */
        $children = [];

        foreach (array_chunk($values, 500) as $chunk) {
            $rows = $this->base($tenantId)
                ->join('ac_student_guardians as g', fn (JoinClause $join): JoinClause => $join->on('g.student_id', '=', 's.id')->on('g.tenant_id', '=', 'e.tenant_id'))
                ->join('memberships as gm', 'gm.id', '=', 'g.guardian_membership_id')
                ->join('persons as gp', 'gp.id', '=', 'gm.person_id')
                ->where('e.organization_id', $organizationId)
                ->whereIn(DB::raw($normalized), $chunk)
                ->get([...$this->columns(), 'e.start_date', 'g.guardian_membership_id', 'g.relation', DB::raw("{$normalized} AS guardian_name")]);

            foreach ($rows as $row) {
                $name = (string) $row->guardian_name;
                $guardianId = (string) $row->guardian_membership_id;
                $studentId = (string) $row->student_id;
                $relations[$name][$guardianId] = (string) $row->relation;
                $current = $children[$name][$guardianId][$studentId] ?? null;

                if ($current === null || self::preferred($row, $current)) {
                    $children[$name][$guardianId][$studentId] = $row;
                }
            }
        }

        $result = [];

        foreach ($relations as $name => $guardians) {
            foreach ($guardians as $guardianId => $relation) {
                $result[(string) $name][] = [
                    'guardian_membership_id' => (string) $guardianId,
                    'relation' => $relation,
                    'children' => array_values(array_map(fn (stdClass $row): array => $this->row($row), $children[$name][$guardianId] ?? [])),
                ];
            }
        }

        return $result;
    }

    public function activeBetween(string $tenantId, string $organizationId, string $academicYearId, string $from, string $to): array
    {
        if (! Str::isUuid($organizationId) || ! Str::isUuid($academicYearId)) {
            return [];
        }

        $rows = $this->base($tenantId)
            ->where('e.organization_id', $organizationId)
            ->where('e.start_date', '<=', $to)
            ->where(fn (Builder $where) => $where->whereNull('e.end_date')->orWhere('e.end_date', '>=', $from))
            ->orderBy('p.name')
            ->orderBy('e.id')
            ->select(['e.id as enrollment_id', 's.membership_id', 'p.name', 'e.start_date', 'e.end_date'])
            ->selectSub($this->latestClass($academicYearId, 'c.id'), 'class_id')
            ->selectSub($this->latestClass($academicYearId, 'c.name'), 'class_name')
            ->selectSub($this->latestClass($academicYearId, 'c.grade'), 'class_grade')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'enrollment_id' => (string) $row->enrollment_id,
                'membership_id' => (string) $row->membership_id,
                'name' => (string) $row->name,
                'start_date' => substr((string) $row->start_date, 0, 10),
                'end_date' => $row->end_date === null ? null : substr((string) $row->end_date, 0, 10),
                'class_id' => $row->class_id === null ? null : (string) $row->class_id,
                'class' => $row->class_name === null ? null : (string) $row->class_name,
                'grade' => $row->class_grade === null ? null : (int) $row->class_grade,
            ];
        }

        return $result;
    }

    public function formalSchools(string $tenantId, array $membershipIds): array
    {
        $membershipIds = array_values(array_filter($membershipIds, fn (string $id): bool => Str::isUuid($id)));

        if ($membershipIds === []) {
            return [];
        }

        // Urutan: yang masih berjalan dulu, lalu tanggal keluar terbaru; di antaranya tanggal masuk terbaru.
        $rows = DB::table('ac_enrollments as e')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->where('e.tenant_id', $tenantId)
            ->where('o.category', OrganizationCategory::Formal->value)
            ->whereIn('s.membership_id', $membershipIds)
            ->orderBy('s.membership_id')
            ->orderByRaw('e.end_date IS NOT NULL')
            ->orderByDesc('e.end_date')
            ->orderByDesc('e.start_date')
            ->get(['s.membership_id', 'e.start_date', 'e.organization_id']);

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->membership_id] ??= ['organization_id' => (string) $row->organization_id, 'start_date' => substr((string) $row->start_date, 0, 10)];
        }

        return $result;
    }

    public function schoolsOn(string $tenantId, array $membershipIds, string $date): array
    {
        $membershipIds = array_values(array_unique(array_filter($membershipIds, fn (string $id): bool => Str::isUuid($id))));

        if ($membershipIds === [] || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return [];
        }

        // Kelas pada tanggal itu: keanggotaan kelas yang berlaku lebih dulu, lalu yang paling baru mulai; hanya kelas
        // di tahun ajaran yang memuat tanggal itu (siswa yang baru dimasukkan kelas sesudah tanggal 1 tetap terbaca).
        $class = DB::table('ac_class_members as cm')
            ->join('ac_classes as c', 'c.id', '=', 'cm.class_id')
            ->join('ac_academic_years as y', 'y.id', '=', 'cm.academic_year_id')
            ->whereColumn('cm.enrollment_id', 'e.id')
            ->where('y.start_date', '<=', $date)
            ->where('y.end_date', '>=', $date)
            ->orderByRaw('CASE WHEN cm.start_date <= ? AND (cm.end_date IS NULL OR cm.end_date >= ?) THEN 0 ELSE 1 END', [$date, $date])
            ->orderByDesc('cm.start_date')
            ->limit(1)
            ->select(['c.id as class_id', 'c.name as class_name']);

        $result = [];

        foreach (array_chunk($membershipIds, 500) as $chunk) {
            $rows = DB::table('ac_enrollments as e')
                ->join('ac_students as s', 's.id', '=', 'e.student_id')
                ->leftJoinLateral($class, 'k')
                ->where('e.tenant_id', $tenantId)
                ->whereIn('s.membership_id', $chunk)
                ->where('e.start_date', '<=', $date)
                ->where(fn (Builder $where) => $where->whereNull('e.end_date')->orWhere('e.end_date', '>=', $date))
                ->orderBy('s.membership_id')
                ->orderBy('e.start_date')
                ->orderBy('e.id')
                ->get(['s.membership_id', 'e.organization_id', 'k.class_id', 'k.class_name']);

            foreach ($rows as $row) {
                $result[(string) $row->membership_id][] = [
                    'organization_id' => (string) $row->organization_id,
                    'class_id' => $row->class_id === null ? null : (string) $row->class_id,
                    'class' => $row->class_name === null ? null : (string) $row->class_name,
                ];
            }
        }

        return $result;
    }

    public function enrollmentEntries(string $tenantId, array $enrollmentIds): array
    {
        $enrollmentIds = array_values(array_filter($enrollmentIds, fn (string $id): bool => Str::isUuid($id)));
        $result = [];

        foreach (array_chunk($enrollmentIds, 1000) as $chunk) {
            foreach (DB::table('ac_enrollments as e')
                ->join('ac_students as s', 's.id', '=', 'e.student_id')
                ->where('e.tenant_id', $tenantId)
                ->whereIn('e.id', $chunk)
                ->get(['e.id', 's.membership_id', 'e.start_date']) as $row) {
                $result[(string) $row->id] = ['membership_id' => (string) $row->membership_id, 'start_date' => substr((string) $row->start_date, 0, 10)];
            }
        }

        return $result;
    }

    public function enrollmentIdsOfMember(string $tenantId, string $membershipId): array
    {
        if (! Str::isUuid($membershipId)) {
            return [];
        }

        return array_values(array_map('strval', $this->base($tenantId)
            ->where('s.membership_id', $membershipId)
            ->orderBy('e.start_date')
            ->pluck('e.id')
            ->all()));
    }

    public function classes(string $tenantId, string $organizationId, string $academicYearId): array
    {
        if (! Str::isUuid($organizationId) || ! Str::isUuid($academicYearId)) {
            return [];
        }

        $classes = [];

        foreach (DB::table('ac_classes')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->orderBy('grade')
            ->orderBy('name')
            ->get(['id', 'name', 'grade']) as $class) {
            $classes[] = ['id' => (string) $class->id, 'name' => (string) $class->name, 'grade' => (int) $class->grade];
        }

        return $classes;
    }

    /**
     * Subquery kolom kelas dari keanggotaan kelas terbaru pendaftaran `e` di tahun ajaran itu.
     */
    private function latestClass(string $academicYearId, string $column): Builder
    {
        return DB::table('ac_class_members as cm')
            ->join('ac_classes as c', 'c.id', '=', 'cm.class_id')
            ->whereColumn('cm.enrollment_id', 'e.id')
            ->where('cm.academic_year_id', $academicYearId)
            ->orderByDesc('cm.start_date')
            ->limit(1)
            ->select($column);
    }

    /**
     * Pendaftaran $candidate lebih cocok mewakili siswa daripada $current: yang masih terbuka dulu, lalu yang paling baru mulai.
     */
    private static function preferred(stdClass $candidate, stdClass $current): bool
    {
        $candidateOpen = $candidate->end_date === null;
        $currentOpen = $current->end_date === null;

        if ($candidateOpen !== $currentOpen) {
            return $candidateOpen;
        }

        return (string) $candidate->start_date > (string) $current->start_date;
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('ac_enrollments as e')
            ->join('ac_students as s', 's.id', '=', 'e.student_id')
            ->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('e.tenant_id', $tenantId);
    }

    /**
     * @return list<mixed>
     */
    private function columns(): array
    {
        return [
            'e.id as enrollment_id', 'e.student_id', 'e.organization_id', 'e.student_number', 'e.end_date', 's.nisn', 'p.name',
            DB::raw('(SELECT c.name FROM ac_class_members cm JOIN ac_classes c ON c.id = cm.class_id JOIN ac_academic_years y ON y.id = cm.academic_year_id WHERE cm.enrollment_id = e.id AND cm.end_date IS NULL ORDER BY y.start_date DESC LIMIT 1) AS class_name'),
        ];
    }

    /**
     * @return array{enrollment_id: string, student_id: string, organization_id: string, name: string, nisn: string|null, student_number: string|null, class: string|null, active: bool}
     */
    private function row(stdClass $row): array
    {
        return [
            'enrollment_id' => (string) $row->enrollment_id,
            'student_id' => (string) $row->student_id,
            'organization_id' => (string) $row->organization_id,
            'name' => (string) $row->name,
            'nisn' => $row->nisn === null ? null : (string) $row->nisn,
            'student_number' => $row->student_number === null ? null : (string) $row->student_number,
            'class' => $row->class_name === null ? null : (string) $row->class_name,
            'active' => $row->end_date === null,
        ];
    }
}
