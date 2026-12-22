<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Finance\Application\Authorization\FinanceAccess;

/**
 * Siapa melihat Tagihan & Tunggakan lembaga penagih mana, dan seberapa banyak (PRD-003 §25.5, FN-10c).
 *
 * - `finance.billing.view` di lembaga penagih → semua tagihan lembaga itu (seperti sebelumnya).
 * - Hanya `finance.student_billing.view` → lembaga penagih yang punya tagihan dengan lingkup (sekolah, atau lembaga
 *   pemilik asrama) di dalam cakupan izin itu; yang terlihat hanya tagihan tersebut. Contoh: Kepala MTs melihat
 *   tagihan Syahriah santri MTs di `KPS-3`; Pengurus Asrama (penugasan di `PONPES-3`) melihat tagihan santri
 *   asrama milik `PONPES-3`.
 */
final class StudentBillingAccess
{
    /** @var array<string, true>|null */
    private ?array $studentNodes = null;

    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * Lembaga penagih (LEMBAGA aktif) yang bisa dibuka di Tagihan/Tunggakan, urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    public function organizations(string $tenantId): array
    {
        $ids = $this->authorization->visibleNodeIds(FinanceAccess::BILLING_VIEW);
        $student = array_keys($this->studentNodes());

        if ($student !== []) {
            $ids = array_merge($ids, DB::table('fn_invoices as i')
                ->where('i.tenant_id', $tenantId)
                ->whereExists(fn (Builder $exists) => $exists->from('fn_invoice_scopes as s')
                    ->whereColumn('s.invoice_id', 'i.id')
                    ->whereIn('s.organization_id', $student))
                ->distinct()
                ->pluck('i.organization_id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all());
        }

        if ($ids === []) {
            return [];
        }

        $options = [];

        foreach (Organization::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get() as $organization) {
            $options[] = ['value' => $organization->id, 'label' => $organization->name];
        }

        return $options;
    }

    /**
     * Batas lingkup di lembaga penagih ini: null = semua tagihan (punya `finance.billing.view`); selain itu daftar
     * lembaga (sekolah / pemilik asrama) yang lingkupnya boleh dilihat.
     *
     * @return list<string>|null
     */
    public function within(string $organizationId): ?array
    {
        if ($this->authorization->allows(FinanceAccess::BILLING_VIEW, $organizationId)) {
            return null;
        }

        return array_keys($this->studentNodes());
    }

    /**
     * @return array<string, true>
     */
    private function studentNodes(): array
    {
        if ($this->studentNodes === null) {
            $this->studentNodes = [];

            foreach ($this->authorization->visibleNodeIds(FinanceAccess::STUDENT_BILLING_VIEW) as $id) {
                $this->studentNodes[$id] = true;
            }
        }

        return $this->studentNodes;
    }
}
