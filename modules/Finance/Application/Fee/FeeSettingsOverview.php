<?php

namespace Modules\Finance\Application\Fee;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationCategory;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Domain\Fee\FeeType;

/**
 * Data halaman Pengaturan keuangan (PRD-003 §6, FN-1a): jenis biaya dan tarif satu lembaga × tahun
 * ajaran. Hak akses dicek pemanggil.
 *
 * @phpstan-type TypeRow array{id: string, code: string, name: string, kind: string, kind_label: string, dormitory_only: bool, audience: array{label: string, url: string}|null, is_active: bool, rates: int}
 * @phpstan-type RateRow array{type_id: string, code: string, name: string, kind_label: string, dormitory_only: bool, audience: array{label: string, url: string}|null, is_active: bool, all: array{id: string, amount: int}|null, grades: list<array{id: string, grade: int, amount: int}>, cohorts: list<array{id: string, cohort: int, label: string, school_id: string|null, school: string|null, amount: int}>}
 * @phpstan-type OptionRow array{value: string, label: string}
 */
final class FeeSettingsOverview
{
    public function __construct(
        private readonly AcademicYears $years,
        private readonly FeeAudiences $audiences,
    ) {}

    /**
     * @return list<TypeRow>
     */
    public function types(string $tenantId): array
    {
        $counts = DB::table('fn_fee_rates')->where('tenant_id', $tenantId)
            ->selectRaw('fee_type_id, COUNT(*) AS total')
            ->groupBy('fee_type_id')
            ->pluck('total', 'fee_type_id')
            ->all();

        $rows = [];

        foreach (FeeType::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->orderByDesc('is_active')->orderBy('name')->get() as $type) {
            $audience = $this->audiences->find($type->audience);
            $rows[] = [
                'id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'kind' => $type->kind->value,
                'kind_label' => $type->kind->label(),
                'dormitory_only' => $type->dormitory_only,
                // Biaya khusus peserta (PRD-014 §6.1): tarifnya hanya dilihat di sini, diubah di modul usahanya.
                'audience' => $audience === null ? null : ['label' => $audience->label(), 'url' => $audience->tariffUrl()],
                'is_active' => $type->is_active,
                'rates' => (int) ($counts[$type->id] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Lembaga aktif (node LEMBAGA), urut nama.
     *
     * @return list<OptionRow>
     */
    public function organizations(string $tenantId): array
    {
        $options = [];

        foreach (Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get() as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    /**
     * Tahun ajaran kalender lembaga (terbaru dulu), ditandai yang berjalan.
     *
     * @return list<array{value: string, label: string, is_current: bool}>
     */
    public function years(string $tenantId, string $organizationId): array
    {
        $options = [];

        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            $options[] = [
                'value' => $year['id'],
                'label' => $year['name'].($year['is_current'] ? ' (berjalan)' : ''),
                'is_current' => $year['is_current'],
            ];
        }

        return $options;
    }

    /**
     * Pilihan sekolah untuk tarif angkatan per sekolah (FN-11, §26.2): lembaga berkategori FORMAL yang aktif.
     *
     * @return list<OptionRow>
     */
    public function schoolOptions(string $tenantId): array
    {
        return array_values(array_map(fn (object $row): array => ['value' => (string) $row->id, 'label' => $row->code.' — '.$row->name], DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('type', OrganizationType::Lembaga->value)
            ->where('category', OrganizationCategory::Formal->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->all()));
    }

    /**
     * Pilihan angkatan untuk tarif angkatan lembaga ini (tahun ajaran berjalan mundur, FN-10a).
     *
     * @return list<OptionRow>
     */
    public function cohortOptions(string $tenantId, string $organizationId): array
    {
        return Cohort::options(Cohort::forDate(BusinessClock::todayString(), $this->years->forOrganization($tenantId, $organizationId)));
    }

    /**
     * Tarif semua jenis biaya di satu lembaga × tahun ajaran. Jenis nonaktif hanya tampil bila sudah punya tarif.
     *
     * @return list<RateRow>
     */
    public function rates(string $tenantId, string $organizationId, string $yearId): array
    {
        $byType = [];

        foreach (DB::table('fn_fee_rates')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $yearId)
            ->orderByRaw('grade NULLS FIRST')
            ->get(['id', 'fee_type_id', 'grade', 'amount']) as $rate) {
            $byType[(string) $rate->fee_type_id][] = $rate;
        }

        // Tarif per angkatan (FN-10a, §25.3) tidak terikat tahun ajaran: tampil untuk lembaga ini di tahun mana pun.
        $cohortsByType = [];

        // FN-11 (§26.4): per angkatan, baris "Semua sekolah" dulu lalu per sekolah.
        foreach (DB::table('fn_fee_cohort_rates as r')
            ->leftJoin('organizations as s', 's.id', '=', 'r.school_organization_id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.organization_id', $organizationId)
            ->orderByDesc('r.cohort')
            ->orderByRaw('s.code NULLS FIRST')
            ->get(['r.id', 'r.fee_type_id', 'r.cohort', 'r.amount', 'r.school_organization_id', 's.code as school_code', 's.name as school_name']) as $rate) {
            $cohortsByType[(string) $rate->fee_type_id][] = [
                'id' => (string) $rate->id,
                'cohort' => (int) $rate->cohort,
                'label' => Cohort::label((int) $rate->cohort),
                'school_id' => $rate->school_organization_id === null ? null : (string) $rate->school_organization_id,
                'school' => $rate->school_organization_id === null ? null : $rate->school_code.' — '.$rate->school_name,
                'amount' => (int) $rate->amount,
            ];
        }

        $rows = [];

        foreach ($this->types($tenantId) as $type) {
            $rates = $byType[$type['id']] ?? [];
            $cohorts = $cohortsByType[$type['id']] ?? [];

            if (! $type['is_active'] && $rates === [] && $cohorts === []) {
                continue;
            }

            $all = null;
            $grades = [];

            foreach ($rates as $rate) {
                if ($rate->grade === null) {
                    $all = ['id' => (string) $rate->id, 'amount' => (int) $rate->amount];
                } else {
                    $grades[] = ['id' => (string) $rate->id, 'grade' => (int) $rate->grade, 'amount' => (int) $rate->amount];
                }
            }

            $rows[] = [
                'type_id' => $type['id'],
                'code' => $type['code'],
                'name' => $type['name'],
                'kind_label' => $type['kind_label'],
                'dormitory_only' => $type['dormitory_only'],
                'audience' => $type['audience'],
                'is_active' => $type['is_active'],
                'all' => $all,
                'grades' => $grades,
                'cohorts' => $cohorts,
            ];
        }

        return $rows;
    }
}
